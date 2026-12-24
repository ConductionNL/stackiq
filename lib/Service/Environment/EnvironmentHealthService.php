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
		try {
			$entity = $this->container->get(ObjectServiceInterface::class)->find(
				id: $environment,
				options: new ObjectFindOptions(register: self::REGISTER, schema: 'clientEnvironment'),
				_rbac: true,
				_multitenancy: false
			);
		} catch (Throwable) {
			$entity = null;
		}

		if ($entity === null) {
			return null;
		}

		$row = (array) ($entity->getObject() ?? []);

		$to   = $now->setTime(0, 0)->sub(new DateInterval('P1D'));
		$from = $to->sub(new DateInterval('P'.max(0, ($days - 1)).'D'));

		$checks = [];
		foreach ($this->list(schema: 'environmentCheck', filters: ['environment' => $environment]) as $check) {
			$checks[] = self::readCheck(check: $check, now: $now);
		}

		$runs = $this->list(schema: 'backupRun', filters: ['environment' => $environment]);

		return [
			'environment'  => $environment,
			'checks'       => $checks,
			'availability' => self::period(
				days: $this->list(schema: 'availabilityDay', filters: ['environment' => $environment]),
				from: $from,
				to: $to
			),
			'backups'      => [
				'policy'          => array_intersect_key($row, array_flip(self::POLICY_FIELDS)),
				'last'            => self::newest(runs: $runs, kind: null),
				'lastRestoreTest' => self::newest(runs: $runs, kind: 'restore-test'),
			],
		];
	}//end health()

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
		$byDate = [];
		foreach ($days as $day) {
			$date = $day['date'] ?? null;
			if (is_string($date) === true && is_numeric($day['uptimePercent'] ?? null) === true) {
				$byDate[substr($date, 0, 10)] = $day;
			}
		}

		$known     = 0;
		$down      = 0.0;
		$unknown   = [];
		$incidents = [];
		$total     = 0;
		for ($day = $from; $day <= $to; $day = $day->add(new DateInterval('P1D'))) {
			$total++;
			$date = $day->format('Y-m-d');
			if (isset($byDate[$date]) === false) {
				$unknown[] = $date;
				continue;
			}

			$row    = $byDate[$date];
			$known += self::DAY_MINUTES;
			$down  += self::downMinutes(day: $row);
			foreach ((array) ($row['incidents'] ?? []) as $incident) {
				if (is_array($incident) === true) {
					$incidents[] = $incident + ['date' => $date];
				}
			}
		}

		$percent = null;
		if ($known > 0) {
			$percent = round(((((float) $known - (float) $down) / (float) $known) * 100.0), 2);
		}

		return [
			'from'          => $from->format('Y-m-d'),
			'to'            => $to->format('Y-m-d'),
			'days'          => $total,
			'knownDays'     => (int) ($known / self::DAY_MINUTES),
			'unknownDays'   => $unknown,
			'uptimePercent' => $percent,
			'downMinutes'   => (int) round($down),
			'incidents'     => $incidents,
		];
	}//end period()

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
			if ($kind !== null && ($run['kind'] ?? null) !== $kind) {
				continue;
			}

			$time = self::time(value: $run['startedAt'] ?? null);
			if ($time !== null && ($bestTime === null || $time > $bestTime)) {
				$best     = $run;
				$bestTime = $time;
			}
		}

		return $best;
	}//end newest()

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
