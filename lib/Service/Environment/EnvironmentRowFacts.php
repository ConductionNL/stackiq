<?php

/**
 * Reads of the fields an environment row and a window carry, shared by the environment summary.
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

use DateTimeImmutable;

/**
 * Pure reads of an environment's apps and users, of an event's app id and of a window's open state.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
 */
final class EnvironmentRowFacts {

	/**
	 * The value when it is a string, else an empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The string, or an empty string.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public static function stringOrEmpty(mixed $value): string {
		if (is_string($value) === true) {
			return $value;
		}

		return '';
	}//end stringOrEmpty()

	/**
	 * The ids of the apps an environment has enabled.
	 *
	 * @param array<string, mixed> $environment The environment.
	 *
	 * @return list<string> The app ids.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public static function enabledAppIds(array $environment): array {
		$ids = [];
		foreach ((array) ($environment['apps'] ?? []) as $app) {
			if (is_array($app) === true && is_string($app['appId'] ?? null) === true && ($app['enabled'] ?? true) !== false) {
				$ids[] = $app['appId'];
			}
		}

		return $ids;
	}//end enabledAppIds()

	/**
	 * The number of users an environment reports, or 0 when it reports none.
	 *
	 * @param array<string, mixed> $environment The environment.
	 *
	 * @return int The user count.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public static function userCount(array $environment): int {
		$count = $environment['usersTotal'] ?? null;

		if (is_int($count) === true) {
			return $count;
		}

		return 0;
	}//end userCount()

	/**
	 * The app id of an event when it is a non-empty string, else null.
	 *
	 * @param array<string, mixed> $event The event.
	 *
	 * @return string|null The app id, or null.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public static function namedApp(array $event): ?string {
		$appId = ($event['appId'] ?? null);

		if (is_string($appId) === true && $appId !== '') {
			return $appId;
		}

		return null;
	}//end namedApp()

	/**
	 * Whether a window is planned or running and names an environment.
	 *
	 * @param array<string, mixed> $window The window.
	 *
	 * @return bool True when it is open on an environment.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public static function isOpenOnEnvironment(array $window): bool {
		return is_string($window['environment'] ?? null) === true
			&& in_array(($window['status'] ?? 'planned'), EnvironmentSummaryService::OPEN_WINDOW, true) === true;
	}//end isOpenOnEnvironment()

	/**
	 * Whether a window is planned or running and names its environment.
	 *
	 * @param array<string, mixed> $window The window.
	 *
	 * @return bool True when it is open on a named environment.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public static function isOpenOnNamedEnvironment(array $window): bool {
		$named = (is_string($window['environment'] ?? null) === true && $window['environment'] !== '');

		return $named === true && in_array(($window['status'] ?? 'planned'), EnvironmentSummaryService::OPEN_WINDOW, true) === true;
	}//end isOpenOnNamedEnvironment()

	/**
	 * Whether a start lies at or after the range's from and before its until.
	 *
	 * @param DateTimeImmutable|null                                    $start The start, or null when the window has none.
	 * @param array{from: DateTimeImmutable, until: ?DateTimeImmutable} $range The earliest start, and the latest start
	 *                                                                         (exclusive) or null for no upper bound.
	 *
	 * @return bool True when the start is within the range.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public static function startsWithin(?DateTimeImmutable $start, array $range): bool {
		if ($start === null || $start < $range['from']) {
			return false;
		}

		// Without an until there is no upper bound: a start is always before the day after it.
		return $start < ($range['until'] ?? $start->modify('+1 day'));
	}//end startsWithin()

	/**
	 * The sorted names of the releases that have a planned or running window on an environment.
	 *
	 * @param list<array<string, mixed>> $windows The windows.
	 *
	 * @return list<string> The release names.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public static function openReleases(array $windows): array {
		$releases = [];
		foreach ($windows as $window) {
			$release = ($window['release'] ?? null);
			if (is_string($release) === true && $release !== '' && self::isOpenOnEnvironment(window: $window) === true) {
				$releases[$release] = true;
			}
		}

		$releases = array_map('strval', array_keys($releases));
		sort($releases);

		return $releases;
	}//end openReleases()
}//end class
