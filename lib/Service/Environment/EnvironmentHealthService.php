<?php

/**
 * Stackiq environment health service.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\SearchRows;
use OCA\Stackiq\Service\SearchSelection;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Reads the health of one client environment: its current checks with the
 * stale rule applied (D4), its availability over a period as the
 * time-weighted mean of its days (D2) and its back-up policy and runs (D3).
 * Everything is read with the caller's rights.
 *
 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-002-a-check-past-its-interval-reads-as-stale-never-as-passing
 */
class EnvironmentHealthService {

	public const REGISTER = 'stackiq';

	/**
	 * A check older than this many intervals reads as stale.
	 */
	public const STALE_FACTOR = 2;

	/**
	 * Minutes in a day, the weight of every known day.
	 */
	public const DAY_MINUTES = 1440;

	public const POLICY_FIELDS = ['backupSchedule', 'backupRetention', 'backupLocation', 'backupEncrypted', 'restoreTargetHours'];

	private const LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The health of one environment, or null when the caller cannot read it.
	 *
	 * @param string            $environment The environment uuid.
	 * @param integer           $days        The length of the availability period in days, ending yesterday.
	 * @param DateTimeImmutable $now         The time of reading.
	 *
	 * @return array<string, mixed>|null {checks, availability, backups}
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public function health(string $environment, int $days, DateTimeImmutable $now): ?array {
		$row = $this->environmentRow(environment: $environment);
		if ($row === null) {
			return null;
		}

		return [
			'environment'  => $environment,
			'checks'       => $this->checksOf(environment: $environment, now: $now),
			'availability' => $this->availabilityOf(environment: $environment, reading: ['days' => $days, 'now' => $now]),
			'backups'      => $this->backupsOf(environment: $environment, row: $row),
		];
	}//end health()

	/**
	 * The availability over the period of days that ends yesterday.
	 *
	 * @param string                                  $environment The environment uuid.
	 * @param array{days: int, now: DateTimeImmutable} $reading     The length of the period in days, and the time of reading.
	 *
	 * @return array<string, mixed> The period.
	 */
	private function availabilityOf(string $environment, array $reading): array {
		$to   = $reading['now']->setTime(0, 0)->sub(new DateInterval('P1D'));
		$from = $to->sub(new DateInterval('P'.max(0, ($reading['days'] - 1)).'D'));

		return self::period(
			days: $this->list(schema: 'availabilityDay', filters: ['environment' => $environment]),
			from: $from,
			to: $to
		);
	}//end availabilityOf()

	/**
	 * The environment's checks as read at the given time.
	 *
	 * @param string            $environment The environment uuid.
	 * @param DateTimeImmutable $now         The time of reading.
	 *
	 * @return list<array<string, mixed>> The checks.
	 */
	private function checksOf(string $environment, DateTimeImmutable $now): array {
		$checks = [];
		foreach ($this->list(schema: 'environmentCheck', filters: ['environment' => $environment]) as $check) {
			$checks[] = self::readCheck(check: $check, now: $now);
		}

		return $checks;
	}//end checksOf()

	/**
	 * The back-up policy and the newest run and restore test.
	 *
	 * @param string               $environment The environment uuid.
	 * @param array<string, mixed> $row         The stored environment.
	 *
	 * @return array<string, mixed> {policy, last, lastRestoreTest}
	 */
	private function backupsOf(string $environment, array $row): array {
		$runs = $this->list(schema: 'backupRun', filters: ['environment' => $environment]);

		return [
			'policy'          => array_intersect_key($row, array_flip(self::POLICY_FIELDS)),
			'last'            => self::newest(runs: $runs, kind: null),
			'lastRestoreTest' => self::newest(runs: $runs, kind: 'restore-test'),
		];
	}//end backupsOf()

	/**
	 * The stored environment the caller may read, or null.
	 *
	 * @param string $environment The environment uuid.
	 *
	 * @return array<string, mixed>|null The stored fields.
	 */
	private function environmentRow(string $environment): ?array {
		try {
			$options = new ObjectFindOptions(register: self::REGISTER, schema: 'clientEnvironment');
			$entity  = $this->container->get(ObjectServiceInterface::class)->find(id: $environment, options: $options, _rbac: true, _multitenancy: false);
		} catch (Throwable) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return (array) ($entity->getObject() ?? []);
	}//end environmentRow()

	/**
	 * A check as read: stale when older than twice its interval, with the time of its last result.
	 *
	 * @param array<string, mixed> $check The stored check.
	 * @param DateTimeImmutable    $now   The time of reading.
	 *
	 * @return array<string, mixed> The check with state, storedState and lastResultAt.
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-002-a-check-past-its-interval-reads-as-stale-never-as-passing
	 */
	public static function readCheck(array $check, DateTimeImmutable $now): array {
		$stored = 'unknown';
		if (is_string($check['state'] ?? null) === true) {
			$stored = $check['state'];
		}

		$checked = self::time(value: $check['checkedAt'] ?? null);
		$read    = $check + ['storedState' => $stored, 'lastResultAt' => $check['checkedAt'] ?? null];
		if ($checked === null) {
			$read['state'] = 'unknown';
			return $read;
		}

		if (self::isStale(interval: ($check['expectedIntervalMinutes'] ?? null), ageSeconds: ($now->getTimestamp() - $checked->getTimestamp())) === true) {
			$read['state'] = 'stale';
		}

		return $read;
	}//end readCheck()

	/**
	 * Whether a result of this age is older than the stale factor allows.
	 *
	 * @param mixed $interval   The expected interval in minutes.
	 * @param int   $ageSeconds The age of the last result.
	 *
	 * @return bool
	 */
	private static function isStale(mixed $interval, int $ageSeconds): bool {
		return is_int($interval) === true && $interval > 0
			&& $ageSeconds > (self::STALE_FACTOR * $interval * 60);
	}//end isStale()

	/**
	 * The availability over a period: the time-weighted mean of its known days.
	 * A day without a row is unknown and never counts as up.
	 *
	 * @param list<array<string, mixed>> $days The stored availability days.
	 * @param DateTimeImmutable          $from The first day.
	 * @param DateTimeImmutable          $to   The last day.
	 *
	 * @return array<string, mixed> {from, to, days, knownDays, unknownDays, uptimePercent, downMinutes, incidents}
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public static function period(array $days, DateTimeImmutable $from, DateTimeImmutable $to): array {
		$tally   = self::tally(byDate: self::daysByDate(days: $days), span: ['from' => $from, 'to' => $to]);
		$known = $tally['known'];

		return [
			'from'          => $from->format('Y-m-d'),
			'to'            => $to->format('Y-m-d'),
			'days'          => $tally['total'],
			'knownDays'     => (int) ($known / self::DAY_MINUTES),
			'unknownDays'   => $tally['unknown'],
			'uptimePercent' => self::uptimeOf(known: $known, down: $tally['down']),
			'downMinutes'   => (int) round($tally['down']),
			'incidents'     => $tally['incidents'],
		];
	}//end period()

	/**
	 * The uptime percentage of the known minutes, or null when no day is known.
	 *
	 * @param int   $known The known minutes.
	 * @param float $down  The down minutes among them.
	 *
	 * @return float|null The percentage, two decimals.
	 */
	private static function uptimeOf(int $known, float $down): ?float {
		if ($known <= 0) {
			return null;
		}

		return round(((((float) $known - $down) / (float) $known) * 100.0), 2);
	}//end uptimeOf()

	/**
	 * Walk the period day by day: the known minutes, the down minutes, the unknown dates and the incidents.
	 *
	 * @param array<string, array<string, mixed>>                    $byDate The stored days by Y-m-d.
	 * @param array{from: DateTimeImmutable, to: DateTimeImmutable} $span   The first and the last day.
	 *
	 * @return array{total: int, known: int, down: float, unknown: list<string>, incidents: list<array<string, mixed>>}
	 */
	private static function tally(array $byDate, array $span): array {
		$tally = ['total' => 0, 'known' => 0, 'down' => 0.0, 'unknown' => [], 'incidents' => []];
		for ($day = $span['from']; $day <= $span['to']; $day = $day->add(new DateInterval('P1D'))) {
			$tally['total']++;
			$date = $day->format('Y-m-d');
			if (isset($byDate[$date]) === false) {
				$tally['unknown'][] = $date;
				continue;
			}

			$tally['known']    += self::DAY_MINUTES;
			$tally['down']     += self::downMinutes(day: $byDate[$date]);
			$tally['incidents'] = array_merge($tally['incidents'], self::incidentsOf(day: $byDate[$date], date: $date));
		}

		return $tally;
	}//end tally()

	/**
	 * The stored days that carry a date and a numeric uptime, keyed by their date.
	 *
	 * @param list<array<string, mixed>> $days The stored availability days.
	 *
	 * @return array<string, array<string, mixed>> The days by Y-m-d.
	 */
	private static function daysByDate(array $days): array {
		$byDate = [];
		foreach ($days as $day) {
			$date = $day['date'] ?? null;
			if (is_string($date) === true && is_numeric($day['uptimePercent'] ?? null) === true) {
				$byDate[substr($date, 0, 10)] = $day;
			}
		}

		return $byDate;
	}//end daysByDate()

	/**
	 * The array incidents of one day, each tagged with the day's date.
	 *
	 * @param array<string, mixed> $day  The day.
	 * @param string               $date The day's Y-m-d date.
	 *
	 * @return list<array<string, mixed>> The incidents.
	 */
	private static function incidentsOf(array $day, string $date): array {
		$incidents = [];
		foreach ((array) ($day['incidents'] ?? []) as $incident) {
			if (is_array($incident) === true) {
				$incidents[] = $incident + ['date' => $date];
			}
		}

		return $incidents;
	}//end incidentsOf()

	/**
	 * The newest back-up run, of one kind or of any.
	 *
	 * @param list<array<string, mixed>> $runs The runs.
	 * @param string|null                $kind The kind, or null for any.
	 *
	 * @return array<string, mixed>|null The run.
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-005-b-each-back-up-run-is-recorded-with-its-result
	 */
	public static function newest(array $runs, ?string $kind): ?array {
		$best     = null;
		$bestTime = null;
		foreach ($runs as $run) {
			$time = self::startOfNewer(run: $run, kind: $kind, than: $bestTime);
			if ($time !== null) {
				$best     = $run;
				$bestTime = $time;
			}
		}

		return $best;
	}//end newest()

	/**
	 * The start of a run when it is of the kind asked for and later than $than, else null.
	 *
	 * @param array<string, mixed> $run  The run.
	 * @param string|null          $kind The kind asked for, or null for any.
	 * @param mixed                $than The start to beat, or null for none.
	 *
	 * @return mixed The start, or null.
	 */
	private static function startOfNewer(array $run, ?string $kind, mixed $than): mixed {
		if (self::isOfKind(run: $run, kind: $kind) === false) {
			return null;
		}

		$time = self::time(value: $run['startedAt'] ?? null);

		if (self::isLater(time: $time, than: $than) === true) {
			return $time;
		}

		return null;
	}//end startOfNewer()

	/**
	 * Whether a run is of the kind asked for; any run is when no kind is asked.
	 *
	 * @param array<string, mixed> $run  The run.
	 * @param string|null          $kind The kind, or null for any.
	 *
	 * @return bool
	 */
	private static function isOfKind(array $run, ?string $kind): bool {
		return $kind === null || ($run['kind'] ?? null) === $kind;
	}//end isOfKind()

	/**
	 * Whether a time is known and later than the best one so far (which may not exist yet).
	 *
	 * @param mixed $time The run's time, or null when it has none.
	 * @param mixed $than The best time so far, or null.
	 *
	 * @return bool
	 */
	private static function isLater(mixed $time, mixed $than): bool {
		return $time !== null && ($than === null || $time > $than);
	}//end isLater()

	/**
	 * The minutes a day was down: its downMinutes, or derived from its percentage.
	 *
	 * @param array<string, mixed> $day The day.
	 *
	 * @return float The minutes.
	 */
	private static function downMinutes(array $day): float {
		if (is_int($day['downMinutes'] ?? null) === true) {
			return (float) $day['downMinutes'];
		}

		return ((100.0 - (float) $day['uptimePercent']) / 100.0) * (float) self::DAY_MINUTES;
	}//end downMinutes()

	/**
	 * A stored date-time, or null when it does not parse.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function time(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value, new DateTimeZone('UTC'));
		} catch (Throwable) {
			return null;
		}
	}//end time()

	/**
	 * The rows of one schema matching the filters, read with the caller's rights.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return list<array<string, mixed>>
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchRows is a pure row reader.
	 */
	private function list(string $schema, array $filters): array {
		$service = $this->container->get(ObjectServiceInterface::class);
		$found   = $service->searchObjectsBySlug(
			...(new SearchSelection())->bySlug(service: $service, register: self::REGISTER, schema: $schema),
			filters: $filters + ['_limit' => self::LIMIT],
			_rbac: true,
			_multitenancy: false
		);
		return SearchRows::fromFound(found: $found);
	}//end list()
}//end class
