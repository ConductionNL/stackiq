<?php

/**
 * Stackiq availability roll-up.
 *
 * @category Service
 * @package  OCA\Stackiq\Service\Environment
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Counts a workplace check's results per day and turns a closed day into an
 * availabilityDay row (design D2). The check keeps no raw results, so it
 * carries the counters of the day in progress: dayDate, daySamples and
 * dayFailedSamples. The first result on a later date closes the day before.
 * Pure: the listener and the jobs apply it.
 *
 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
 */
class AvailabilityRollup {

	/**
	 * Minutes in a day.
	 */
	public const DAY_MINUTES = 1440;

	/**
	 * The interval assumed when a check names none, in minutes.
	 */
	public const DEFAULT_INTERVAL = 5;

	/**
	 * The counters reset to nothing, as the daily job leaves a check without a result today.
	 */
	public const EMPTY_COUNTERS = ['dayDate' => '', 'daySamples' => 0, 'dayFailedSamples' => 0];

	/**
	 * Count a new result into the check's day.
	 *
	 * Only a new result counts: the same checkedAt again (a save by stackiq
	 * itself, or an edit) changes nothing. A result for a date before the
	 * counted day is too late to count and is left alone.
	 *
	 * @param array<string, mixed> $old The stored check ([] on create).
	 * @param array<string, mixed> $new The check as it will be stored.
	 *
	 * @return array{patch: array<string, mixed>, closed: array<string, mixed>|null} The counters to store, and the day that closed.
	 *
	 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public static function count(array $old, array $new): array {
		$none = ['patch' => [], 'closed' => null];
		$date = self::newResultDate(old: $old, new: $new);
		if ($date === null) {
			return $none;
		}

		$failed  = (int) (($new['state'] ?? null) === 'failed');
		$counted = self::counters(check: $old);
		if ($counted['dayDate'] === '' || $counted['daySamples'] === 0) {
			return ['patch' => ['dayDate' => $date, 'daySamples' => 1, 'dayFailedSamples' => $failed], 'closed' => null];
		}

		if ($date === $counted['dayDate']) {
			return [
				'patch'  => [
					'dayDate'          => $date,
					'daySamples'       => ($counted['daySamples'] + 1),
					'dayFailedSamples' => ($counted['dayFailedSamples'] + $failed),
				],
				'closed' => null,
			];
		}

		if ($date < $counted['dayDate']) {
			return $none;
		}

		return [
			'patch'  => ['dayDate' => $date, 'daySamples' => 1, 'dayFailedSamples' => $failed],
			'closed' => self::closed(check: $old + $new, counters: $counted),
		];
	}//end count()

	/**
	 * The UTC date of a new workplace result, or null when the save carries none.
	 *
	 * @param array<string, mixed> $old The stored check.
	 * @param array<string, mixed> $new The check as it will be stored.
	 *
	 * @return string|null Y-m-d.
	 */
	private static function newResultDate(array $old, array $new): ?string {
		if (($new['service'] ?? null) !== IncidentTransition::SERVICE
			|| in_array(($new['state'] ?? null), ['ok', 'warning', 'failed'], true) === false
		) {
			return null;
		}

		$checkedAt = ($new['checkedAt'] ?? null);
		if (is_string($checkedAt) === false || $checkedAt === '' || $checkedAt === ($old['checkedAt'] ?? null)) {
			return null;
		}

		return self::dateOf(time: $checkedAt);
	}//end newResultDate()

	/**
	 * The day a check still counts when no result came in on a later date.
	 *
	 * @param array<string, mixed> $check The stored check.
	 * @param string               $today Today's date (Y-m-d, UTC).
	 *
	 * @return array<string, mixed>|null The closed day, or null when the counted day is today or there is none.
	 *
	 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public static function stale(array $check, string $today): ?array {
		if (($check['service'] ?? null) !== IncidentTransition::SERVICE) {
			return null;
		}

		$counted = self::counters(check: $check);
		if ($counted['dayDate'] === '' || $counted['daySamples'] === 0 || $counted['dayDate'] >= $today) {
			return null;
		}

		return self::closed(check: $check, counters: $counted);
	}//end stale()

	/**
	 * The availabilityDay row of a closed day.
	 *
	 * The minutes down are the failed results times the interval, at most a
	 * day; the uptime is the rest of the day, two decimals. A failed sample is
	 * read as down for its whole interval, as the probe knows nothing finer.
	 *
	 * @param array<string, mixed>       $closed    The closed day: date, samples, failed, interval.
	 * @param list<array<string, mixed>> $incidents The incident events on that day.
	 *
	 * @return array<string, mixed> The row, without environment and client.
	 *
	 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public static function day(array $closed, array $incidents): array {
		$interval = max(1, (int) ($closed['interval'] ?? self::DEFAULT_INTERVAL));
		$down     = min(self::DAY_MINUTES, ((int) ($closed['failed'] ?? 0) * $interval));

		return [
			'date'          => (string) ($closed['date'] ?? ''),
			'uptimePercent' => round(100 * (1 - ($down / self::DAY_MINUTES)), 2),
			'downMinutes'   => $down,
			'incidents'     => self::incidentsOn(date: (string) ($closed['date'] ?? ''), events: $incidents),
			'basis'         => 'probe',
		];
	}//end day()

	/**
	 * The incidents of one day, from the environment's incident events.
	 *
	 * @param string                     $date   The day (Y-m-d, UTC).
	 * @param list<array<string, mixed>> $events Environment events.
	 *
	 * @return list<array<string, mixed>> {startedAt, minutes, text}, oldest first.
	 *
	 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public static function incidentsOn(string $date, array $events): array {
		$incidents = [];
		foreach ($events as $event) {
			$start = ($event['occurredAt'] ?? null);
			if (($event['type'] ?? null) !== 'incident' || is_string($start) === false || self::dateOf(time: $start) !== $date) {
				continue;
			}

			$incidents[] = [
				'startedAt' => $start,
				'minutes'   => max(0, (int) ($event['durationMinutes'] ?? 0)),
				'text'      => (string) ($event['label'] ?? ''),
			];
		}

		usort($incidents, static fn (array $a, array $b): int => strcmp($a['startedAt'], $b['startedAt']));

		return $incidents;
	}//end incidentsOn()

	/**
	 * The UTC date of a time, or null when it does not parse.
	 *
	 * @param string $time The time.
	 *
	 * @return string|null Y-m-d.
	 *
	 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public static function dateOf(string $time): ?string {
		try {
			return (new DateTimeImmutable($time))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
		} catch (Throwable) {
			return null;
		}
	}//end dateOf()

	/**
	 * The counters a check carries, with plain types.
	 *
	 * @param array<string, mixed> $check The check.
	 *
	 * @return array{dayDate: string, daySamples: int, dayFailedSamples: int}
	 */
	private static function counters(array $check): array {
		$date = ($check['dayDate'] ?? '');
		if (is_string($date) === false) {
			$date = '';
		}

		return [
			'dayDate'          => $date,
			'daySamples'       => max(0, (int) ($check['daySamples'] ?? 0)),
			'dayFailedSamples' => max(0, (int) ($check['dayFailedSamples'] ?? 0)),
		];
	}//end counters()

	/**
	 * A closed day from a check and its counters.
	 *
	 * @param array<string, mixed>                                            $check    The check.
	 * @param array{dayDate: string, daySamples: int, dayFailedSamples: int} $counters Its counters.
	 *
	 * @return array<string, mixed> {date, samples, failed, interval}
	 */
	private static function closed(array $check, array $counters): array {
		$interval = (int) ($check['expectedIntervalMinutes'] ?? 0);
		if ($interval <= 0) {
			$interval = self::DEFAULT_INTERVAL;
		}

		return [
			'date'     => $counters['dayDate'],
			'samples'  => $counters['daySamples'],
			'failed'   => min($counters['daySamples'], $counters['dayFailedSamples']),
			'interval' => $interval,
		];
	}//end closed()
}//end class
