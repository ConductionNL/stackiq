<?php

/**
 * Stackiq Freshness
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

use DateTimeImmutable;
use Exception;

/**
 * Whether environment data is current or stale, on read.
 *
 * Every source has a limit after which its data reads as stale with its
 * last time, so a source that stops never shows as healthy. Pure.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-003-every-source-has-an-interval-and-late-data-reads-as-stale
 */
final class Freshness {

	/**
	 * Minutes after which an inventory from a feed is stale.
	 */
	public const INVENTORY_MINUTES = 120;

	/**
	 * Minutes after which a self-hosted report is stale (8 days).
	 */
	public const SELF_REPORT_MINUTES = 11520;

	/**
	 * Minutes after which the newest back-up run is stale (26 hours).
	 */
	public const BACKUP_MINUTES = 1560;

	/**
	 * The interval a check runs at when it names none.
	 */
	public const DEFAULT_CHECK_INTERVAL = 5;

	/**
	 * A check as read: state `stale` when older than twice its interval, with its last time.
	 *
	 * @param array<string, mixed> $check The stored check.
	 * @param DateTimeImmutable    $now   The time of the read.
	 *
	 * @return array<string, mixed> The check with `freshness` and `lastResultAt`.
	 *
	 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-002-a-check-past-its-interval-reads-as-stale-never-as-passing
	 */
	public static function check(array $check, DateTimeImmutable $now): array {
		$interval = (int) ($check['expectedIntervalMinutes'] ?? 0);
		if ($interval <= 0) {
			$interval = self::DEFAULT_CHECK_INTERVAL;
		}

		$checkedAt = (string) ($check['checkedAt'] ?? '');
		$check['lastResultAt'] = ($checkedAt !== '') ? $checkedAt : null;
		$check['freshness']    = self::freshness(at: $checkedAt, limitMinutes: (2 * $interval), now: $now);
		if ($check['freshness'] === 'stale') {
			$check['state'] = 'stale';
		}

		return $check;
	}//end check()

	/**
	 * The freshness of an environment's inventory, by what reported it.
	 *
	 * @param array<string, mixed> $environment The stored environment.
	 * @param DateTimeImmutable    $now         The time of the read.
	 *
	 * @return string `current`, `stale`, or `manual` for an environment no feed reports.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-003-every-source-has-an-interval-and-late-data-reads-as-stale
	 */
	public static function inventory(array $environment, DateTimeImmutable $now): string {
		$source = (string) ($environment['reportSource'] ?? '');
		if ($source === '') {
			return 'manual';
		}

		$limit = self::INVENTORY_MINUTES;
		if ($source === 'self-report') {
			$limit = self::SELF_REPORT_MINUTES;
		}

		return self::freshness(at: (string) ($environment['lastReportedAt'] ?? ''), limitMinutes: $limit, now: $now);
	}//end inventory()

	/**
	 * `current` when a time lies within the limit before now, else `stale`. No time or no valid time is stale.
	 *
	 * @param string            $at           The time, ISO 8601.
	 * @param integer           $limitMinutes The limit in minutes.
	 * @param DateTimeImmutable $now          The time of the read.
	 *
	 * @return string
	 */
	public static function freshness(string $at, int $limitMinutes, DateTimeImmutable $now): string {
		$time = self::parse(value: $at);
		if ($time === null) {
			return 'stale';
		}

		if (($now->getTimestamp() - $time->getTimestamp()) > ($limitMinutes * 60)) {
			return 'stale';
		}

		return 'current';
	}//end freshness()

	/**
	 * A time from ISO 8601, or null.
	 *
	 * @param string $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	public static function parse(string $value): ?DateTimeImmutable {
		if (trim($value) === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Exception) {
			return null;
		}
	}//end parse()
}//end class
