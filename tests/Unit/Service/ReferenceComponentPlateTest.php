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
		$plate = (new ReferenceComponentPlate())->build(components: $this->components());

		self::assertSame(['Zaak', 'Financieel'], array_column($plate['groups'], 'name'));
		self::assertCount(4, $plate['items']);
		self::assertSame('Mozard, OpenZaak', $plate['items'][0]['applicationsText']);
		self::assertSame('overlap', $plate['items'][0]['state']);
		self::assertSame('Zaak', $plate['items'][0]['group']);
	}//end testComponentsKeepTheirGroupAndNameTheirApplications()

	public function testAComponentWithoutGroupCarriesAnEmptyGroupId(): void {
		$plate = (new ReferenceComponentPlate())->build(components: $this->components());

		self::assertSame('', $plate['items'][3]['group']);
		self::assertNotContains('', array_column($plate['groups'], 'id'));
	}//end testAComponentWithoutGroupCarriesAnEmptyGroupId()

	public function testTheGapFilterKeepsOnlyGaps(): void {
		$plate = (new ReferenceComponentPlate())->build(components: $this->components(), filter: 'gap');

		self::assertSame(['Kennisbank', 'Overig'], array_column($plate['items'], 'name'));
		self::assertSame(['Financieel'], array_column($plate['groups'], 'name'));
	}//end testTheGapFilterKeepsOnlyGaps()

	public function testTheFillableFilterKeepsFillableGapsAndNamesWhoFillsThem(): void {
		$plate = (new ReferenceComponentPlate())->build(components: $this->components(), filter: 'fillable');

		self::assertSame(['Kennisbank'], array_column($plate['items'], 'name'));
		self::assertSame('Confluence', $plate['items'][0]['fillableByText']);
		self::assertTrue($plate['items'][0]['fillable']);
	}//end testTheFillableFilterKeepsFillableGapsAndNamesWhoFillsThem()

	public function testACardNamesTheFilterChoicesItShowsUnder(): void {
		$items = (new ReferenceComponentPlate())->build(components: $this->components())['items'];

		self::assertSame(['overlap'], $items[0]['shows']);
		self::assertSame(['gap', 'fillable'], $items[2]['shows']);
	}//end testACardNamesTheFilterChoicesItShowsUnder()

	public function testAnUnknownFilterReadsAsAll(): void {
		$plate = (new ReferenceComponentPlate())->build(components: $this->components(), filter: 'nonsense');

		self::assertCount(4, $plate['items']);
	}//end testAnUnknownFilterReadsAsAll()

	public function testAViewDrawsItsLeafNodesInTheNearestNamedBox(): void {
		$view = ['viewNodes' => [
			['viewNodeId' => 'n1', 'name' => 'Zaakgericht', 'type' => 'group'],
			['viewNodeId' => 'n2', 'parent' => 'n1', 'elementRef' => 'c1'],
			['viewNodeId' => 'n3', 'parent' => 'n1', 'type' => 'label', 'name' => 'Caption'],
			['viewNodeId' => 'n4', 'elementRef' => 'c2'],
		]];

		$plate = (new ReferenceComponentPlate())->buildForView(view: $view, components: $this->components());

		self::assertSame(['Zaakregistratie', 'Financiële'], array_column($plate['items'], 'name'));
		self::assertSame(['Zaakgericht'], array_column($plate['groups'], 'name'));
		self::assertSame(['Zaakgericht', ''], array_column($plate['items'], 'group'));
	}//end testAViewDrawsItsLeafNodesInTheNearestNamedBox()

	public function testANodeTheCoverageDoesNotKnowReadsItsStateFromTheApplicationsTheViewLists(): void {
		$view = ['viewNodes' => [
			['viewNodeId' => 'n1', 'elementRef' => 'x1', 'name' => 'Unknown', 'usage' => [['_linked_module' => ['name' => 'One']], ['moduleName' => 'Two']]],
			['viewNodeId' => 'n2', 'elementRef' => 'x2', 'name' => 'No usage'],
		]];

		$plate = (new ReferenceComponentPlate())->buildForView(view: $view, components: []);

		self::assertCount(1, $plate['items']);
		self::assertSame('overlap', $plate['items'][0]['state']);
		self::assertSame('One, Two', $plate['items'][0]['applicationsText']);
	}//end testANodeTheCoverageDoesNotKnowReadsItsStateFromTheApplicationsTheViewLists()

	public function testAComponentShownTwiceOnAViewIsOneCardAndTheFilterStillApplies(): void {
		$view = ['viewNodes' => [
			['viewNodeId' => 'n1', 'elementRef' => 'c3'],
			['viewNodeId' => 'n2', 'elementRef' => 'c3'],
			['viewNodeId' => 'n3', 'elementRef' => 'c1'],
		]];

		self::assertCount(2, (new ReferenceComponentPlate())->buildForView(view: $view, components: $this->components())['items']);
		self::assertSame(['Kennisbank'], array_column((new ReferenceComponentPlate())->narrow(plate: (new ReferenceComponentPlate())->buildForView(view: $view, components: $this->components()), filter: 'gap')['items'], 'name'));
	}//end testAComponentShownTwiceOnAViewIsOneCardAndTheFilterStillApplies()

	public function testNarrowingKeepsOnlyTheGroupsItsCardsStillName(): void {
		$view = ['viewNodes' => [
			['viewNodeId' => 'b1', 'name' => 'Box one', 'type' => 'group'],
			['viewNodeId' => 'b2', 'name' => 'Box two', 'type' => 'group'],
			['viewNodeId' => 'n1', 'parent' => 'b1', 'elementRef' => 'c1'],
			['viewNodeId' => 'n2', 'parent' => 'b2', 'elementRef' => 'c3'],
		]];
		$plates = new ReferenceComponentPlate();
		$plate  = $plates->buildForView(view: $view, components: $this->components());

		$narrowed = $plates->narrow(plate: $plate, filter: 'gap');

		self::assertSame(['Box one', 'Box two'], array_column($plate['groups'], 'name'));
		self::assertSame(['Kennisbank'], array_column($narrowed['items'], 'name'));
		self::assertSame(['Box two'], array_column($narrowed['groups'], 'name'));
		self::assertSame($plate, $plates->narrow(plate: $plate, filter: 'all'));
	}//end testNarrowingKeepsOnlyTheGroupsItsCardsStillName()

	public function testAnUnknownNodeWithOneApplicationIsCoveredAndNamedByItsModelNode(): void {
		$view = ['viewNodes' => [
			['viewNodeId' => 'n1', 'modelNodeId' => 'm1', 'elementRef' => 'ignored', 'usage' => [['module' => ['name' => 'Only']]]],
		]];

		$items = (new ReferenceComponentPlate())->buildForView(view: $view, components: [])['items'];

		self::assertCount(1, $items);
		self::assertSame('m1', $items[0]['id']);
		self::assertSame('m1', $items[0]['name']);
		self::assertSame('covered', $items[0]['state']);
		self::assertSame('Only', $items[0]['applicationsText']);
	}//end testAnUnknownNodeWithOneApplicationIsCoveredAndNamedByItsModelNode()

	public function testPeersAreWrittenOnTheCardsByIdOrIdentifierWithHeldBackCountsMarked(): void {
		$components = [
			['id' => 'c1', 'identifier' => 'id-c1', 'name' => 'One', 'group' => '', 'state' => 'gap', 'applications' => []],
			['id' => 'c2', 'identifier' => 'id-c2', 'name' => 'Two', 'group' => '', 'state' => 'gap', 'applications' => []],
			['id' => 'c3', 'identifier' => 'id-c3', 'name' => 'Three', 'group' => '', 'state' => 'gap', 'applications' => []],
		];
		$peers = [
			['referenceComponent' => 'c1', 'applications' => [['moduleName' => 'OpenZaak', 'count' => 21], ['moduleName' => 'Rare', 'count' => null, 'fewerThan' => 5]]],
			['referenceComponent' => 'id-c2', 'applications' => [['moduleName' => 'Mozard', 'count' => 4]]],
		];

		$plate = (new ReferenceComponentPlate())->withPeers(plate: (new ReferenceComponentPlate())->build(components: $components), peers: $peers);

		self::assertSame('OpenZaak (21), Rare (<5)', $plate['items'][0]['peersText']);
		self::assertSame('Mozard (4)', $plate['items'][1]['peersText']);
		self::assertSame('', $plate['items'][2]['peersText']);
	}//end testPeersAreWrittenOnTheCardsByIdOrIdentifierWithHeldBackCountsMarked()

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
