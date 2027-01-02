<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\LicensePosture;

use OCA\Stackiq\Service\LicensePosture\LicensePostureSaas;
use PHPUnit\Framework\TestCase;

/**
 * The PHP SaaS rows are the rows `saasSubscriptionRows` in `src/utils/saasSubscriptions.js` gives.
 *
 * @spec openspec/changes/declarative-pages-g3-1-license-posture/specs/software-license-posture/spec.md
 */
final class LicensePostureSaasTest extends TestCase {
	public function testOnlySaasUsagesAreRowsWithSupplierCostAndBuyingFacts(): void {
		$rows = (new LicensePostureSaas())->rows(
			catalogue: [
				'modules' => [['id' => 'm1', 'provider' => 'v1'], ['id' => 'm2', 'provider' => 'v2']],
				'usages'  => [
					['id' => 'u1', 'module' => 'm1', 'consumer' => 'org-1', 'cloudServiceModel' => 'SaaS', 'buyingDepartment' => 'HR', 'boughtOutsideIt' => true],
					['id' => 'u2', 'module' => 'm2', 'consumer' => 'org-2', 'cloudServiceModel' => ['IaaS', 'SaaS']],
					['id' => 'u3', 'module' => 'm1', 'consumer' => 'org-1', 'cloudServiceModel' => 'On-premise'],
				],
			],
			contracts: [['usage' => 'u2', 'cost' => 100, 'costPeriod' => 'Monthly']]
		);

		self::assertSame(['u2', 'u1'], array_column($rows, 'usageId'));
		self::assertEquals(1200, $rows[0]['annualCost']);
		self::assertSame('v2', $rows[0]['supplierId']);
		self::assertFalse($rows[0]['boughtOutsideIt']);
		self::assertSame(
			['usageId' => 'u1', 'moduleId' => 'm1', 'supplierId' => 'v1', 'consumerId' => 'org-1', 'department' => 'HR', 'boughtOutsideIt' => true, 'annualCost' => null],
			$rows[1]
		);
	}//end testOnlySaasUsagesAreRowsWithSupplierCostAndBuyingFacts()

	public function testNoUsagesGiveNoRows(): void {
		self::assertSame([], (new LicensePostureSaas())->rows(catalogue: ['modules' => [], 'usages' => []], contracts: []));
	}//end testNoUsagesGiveNoRows()
}//end class
