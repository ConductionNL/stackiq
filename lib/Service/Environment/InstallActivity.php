<?php

/**
 * Stackiq Install Activity
 *
 * The app installations of the last week, per day and the app installed most.
 *
 * @category Service
 * @package  OCA\Stackiq\Service\Environment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateInterval;
use DateTimeImmutable;

/**
 * Counts the app-installed events of the last 7 days (today included).
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
 *
 * @SuppressWarnings(PHPMD.StaticAccess) The summary's pure helpers are stateless.
 */
final class InstallActivity {

	/**
	 * App installations per day over the last 7 days (today included), with the top app.
	 *
	 * @param list<array<string, mixed>> $events The events.
	 * @param DateTimeImmutable          $now    The time of reading.
	 *
	 * @return array{days: list<array{date: string, count: int}>, total: int, topApp: string|null}
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public static function installs(array $events, DateTimeImmutable $now): array {
		$tally = self::installTally(events: $events, now: $now);
		$days  = [];
		foreach ($tally['counts'] as $date => $count) {
			$days[] = ['date' => (string) $date, 'count' => $count];
		}

		return ['days' => $days, 'total' => $tally['total'], 'topApp' => self::mostFrequent(counts: $tally['apps'])];
	}//end installs()

	/**
	 * Count the app installations per day of the week and per app.
	 *
	 * @param list<array<string, mixed>> $events The events.
	 * @param DateTimeImmutable          $now    The time of reading.
	 *
	 * @return array{counts: array<string, int>, apps: array<string, int>, total: int}
	 */
	private static function installTally(array $events, DateTimeImmutable $now): array {
		$tally = ['counts' => self::emptyWeek(now: $now), 'apps' => [], 'total' => 0];
		foreach ($events as $event) {
			$hit = self::installInWeek(event: $event, week: ['now' => $now, 'counts' => $tally['counts']]);
			if ($hit === null) {
				continue;
			}

			$tally['counts'][$hit['date']]++;
			$tally['total']++;
			if ($hit['app'] !== null) {
				$tally['apps'][$hit['app']] = (($tally['apps'][$hit['app']] ?? 0) + 1);
			}
		}

		return $tally;
	}//end installTally()

	/**
	 * A zero count for each of the last 7 days, today included, keyed by date.
	 *
	 * @param DateTimeImmutable $now The time of reading.
	 *
	 * @return array<string, int> The counts.
	 */
	private static function emptyWeek(DateTimeImmutable $now): array {
		$counts = [];
		$today  = $now->setTime(0, 0);
		for ($i = (EnvironmentSummaryService::WEEK_DAYS - 1); $i >= 0; $i--) {
			$counts[$today->sub(new DateInterval('P'.$i.'D'))->format('Y-m-d')] = 0;
		}

		return $counts;
	}//end emptyWeek()

	/**
	 * The date and app of an app-installed event that falls in the week, or null.
	 *
	 * @param array<string, mixed>                                      $event The event.
	 * @param array{now: DateTimeImmutable, counts: array<string, int>} $week  The time of reading, and the week's dates.
	 *
	 * @return array{date: string, app: string|null}|null The hit.
	 */
	private static function installInWeek(array $event, array $week): ?array {
		$time = EnvironmentSummaryService::time(value: $event['occurredAt'] ?? null);
		if (($event['type'] ?? null) !== 'app-installed' || $time === null) {
			return null;
		}

		$date = $time->setTimezone($week['now']->getTimezone())->format('Y-m-d');
		if (isset($week['counts'][$date]) === false) {
			return null;
		}

		return ['date' => $date, 'app' => EnvironmentRowFacts::namedApp(event: $event)];
	}//end installInWeek()

	/**
	 * The key with the highest count, or null for none.
	 *
	 * @param array<string, int> $counts The counts.
	 *
	 * @return string|null The key.
	 */
	private static function mostFrequent(array $counts): ?string {
		if ($counts === []) {
			return null;
		}

		arsort($counts);

		return (string) array_key_first($counts);
	}//end mostFrequent()
}//end class
