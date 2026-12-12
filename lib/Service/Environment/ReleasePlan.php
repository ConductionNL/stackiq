<?php

/**
 * Stackiq ReleasePlan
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

/**
 * How many hosted environments have planned a release: a count over windows, no release object. Pure.
 *
 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
 */
final class ReleasePlan {

	/**
	 * The window statuses that count as planned for a release.
	 *
	 * @var list<string>
	 */
	public const COUNTED = ['planned', 'in progress', 'completed'];

	/**
	 * The release plan of every release an open window names, newest release first.
	 *
	 * @param array<int, array<string, mixed>> $environments Every environment, with `id`.
	 * @param array<int, array<string, mixed>> $windows      Every environment window.
	 *
	 * @return list<array{release: string, planned: int, total: int}>
	 */
	public static function open(array $environments, array $windows): array {
		$releases = [];
		foreach ($windows as $window) {
			$release = trim((string) ($window['release'] ?? ''));
			if ($release !== '' && in_array(($window['status'] ?? ''), ['planned', 'in progress'], true) === true) {
				$releases[$release] = true;
			}
		}

		$names = array_keys($releases);
		rsort($names, SORT_NATURAL);
		$plans = [];
		foreach ($names as $release) {
			$plans[] = self::count(environments: $environments, windows: $windows, release: (string) $release);
		}

		return $plans;
	}//end open()

	/**
	 * The release plan of one release.
	 *
	 * @param array<int, array<string, mixed>> $environments Every environment, with `id`.
	 * @param array<int, array<string, mixed>> $windows      Every environment window.
	 * @param string                           $release      The release, for example 2026.12.
	 *
	 * @return array{release: string, planned: int, total: int}
	 *
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public static function count(array $environments, array $windows, string $release): array {
		$hosted = [];
		foreach ($environments as $environment) {
			if (self::isHostedAndActive(environment: $environment) === true) {
				$hosted[(string) $environment['id']] = true;
			}
		}

		$planned = [];
		foreach ($windows as $window) {
			$environmentId = EnvironmentRowRules::idOf(value: ($window['environment'] ?? null));
			if (isset($hosted[$environmentId]) === true
				&& trim((string) ($window['release'] ?? '')) === $release
				&& in_array(($window['status'] ?? ''), self::COUNTED, true) === true
			) {
				$planned[$environmentId] = true;
			}
		}

		return ['release' => $release, 'planned' => count($planned), 'total' => count($hosted)];
	}//end count()

	/**
	 * Whether an environment counts for a release: active and not self-hosted.
	 *
	 * @param array<string, mixed> $environment The environment.
	 *
	 * @return bool
	 */
	public static function isHostedAndActive(array $environment): bool {
		return ($environment['status'] ?? '') === 'active' && ($environment['kind'] ?? '') !== 'self-hosted' && (string) ($environment['id'] ?? '') !== '';
	}//end isHostedAndActive()
}//end class
