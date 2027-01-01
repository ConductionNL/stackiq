<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ReferenceComponentPlate;
use PHPUnit\Framework\TestCase;

/**
 * REQ-RCC-002: the plate groups the components and a state filter narrows them.
 */
final class ReferenceComponentPlateTest extends TestCase {
	public function testComponentsKeepTheirGroupAndNameTheirApplications(): void {
		$plate = ReferenceComponentPlate::build(components: $this->components());

		self::assertSame(['Zaak', 'Financieel'], array_column($plate['groups'], 'name'));
		self::assertCount(4, $plate['items']);
		self::assertSame('Mozard, OpenZaak', $plate['items'][0]['applicationsText']);
		self::assertSame('overlap', $plate['items'][0]['state']);
		self::assertSame('Zaak', $plate['items'][0]['group']);
	}//end testComponentsKeepTheirGroupAndNameTheirApplications()

	public function testAComponentWithoutGroupCarriesAnEmptyGroupId(): void {
		$plate = ReferenceComponentPlate::build(components: $this->components());

		self::assertSame('', $plate['items'][3]['group']);
		self::assertNotContains('', array_column($plate['groups'], 'id'));
	}//end testAComponentWithoutGroupCarriesAnEmptyGroupId()

	public function testTheGapFilterKeepsOnlyGaps(): void {
		$plate = ReferenceComponentPlate::build(components: $this->components(), filter: 'gap');

		self::assertSame(['Kennisbank', 'Overig'], array_column($plate['items'], 'name'));
		self::assertSame(['Financieel'], array_column($plate['groups'], 'name'));
	}//end testTheGapFilterKeepsOnlyGaps()

	public function testTheFillableFilterKeepsFillableGapsAndNamesWhoFillsThem(): void {
		$plate = ReferenceComponentPlate::build(components: $this->components(), filter: 'fillable');

		self::assertSame(['Kennisbank'], array_column($plate['items'], 'name'));
		self::assertSame('Confluence', $plate['items'][0]['fillableByText']);
		self::assertTrue($plate['items'][0]['fillable']);
	}//end testTheFillableFilterKeepsFillableGapsAndNamesWhoFillsThem()

	public function testAnUnknownFilterReadsAsAll(): void {
		$plate = ReferenceComponentPlate::build(components: $this->components(), filter: 'nonsense');

		self::assertCount(4, $plate['items']);
	}//end testAnUnknownFilterReadsAsAll()

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function components(): array {
		return [
			[
				'id' => 'c1', 'name' => 'Zaakregistratie', 'group' => 'Zaak', 'state' => 'overlap', 'fillable' => false,
				'fillableBy' => [], 'documentation' => '',
				'applications' => [['moduleName' => 'Mozard'], ['moduleName' => 'OpenZaak']],
			],
			[
				'id' => 'c2', 'name' => 'Financiële', 'group' => 'Zaak', 'state' => 'covered', 'fillable' => false,
				'fillableBy' => [], 'documentation' => '', 'applications' => [['moduleName' => 'Key2']],
			],
			[
				'id' => 'c3', 'name' => 'Kennisbank', 'group' => 'Financieel', 'state' => 'gap', 'fillable' => true,
				'fillableBy' => ['Confluence'], 'documentation' => 'Docs', 'applications' => [],
			],
			[
				'id' => 'c4', 'name' => 'Overig', 'group' => '', 'state' => 'gap', 'fillable' => false,
				'fillableBy' => [], 'documentation' => '', 'applications' => [],
			],
		];
	}//end components()
}//end class
