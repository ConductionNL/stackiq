<?php

/**
 * The per-vendor rollup of the in-production licence posture.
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
 * The per-vendor rollup, as `perVendorRollup` in `src/utils/licensePosture.js` gives it.
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-vendor-rollup-and-the-organisation-report-are-backend-answers
 */
final class LicensePostureVendors {
	use LicenseRecords;

	/**
	 * The per-vendor rollup: for each vendor with in-production deployments, the deployment count, the
	 * licence-type mix and the annualised cost of the contracts of its usages (null when no contract applies).
	 *
	 * @param array{modules: array<int, array<string, mixed>>, usages: array<int, array<string, mixed>>} $catalogue The modules and usages.
	 * @param array<int, array<string, mixed>>                                                           $contracts The contract records.
	 *
	 * @return array<int, array{vendorId: string, deployments: int, mix: array<string, int>, annualCost: float|null}>
	 *
	 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-vendor-rollup-and-the-organisation-report-are-backend-answers
	 */
	public function vendors(array $catalogue, array $contracts): array {
		$index   = $this->moduleIndex(modules: $catalogue['modules']);
		$vendors = [];
		foreach ($catalogue['usages'] as $record) {
			$vendors = $this->deployed(vendors: $vendors, seen: ['record' => $record, 'index' => $index]);
		}

		return $this->costed(vendors: $vendors, rows: $this->costRows(contracts: $contracts));
	}//end vendors()

	/**
	 * The vendors as rows, each with the annualised cost of its usages' contracts.
	 *
	 * @param array<string, array<string, mixed>>                           $vendors The rollup, by vendor.
	 * @param array<int, array{usage: string, cost: mixed, period: mixed}> $rows    The contracts' usage, cost and period.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function costed(array $vendors, array $rows): array {
		$cost = new ContractAnnualCost();
		$out  = [];
		foreach ($vendors as $vendor) {
			$out[] = [
				'vendorId'    => $vendor['vendorId'],
				'deployments' => $vendor['deployments'],
				'mix'         => $vendor['mix'],
				'annualCost'  => $cost->forUsages(usageIds: $vendor['usageIds'], rows: $rows),
			];
		}

		return $out;
	}//end costed()

	/**
	 * The vendors with one more usage counted, when it is in production and its module has a vendor.
	 *
	 * @param array<string, array<string, mixed>>                           $vendors The rollup so far, by vendor.
	 * @param array{record: mixed, index: array<string, array<string, mixed>>} $seen    The usage record and the modules by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function deployed(array $vendors, array $seen): array {
		$usage = self::dataOf(record: $seen['record']);
		if ($this->inProduction(usage: $usage) === false) {
			return $vendors;
		}

		$module   = ($seen['index'][self::relationId(value: ($usage['module'] ?? null))] ?? []);
		$vendorId = self::relationId(value: ($module['provider'] ?? null));
		if ($vendorId === '') {
			return $vendors;
		}

		return $this->counted(vendors: $vendors, entry: ['vendorId' => $vendorId, 'module' => $module, 'record' => $seen['record']]);
	}//end deployed()

	/**
	 * The vendors with a deployment of the entry's module added to its vendor.
	 *
	 * @param array<string, array<string, mixed>>                       $vendors The rollup so far, by vendor.
	 * @param array{vendorId: string, module: array<string, mixed>, record: mixed} $entry   The vendor, its module and the usage record.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function counted(array $vendors, array $entry): array {
		$id                  = $entry['vendorId'];
		$mix                = [self::OPEN => 0, self::CLOSED => 0, self::UNKNOWN => 0];
		$vendors[$id]     ??= ['vendorId' => $id, 'deployments' => 0, 'mix' => $mix, 'usageIds' => []];
		$vendors[$id]['deployments']++;
		$vendors[$id]['mix'][self::licenseType(value: ($entry['module']['licentietype'] ?? null))]++;
		$usageId = self::usageId(record: $entry['record']);
		if ($usageId !== '') {
			$vendors[$id]['usageIds'][$usageId] = true;
		}

		return $vendors;
	}//end counted()

	/**
	 * The contracts as the rows the cost is added up from: the usage they belong to, the amount and the period.
	 *
	 * @param array<int, array<string, mixed>> $contracts The contract records.
	 *
	 * @return array<int, array{usage: string, cost: mixed, period: mixed}>
	 */
	private function costRows(array $contracts): array {
		$rows = [];
		foreach ($contracts as $record) {
			$contract = self::dataOf(record: $record);
			$rows[]   = [
				'usage'  => self::relationId(value: ($contract['usage'] ?? null)),
				'cost'   => ($contract['cost'] ?? null),
				'period' => ($contract['costPeriod'] ?? null),
			];
		}

		return $rows;
	}//end costRows()

	/**
	 * A usage record's uuid: its own id, its `@self` id or the id in its data; empty when it has none.
	 *
	 * @param mixed $record The usage record.
	 *
	 * @return string
	 */
	private static function usageId(mixed $record): string {
		if (is_array($record) === false) {
			return '';
		}

		return self::relationId(value: ($record['id'] ?? $record['@self']['id'] ?? self::dataOf(record: $record)['id'] ?? ''));
	}//end usageId()
}//end class
