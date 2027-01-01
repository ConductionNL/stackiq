<?php

/**
 * The licence posture figures of an in-production portfolio.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\LicensePosture
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\LicensePosture;

use DateTimeImmutable;
use Throwable;

/**
 * Counts the in-production deployments by licence type, as `portfolioPosture` in `src/utils/licensePosture.js` does.
 *
 * Each in-production usage is one unit. A usage is in production when it has a
 * start date in production and no phased-out date.
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
 */
final class LicensePostureFigures {
	public const OPEN = 'Open source';

	public const CLOSED = 'Closed source';

	public const UNKNOWN = 'Unknown';

	/**
	 * The posture of the in-production usages, weighted by deployment.
	 *
	 * @param array<int, array<string, mixed>> $modules The module data bags.
	 * @param array<int, array<string, mixed>> $usages  The usage data bags.
	 *
	 * @return array{total: int, open: int, closed: int, unknown: int, openShare: float|null, byLicense: array<string, int>}
	 *
	 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
	 */
	public function portfolio(array $modules, array $usages): array {
		$index = $this->moduleIndex(modules: $modules);
		$tally = ['total' => 0, 'open' => 0, 'closed' => 0, 'unknown' => 0];
		$mix   = [];

		foreach ($this->runningModules(usages: $usages, index: $index) as $module) {
			$tally = $this->counted(tally: $tally, type: self::licenseType(value: ($module['licentietype'] ?? null)));
			$name  = self::licenceName(module: $module);
			$mix[$name] = (($mix[$name] ?? 0) + 1);
		}

		return $tally + ['openShare' => self::openShare(tally: $tally), 'byLicense' => $mix];
	}//end portfolio()

	/**
	 * The open share among the deployments of a known licence type.
	 *
	 * @param array{open: int, closed: int} $tally The tally.
	 *
	 * @return float|null The share, or null when no type is known.
	 */
	private static function openShare(array $tally): ?float {
		$decided = ($tally['open'] + $tally['closed']);
		if ($decided === 0) {
			return null;
		}

		return ($tally['open'] / $decided);
	}//end openShare()

	/**
	 * The module data of each in-production usage, empty for a module the index does not hold.
	 *
	 * @param array<int, array<string, mixed>> $usages The usage records.
	 * @param array<string, array<string, mixed>> $index  The module data by id.
	 *
	 * @return array<int, array<string, mixed>> One module data bag per deployment.
	 */
	private function runningModules(array $usages, array $index): array {
		$running = [];
		foreach ($usages as $usage) {
			$usage = self::dataOf(record: $usage);
			if ($this->inProduction(usage: $usage) === true) {
				$running[] = ($index[self::relationId(value: ($usage['module'] ?? null))] ?? []);
			}
		}

		return $running;
	}//end runningModules()

	/**
	 * One more deployment of a licence type in a tally.
	 *
	 * @param array{total: int, open: int, closed: int, unknown: int} $tally The tally.
	 * @param string                                                  $type  The normalised licence type.
	 *
	 * @return array{total: int, open: int, closed: int, unknown: int} The tally with the deployment added.
	 */
	private function counted(array $tally, string $type): array {
		$tally['total']++;
		if ($type === self::OPEN) {
			$tally['open']++;
			return $tally;
		}

		if ($type === self::CLOSED) {
			$tally['closed']++;
			return $tally;
		}

		$tally['unknown']++;

		return $tally;
	}//end counted()

	/**
	 * The module data bags by module id, skipping a module without an id.
	 *
	 * @param array<int, array<string, mixed>> $modules The module records.
	 *
	 * @return array<string, array<string, mixed>> The module data by id.
	 */
	private function moduleIndex(array $modules): array {
		$index = [];
		foreach ($modules as $module) {
			$id = self::relationId(value: ($module['uuid'] ?? $module['id'] ?? ($module['@self']['id'] ?? null)));
			if ($id !== '') {
				$index[$id] = self::dataOf(record: $module);
			}
		}

		return $index;
	}//end moduleIndex()

	/**
	 * Whether a usage has started in production and is not phased out.
	 *
	 * @param array<string, mixed> $usage The usage data.
	 *
	 * @return boolean True when it is in production.
	 */
	private function inProduction(array $usage): bool {
		$started  = self::dated(value: ($usage['startDateInProduction'] ?? null));
		$finished = self::dated(value: ($usage['startDateOutPhased'] ?? null));

		return $started === true && $finished === false;
	}//end inProduction()

	/**
	 * Whether a value is a parseable date.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return boolean True when it is a non-blank, parseable date string.
	 */
	private static function dated(mixed $value): bool {
		if (is_string($value) === false || trim($value) === '') {
			return false;
		}

		try {
			new DateTimeImmutable($value);
		} catch (Throwable) {
			return false;
		}

		return true;
	}//end dated()

	/**
	 * The record's own data when it wraps it in `object`, else the record.
	 *
	 * @param mixed $record A record.
	 *
	 * @return array<string, mixed> The data bag.
	 */
	private static function dataOf(mixed $record): array {
		if (is_array($record) === false) {
			return [];
		}

		if (is_array($record['object'] ?? null) === true) {
			return $record['object'];
		}

		return $record;
	}//end dataOf()

	/**
	 * The id a relation value names: a string as it is, an object by its uuid or id.
	 *
	 * @param mixed $value A relation value.
	 *
	 * @return string The id, or '' when it names none.
	 */
	private static function relationId(mixed $value): string {
		if (is_string($value) === true) {
			return trim($value);
		}

		if (is_array($value) === false) {
			return '';
		}

		$id = ($value['uuid'] ?? $value['id'] ?? ($value['@self']['id'] ?? null));

		if (is_scalar($id) === true) {
			return trim((string)$id);
		}

		return '';
	}//end relationId()

	/**
	 * A licence type on the open, closed or unknown axis.
	 *
	 * @param mixed $value The raw `licentietype`.
	 *
	 * @return string One of the type constants.
	 */
	private static function licenseType(mixed $value): string {
		if ($value === self::OPEN || $value === self::CLOSED) {
			return $value;
		}

		return self::UNKNOWN;
	}//end licenseType()

	/**
	 * The licence a module names, or Unknown.
	 *
	 * @param array<string, mixed> $module The module data.
	 *
	 * @return string The licence name.
	 */
	private static function licenceName(array $module): string {
		$licence = ($module['licence'] ?? null);

		if (is_string($licence) === true && trim($licence) !== '') {
			return $licence;
		}

		return self::UNKNOWN;
	}//end licenceName()
}//end class
