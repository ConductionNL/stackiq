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

/**
 * Counts the in-production deployments by licence type, as `portfolioPosture` in `src/utils/licensePosture.js` does.
 *
 * Each in-production usage is one unit. A usage is in production when it has a
 * start date in production and no phased-out date.
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
 */
final class LicensePostureFigures {
	use LicenseRecords;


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
	 * The open-source-first posture of one organisation, as `perOrganisationPosture` gives it: the
	 * open and closed share of the applications it runs, and the closed-source modules behind the
	 * closed share.
	 *
	 * @param string                                                                                     $organisation The organisation's uuid.
	 * @param array{modules: array<int, array<string, mixed>>, usages: array<int, array<string, mixed>>} $catalogue    The modules and usages.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-vendor-rollup-and-the-organisation-report-are-backend-answers
	 */
	public function organisation(string $organisation, array $catalogue): array {
		$tally  = ['total' => 0, 'open' => 0, 'closed' => 0, 'unknown' => 0];
		$closed = [];
		foreach ($this->typesRunBy(organisation: $organisation, catalogue: $catalogue) as [$moduleId, $type]) {
			$tally = $this->counted(tally: $tally, type: $type);
			if ($type === self::CLOSED) {
				$closed[$moduleId] = true;
			}
		}

		return $tally + ['openShare' => self::openShare(tally: $tally), 'closedContributors' => array_map('strval', array_keys($closed))];
	}//end organisation()

	/**
	 * The module id and licence type of each in-production usage of an organisation.
	 *
	 * @param string                                                                                     $organisation The organisation's uuid.
	 * @param array{modules: array<int, array<string, mixed>>, usages: array<int, array<string, mixed>>} $catalogue    The modules and usages.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function typesRunBy(string $organisation, array $catalogue): array {
		$index = $this->moduleIndex(modules: $catalogue['modules']);
		$found = [];
		foreach ($catalogue['usages'] as $record) {
			$usage = self::dataOf(record: $record);
			if ($this->inProduction(usage: $usage) === false || self::relationId(value: ($usage['consumer'] ?? null)) !== $organisation) {
				continue;
			}

			$moduleId = self::relationId(value: ($usage['module'] ?? null));
			$found[]  = [$moduleId, self::licenseType(value: (($index[$moduleId] ?? [])['licentietype'] ?? null))];
		}

		return $found;
	}//end typesRunBy()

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
