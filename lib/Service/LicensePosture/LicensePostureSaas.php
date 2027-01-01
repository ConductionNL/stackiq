<?php

/**
 * The SaaS subscriptions of the licence posture.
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
 * @spec openspec/changes/declarative-pages-g3-1-license-posture/specs/software-license-posture/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\LicensePosture;

/**
 * The SaaS subscriptions as rows, as `saasSubscriptionRows` in `src/utils/saasSubscriptions.js` gives them.
 *
 * @spec openspec/changes/declarative-pages-g3-1-license-posture/specs/software-license-posture/spec.md
 */
final class LicensePostureSaas {
	use LicenseRecords;

	/**
	 * The cloud service model that marks a usage as a SaaS subscription.
	 */
	public const SAAS = 'SaaS';

	/**
	 * One row per SaaS usage: the usage, its module, the module's supplier, the consuming organisation, the
	 * buying department, whether it was bought outside IT and the annualised cost of its contracts (null
	 * without a contract). The highest yearly cost comes first, unknown costs last.
	 *
	 * @param array{modules: array<int, array<string, mixed>>, usages: array<int, array<string, mixed>>} $catalogue The modules and usages.
	 * @param array<int, array<string, mixed>>                                                           $contracts The contract records.
	 *
	 * @return array<int, array{usageId: string, moduleId: string, supplierId: string, consumerId: string,
	 *     department: string, boughtOutsideIt: bool, annualCost: float|null}>
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-license-posture/specs/software-license-posture/spec.md
	 */
	public function rows(array $catalogue, array $contracts): array {
		$suppliers = [];
		foreach ($this->moduleIndex(modules: $catalogue['modules']) as $moduleId => $module) {
			$suppliers[$moduleId] = self::relationId(value: ($module['provider'] ?? null));
		}

		$costRows = $this->costRows(contracts: $contracts);
		$cost     = new ContractAnnualCost();
		$rows     = [];
		foreach ($catalogue['usages'] as $record) {
			$usage = self::dataOf(record: $record);
			if (self::isSaas(usage: $usage) === false) {
				continue;
			}

			$usageId  = self::relationId(value: ($record['id'] ?? $record['@self']['id'] ?? $usage['id'] ?? ''));
			$moduleId = self::relationId(value: ($usage['module'] ?? null));
			$rows[]   = [
				'usageId'         => $usageId,
				'moduleId'        => $moduleId,
				'supplierId'      => ($suppliers[$moduleId] ?? ''),
				'consumerId'      => self::relationId(value: ($usage['consumer'] ?? null)),
				'department'      => (string)($usage['buyingDepartment'] ?? ''),
				'boughtOutsideIt' => (($usage['boughtOutsideIt'] ?? false) === true),
				'annualCost'      => $this->annualCost(usageId: $usageId, costRows: $costRows, cost: $cost),
			];
		}

		usort($rows, static fn (array $left, array $right): int => (($right['annualCost'] ?? -1) <=> ($left['annualCost'] ?? -1)));

		return $rows;
	}//end rows()

	/**
	 * The annualised cost of one usage's contracts, or null when no contract names the usage.
	 *
	 * @param string                                                         $usageId  The usage.
	 * @param array<int, array{usage: string, cost: mixed, period: mixed}> $costRows The contracts' usage, cost and period.
	 * @param ContractAnnualCost                                             $cost     The cost arithmetic.
	 *
	 * @return float|null
	 */
	private function annualCost(string $usageId, array $costRows, ContractAnnualCost $cost): ?float {
		if ($usageId === '') {
			return null;
		}

		return $cost->forUsages(usageIds: [$usageId => true], rows: $costRows);
	}//end annualCost()

	/**
	 * The contracts as cost rows: the usage they belong to, the amount and the period.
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
	 * Whether a usage's cloud service model (one value or a list) is SaaS.
	 *
	 * @param array<string, mixed> $usage The usage's data.
	 *
	 * @return bool
	 */
	private static function isSaas(array $usage): bool {
		$hosting = ($usage['cloudServiceModel'] ?? null);
		if (is_array($hosting) === false) {
			$hosting = [$hosting];
		}

		return in_array(self::SAAS, $hosting, true);
	}//end isSaas()
}//end class
