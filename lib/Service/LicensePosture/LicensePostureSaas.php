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
		$suppliers = $this->supplierIndex(modules: $catalogue['modules']);
		$costRows  = $this->costRows(contracts: $contracts);
		$rows      = [];
		foreach ($catalogue['usages'] as $record) {
			$usage = self::dataOf(record: $record);
			if (self::isSaas(usage: $usage) === true) {
				$rows[] = $this->row(record: $record, usage: $usage, context: ['suppliers' => $suppliers, 'costRows' => $costRows]);
			}
		}

		usort($rows, static fn (array $left, array $right): int => (($right['annualCost'] ?? -1) <=> ($left['annualCost'] ?? -1)));

		return $rows;
	}//end rows()

	/**
	 * The supplier id of every module, by module id.
	 *
	 * @param array<int, array<string, mixed>> $modules The module records.
	 *
	 * @return array<string, string>
	 */
	private function supplierIndex(array $modules): array {
		$suppliers = [];
		foreach ($this->moduleIndex(modules: $modules) as $moduleId => $module) {
			$suppliers[$moduleId] = self::relationId(value: ($module['provider'] ?? null));
		}

		return $suppliers;
	}//end supplierIndex()

	/**
	 * The row of one SaaS usage.
	 *
	 * @param mixed                $record  The usage record.
	 * @param array<string, mixed> $usage   The usage's data.
	 * @param array<string, mixed> $context The supplier index and the contracts' cost rows.
	 *
	 * @return array<string, mixed>
	 */
	private function row(mixed $record, array $usage, array $context): array {
		$usageId  = self::relationId(value: ($record['id'] ?? $record['@self']['id'] ?? $usage['id'] ?? ''));
		$moduleId = self::relationId(value: ($usage['module'] ?? null));

		return [
			'usageId'         => $usageId,
			'moduleId'        => $moduleId,
			'supplierId'      => ($context['suppliers'][$moduleId] ?? ''),
			'consumerId'      => self::relationId(value: ($usage['consumer'] ?? null)),
			'department'      => (string)($usage['buyingDepartment'] ?? ''),
			'boughtOutsideIt' => (($usage['boughtOutsideIt'] ?? false) === true),
			'annualCost'      => $this->annualCost(usageId: $usageId, costRows: $context['costRows']),
		];
	}//end row()

	/**
	 * The annualised cost of one usage's contracts, or null when no contract names the usage.
	 *
	 * @param string                                                         $usageId  The usage.
	 * @param array<int, array{usage: string, cost: mixed, period: mixed}> $costRows The contracts' usage, cost and period.
	 *
	 * @return float|null
	 */
	private function annualCost(string $usageId, array $costRows): ?float {
		if ($usageId === '') {
			return null;
		}

		return (new ContractAnnualCost())->forUsages(usageIds: [$usageId => true], rows: $costRows);
	}//end annualCost()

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
