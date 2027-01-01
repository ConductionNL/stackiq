<?php

/**
 * Unit tests for BulkSyncResults
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\ModuleCompliance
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

namespace OCA\Stackiq\Tests\Unit\Service\ModuleCompliance;

use OCA\Stackiq\Service\ModuleCompliance\BulkSyncResults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests what a bulk sync of module standards records per module.
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-an-admin-updates-the-standards-of-every-application-in-one-action
 */
#[CoversClass(BulkSyncResults::class)]
class BulkSyncResultsTest extends TestCase {

	/**
	 * A module as the bulk sync passes it
	 *
	 * @param array $standards The current and new standards
	 *
	 * @return array
	 */
	private static function module(array $standards = [['old'], ['sv-1', 'sv-2']]): array {
		return ['uuid' => 'mod-1', 'name' => 'Zaak', 'complianceCount' => 3, 'standards' => $standards];
	}//end module()

	/**
	 * A new result has every counter at zero and empty lists.
	 *
	 * @return void
	 */
	public function testANewResultIsEmpty(): void {
		$results = (new BulkSyncResults())->toArray();

		$this->assertSame(expected: 0, actual: $results['totalProcessed']);
		$this->assertSame(expected: 0, actual: $results['modulesUpdated']);
		$this->assertSame(expected: [], actual: $results['errors']);
		$this->assertSame(expected: [], actual: $results['modules']);
		$this->assertSame(expected: [], actual: $results['samples']['modulesSkipped']);
	}//end testANewResultIsEmpty()

	/**
	 * An updated module counts its new standards and lands in the module list and the samples.
	 *
	 * @return void
	 */
	public function testAnUpdatedModuleIsCountedListedAndSampled(): void {
		$results = new BulkSyncResults();
		$results->moduleUpdated(module: self::module());
		$array = $results->toArray();

		$this->assertSame(expected: 1, actual: $array['modulesUpdated']);
		$this->assertSame(expected: 2, actual: $array['standardsAdded']);
		$this->assertSame(
			expected: [
				'uuid'               => 'mod-1',
				'name'               => 'Zaak',
				'status'             => 'updated',
				'reason'             => 'Standards updated',
				'complianceCount'    => 3,
				'currentStandaarden' => ['old'],
				'newStandaarden'     => ['sv-1', 'sv-2'],
				'standardsCount'     => 2,
			],
			actual: $array['modules'][0]
		);
		$this->assertSame(expected: ['old'], actual: $array['samples']['modulesUpdated'][0]['oldStandaarden']);
	}//end testAnUpdatedModuleIsCountedListedAndSampled()

	/**
	 * A module without standards lists empty standards, whatever it currently holds.
	 *
	 * @return void
	 */
	public function testAModuleWithoutStandardsListsEmptyStandards(): void {
		$results = new BulkSyncResults();
		$results->moduleWithoutStandards(module: self::module(standards: [['old'], []]));
		$array = $results->toArray();

		$this->assertSame(expected: 1, actual: $array['modulesWithNoStandards']);
		$this->assertSame(expected: 3, actual: $array['complianceMissingStandaardversie']);
		$this->assertSame(expected: [], actual: $array['modules'][0]['currentStandaarden']);
		$this->assertSame(expected: 'skipped', actual: $array['modules'][0]['status']);
		$this->assertSame(
			expected: 'No standaardversie found in 3 compliance object(s)',
			actual: $array['samples']['modulesSkipped'][0]['reason']
		);
	}//end testAModuleWithoutStandardsListsEmptyStandards()

	/**
	 * A missing module is an error and a listed module with status error.
	 *
	 * @return void
	 */
	public function testAMissingModuleIsAnError(): void {
		$results = new BulkSyncResults();
		$results->moduleNotFound(module: ['uuid' => 'mod-9', 'complianceCount' => 2]);
		$array = $results->toArray();

		$this->assertSame(expected: 1, actual: $array['modulesNotFound']);
		$this->assertSame(expected: ['Module not found for UUID: mod-9'], actual: $array['errors']);
		$row = $array['modules'][0];
		$this->assertSame(expected: ['Not Found', 'error', 0], actual: [$row['name'], $row['status'], $row['standardsCount']]);
	}//end testAMissingModuleIsAnError()

	/**
	 * At most five skipped modules are sampled, while every one is listed and counted.
	 *
	 * @return void
	 */
	public function testSamplesStopAtFive(): void {
		$results = new BulkSyncResults();
		for ($i = 0; $i < 7; $i++) {
			$results->moduleUpToDate(module: self::module(standards: [['sv-1'], ['sv-1']]));
		}

		$array = $results->toArray();
		$this->assertSame(expected: 7, actual: $array['modulesAlreadyUpToDate']);
		$this->assertCount(expectedCount: 7, haystack: $array['modules']);
		$this->assertCount(expectedCount: 5, haystack: $array['samples']['modulesSkipped']);
	}//end testSamplesStopAtFive()

	/**
	 * Compliance objects are sampled by whether they carry a standaardversie, and a missing module reference is an error.
	 *
	 * @return void
	 */
	public function testComplianceSamplesAndMissingModuleReferences(): void {
		$with = new class {
			/**
			 * The id
			 *
			 * @return int
			 */
			public function getId(): int {
				return 4;
			}

			/**
			 * The data
			 *
			 * @return array
			 */
			public function getObject(): array {
				return ['uuid' => 'c-4', 'module' => 'mod-1', 'standardVersion' => 'sv-1'];
			}
		};
		$results = new BulkSyncResults();
		$results->sampleComplianceObject(complianceObject: $with);
		$results->complianceMissingModule(complianceId: 8);
		$results->setCount(counter: 'totalProcessed', value: 2);
		$array = $results->toArray();

		$this->assertSame(
			expected: [['id' => 4, 'uuid' => 'c-4', 'module' => 'mod-1', 'standardVersion' => 'sv-1']],
			actual: $array['samples']['complianceWithStandaardversie']
		);
		$this->assertSame(expected: 1, actual: $array['complianceMissingModule']);
		$this->assertSame(expected: ['Compliance object has no module reference: 8'], actual: $array['errors']);
		$this->assertSame(expected: 2, actual: $array['totalProcessed']);
	}//end testComplianceSamplesAndMissingModuleReferences()
}//end class
