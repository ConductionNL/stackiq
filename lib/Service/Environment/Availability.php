<?php

/**
 * Stackiq Availability
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateInterval;
use DatePeriod;
use DateTimeImmutable;

/**
 * Availability per day from workplace results, and over a period of days. Pure.
 *
 * A day counts minutes down: each failed workplace result stands for its
 * interval. A period is the time-weighted mean of its days; a day without
 * results is unknown and is left out of the mean, never counted as up.
 *
 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
 */
final class Availability {

	/**
	 * Minutes in a day.
	 */
	private const DAY_MINUTES = 1440;

	/**
	 * A day row with one workplace result counted in. An `unknown` result is not counted.
	 *
	 * @param array<string, mixed>|null $day   The stored day, null for the first result of the day.
	 * @param array<string, mixed>      $check The workplace check as written.
	 * @param string                    $date  The day, Y-m-d.
	 *
	 * @return array<string, mixed>|null The day to store, or null when the result does not count.
	 *
	 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public static function withResult(?array $day, array $check, string $date): ?array {
		$state = (string) ($check['state'] ?? '');
		if (in_array($state, ['ok', 'warning', 'failed'], true) === false) {
			return null;
		}

		$day ??= ['date' => $date, 'basis' => 'probe', 'samples' => 0, 'failedSamples' => 0, 'incidents' => []];
		if (($day['basis'] ?? 'probe') === 'platform') {
			return null;
		}

		$interval = max(1, (int) ($check['expectedIntervalMinutes'] ?? Freshness::DEFAULT_CHECK_INTERVAL));
		$day['samples'] = ((int) ($day['samples'] ?? 0) + 1);
		if ($state === 'failed') {
			$day['failedSamples'] = ((int) ($day['failedSamples'] ?? 0) + 1);
		}

		$day['downMinutes']   = min(self::DAY_MINUTES, ((int) ($day['failedSamples'] ?? 0) * $interval));
		$day['uptimePercent'] = self::percent(downMinutes: $day['downMinutes']);
		return $day;
	}//end withResult()

	/**
	 * A day row with a closed incident added.
	 *
	 * @param array<string, mixed>|null $day      The stored day.
	 * @param string                    $date     The day, Y-m-d.
	 * @param array<string, mixed>      $incident `{startedAt, minutes, text}`.
	 *
	 * @return array<string, mixed>
	 */
	public static function withIncident(?array $day, string $date, array $incident): array {
		$day ??= ['date' => $date, 'basis' => 'probe', 'samples' => 0, 'failedSamples' => 0, 'downMinutes' => 0, 'uptimePercent' => 100.0];
		$incidents   = (array) ($day['incidents'] ?? []);
		$incidents[] = $incident;
		$day['incidents'] = $incidents;
		return $day;
	}//end withIncident()

	/**
	 * The availability over the days from $from to $to (both included).
	 *
	 * @param array<int, array<string, mixed>> $days The stored day rows.
	 * @param DateTimeImmutable                $from The first day.
	 * @param DateTimeImmutable                $to   The last day.
	 *
	 * @return array{uptimePercent: float|null, daysCounted: int, daysUnknown: int, downMinutes: int, incidents: list<array<string, mixed>>}
	 *
	 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public static function period(array $days, DateTimeImmutable $from, DateTimeImmutable $to): array {
		$byDate = [];
		foreach ($days as $day) {
			$byDate[(string) ($day['date'] ?? '')] = $day;
		}

		$counted   = 0;
		$unknown   = 0;
		$down      = 0.0;
		$incidents = [];
		$range     = new DatePeriod($from->setTime(0, 0), new DateInterval('P1D'), $to->setTime(0, 0)->modify('+1 day'));
		foreach ($range as $date) {
			$day = ($byDate[$date->format('Y-m-d')] ?? null);
			if ($day === null || isset($day['uptimePercent']) === false) {
				$unknown++;
				continue;
			}

			$counted++;
			$down     += (self::DAY_MINUTES * (100.0 - (float) $day['uptimePercent']) / 100.0);
			$incidents = array_merge($incidents, array_values((array) ($day['incidents'] ?? [])));
		}

		$percent = null;
		if ($counted > 0) {
			$percent = round(100.0 * (1.0 - ($down / ($counted * self::DAY_MINUTES))), 2);
		}

		return ['uptimePercent' => $percent, 'daysCounted' => $counted, 'daysUnknown' => $unknown, 'downMinutes' => (int) round($down), 'incidents' => $incidents];
	}//end period()

	/**
	 * The availability of a day with this many minutes down, two decimals.
	 *
	 * @param integer $downMinutes Minutes down.
	 *
	 * @return float
	 */
	public static function percent(int $downMinutes): float {
		return round(100.0 * (1.0 - ($downMinutes / self::DAY_MINUTES)), 2);
	}//end percent()
}//end class
