<?php

/**
 * Tests for LicensePostureSeats.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/licence-seats/spec.md#requirement-req-lsc-003-the-license-posture-page-shall-list-every-counted-licence-contract-with-its-seat-state-over-use-first
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\LicensePosture\LicensePostureSeats;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The seat rows of the licence posture, as the JavaScript `seatRows` gave them.
 */
#[CoversClass(LicensePostureSeats::class)]
class LicensePostureSeatsTest extends TestCase {
	public function testOverUseComesFirstWithTheMostOverAhead(): void {
		$contracts = [
			['id' => 'a', 'licenceMetric' => 'Per user', 'licencesBought' => 10, 'licencesInUse' => 5],
			['id' => 'b', 'licenceMetric' => 'Per user', 'licencesBought' => 10, 'licencesInUse' => 12],
			['id' => 'c', 'licenceMetric' => 'Per user', 'licencesBought' => 10, 'licencesInUse' => 30],
		];

		$rows = (new LicensePostureSeats())->rows(contracts: $contracts, usages: []);

		self::assertSame(['c', 'b', 'a'], array_column($rows, 'contractId'));
		self::assertSame(['over', 'over', 'within'], array_column($rows, 'state'));
		self::assertSame([20, 2, 0], array_column($rows, 'over'));
	}//end testOverUseComesFirstWithTheMostOverAhead()

	public function testAContractThatCountsNoSeatsIsLeftOut(): void {
		$contracts = [
			['id' => 'uncounted', 'licenceMetric' => 'Per organisation', 'licencesBought' => 1, 'licencesInUse' => 1],
			['id' => 'other', 'licenceMetric' => 'Other', 'licencesBought' => 1, 'licencesInUse' => 1],
			['id' => 'no-metric', 'licencesBought' => 5, 'licencesInUse' => 1],
			['id' => 'no-bought', 'licenceMetric' => 'Per user', 'licencesInUse' => 1],
			['id' => 'fractional', 'licenceMetric' => 'Per user', 'licencesBought' => 2.5],
			['id' => 'negative', 'licenceMetric' => 'Per user', 'licencesBought' => -3],
		];

		self::assertSame([], (new LicensePostureSeats())->rows(contracts: $contracts, usages: []));
	}//end testAContractThatCountsNoSeatsIsLeftOut()

	public function testAnEmptyCountInUseIsUnknownAndTheUsageNamesTheApplicationAndOrganisation(): void {
		$contracts = [['id' => 'c', 'contractNumber' => 'C-9', 'usage' => ['uuid' => 'u1'], 'licenceMetric' => 'Per device', 'licencesBought' => '7', 'licencesInUse' => '']];
		$usages    = [['id' => 'u1', 'module' => 'm1', 'consumer' => ['id' => 'org-1']]];

		$rows = (new LicensePostureSeats())->rows(contracts: $contracts, usages: $usages);

		self::assertSame(
			[['contractId' => 'c', 'contractNumber' => 'C-9', 'moduleId' => 'm1', 'consumerId' => 'org-1', 'metric' => 'Per device', 'bought' => 7, 'inUse' => null, 'state' => 'unknown', 'over' => 0]],
			$rows
		);
	}//end testAnEmptyCountInUseIsUnknownAndTheUsageNamesTheApplicationAndOrganisation()

	public function testAnEnvelopeRecordIsReadThroughItsObject(): void {
		$contracts = [['uuid' => 'c1', 'object' => ['licenceMetric' => 'Per user', 'licencesBought' => 3, 'licencesInUse' => 3]]];

		$rows = (new LicensePostureSeats())->rows(contracts: $contracts, usages: []);

		self::assertSame('c1', $rows[0]['contractId']);
		self::assertSame('within', $rows[0]['state']);
	}//end testAnEnvelopeRecordIsReadThroughItsObject()
}//end class
