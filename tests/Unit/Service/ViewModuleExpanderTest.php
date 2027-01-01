<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

/**
 * The module overlay nodes the view enrichment adds to a GEMMA view.
 *
 * @spec openspec/specs/view-enrichment-api/spec.md
 */

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ViewModuleExpander;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ViewModuleExpanderTest extends TestCase {
	/**
	 * A view with two referentiecomponenten and one unrelated element.
	 *
	 * @return array
	 */
	private static function baseView(): array {
		return [
			'id' => 'view-1',
			'viewNodes' => [
				['viewNodeId' => 'vn-r1', 'modelNodeId' => 'rc-1', 'name' => 'Zaakregistratie', 'x' => 100, 'y' => 200, 'width' => 300, 'height' => 150],
				['viewNodeId' => 'vn-r2', 'modelNodeId' => 'rc-2', 'name' => 'Klantbeeld', 'x' => 500, 'y' => 200, 'width' => 200, 'height' => 100],
				['viewNodeId' => 'vn-x', 'modelNodeId' => 'other', 'name' => 'Iets anders', 'x' => 0, 'y' => 0, 'width' => 50, 'height' => 50],
			],
		];
	}

	/**
	 * An expander over the given modules data.
	 *
	 * @param array $modules The modules data.
	 *
	 * @return ViewModuleExpander
	 */
	private function expander(array $modules): ViewModuleExpander {
		return new ViewModuleExpander($this->createMock(LoggerInterface::class), static fn (): array => $modules);
	}

	/**
	 * @spec openspec/specs/view-enrichment-api/spec.md#enriched-response-contains-module-nodes
	 */
	public function testEveryModuleReferentiecomponentMatchAddsAModuleNodeInViewNodeFormat(): void {
		$modules = [
			['id' => 'mod-a', 'name' => 'Zaaksysteem', 'referentiecomponenten' => ['rc-1', 'rc-2']],
			['id' => 'mod-b', 'name' => 'Portaal', 'referenceComponents' => [['id' => 'rc-2']]],
			['id' => 'mod-c', 'name' => 'Los', 'referentiecomponenten' => ['rc-unknown']],
		];

		[$view] = $this->expander($modules)->expandModulesToViewNodes([self::baseView()]);

		$base = array_slice($view['viewNodes'], 0, 3);
		$this->assertSame(self::baseView()['viewNodes'], $base, 'the base nodes stay as they were');

		$added = array_slice($view['viewNodes'], 3);
		// mod-a matches rc-1 and rc-2, mod-b matches rc-2, mod-c matches nothing on this view.
		$this->assertCount(3, $added);

		$expectedParents = [['mod-a', 'vn-r1'], ['mod-a', 'vn-r2'], ['mod-b', 'vn-r2']];
		foreach ($added as $i => $node) {
			foreach (['viewNodeId', 'modelNodeId', 'name', 'type', 'x', 'y', 'width', 'height', 'parent', 'color', 'borderColor'] as $field) {
				$this->assertArrayHasKey($field, $node, "module node $i lacks $field");
				$this->assertNotNull($node[$field], "module node $i has an empty $field");
			}

			$this->assertSame($expectedParents[$i][0], $node['modelNodeId']);
			$this->assertSame($expectedParents[$i][1], $node['parent'], 'parent is the referentiecomponent viewNodeId');
			$this->assertTrue($node['_isModuleExpansion']);
		}

		$ids = array_column($view['viewNodes'], 'viewNodeId');
		$this->assertSame(count($ids), count(array_unique($ids)), 'every viewNodeId is unique');
	}

	/**
	 * @spec openspec/specs/view-enrichment-api/spec.md#no-matching-modules-exist
	 */
	public function testModulesThatMatchNoReferentiecomponentLeaveOnlyTheBaseNodes(): void {
		$modules = [
			['id' => 'mod-c', 'name' => 'Los', 'referentiecomponenten' => ['rc-unknown']],
			['id' => 'mod-d', 'name' => 'Zonder koppeling'],
		];

		$views = $this->expander($modules)->expandModulesToViewNodes([self::baseView()]);

		$this->assertSame([self::baseView()], $views);
	}

	/**
	 * @spec openspec/specs/view-enrichment-api/spec.md#no-matching-modules-exist
	 */
	public function testNoModulesAtAllLeaveOnlyTheBaseNodes(): void {
		$views = $this->expander([])->expandModulesToViewNodes([self::baseView()]);

		$this->assertSame([self::baseView()], $views);
	}

	/**
	 * Each module node comes with a synthetic specialization relationship to its referentiecomponent node;
	 * a view without module matches keeps only its own relationships.
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-module-enrichment-adds-specialization-relationships
	 *
	 * @return void
	 */
	public function testEachModuleNodeIsTiedToItsReferentiecomponentBySpecialization(): void {
		$modules = [
			['id' => 'mod-a', 'name' => 'Zaaksysteem', 'referentiecomponenten' => ['rc-1', 'rc-2']],
			['id' => 'mod-b', 'name' => 'Portaal', 'referenceComponents' => [['id' => 'rc-2']]],
			['id' => 'mod-c', 'name' => 'Los', 'referentiecomponenten' => ['rc-unknown']],
		];
		$base = self::baseView();
		$base['viewRelationships'] = [['viewRelationshipId' => 'r-1', 'sourceId' => 'vn-r1', 'targetId' => 'vn-r2', 'type' => 'Flow']];

		[$view] = $this->expander($modules)->expandModulesToViewNodes([$base]);

		$this->assertSame($base['viewRelationships'][0], $view['viewRelationships'][0], 'the base relationship stays as it was');
		$added = array_slice($view['viewRelationships'], 1);
		$moduleNodes = array_slice($view['viewNodes'], 3);
		$this->assertCount(3, $added);
		foreach ($added as $i => $relationship) {
			$this->assertSame('Specialization', $relationship['type']);
			$this->assertSame($moduleNodes[$i]['viewNodeId'], $relationship['sourceId'], 'the module node is the source');
			$this->assertSame($moduleNodes[$i]['parent'], $relationship['targetId'], 'its referentiecomponent node is the target');
			$this->assertTrue($relationship['_isModuleExpansion']);
		}

		$this->assertSame(['vn-r1', 'vn-r2', 'vn-r2'], array_column($added, 'targetId'));

		$unmatched = self::baseView();
		[$plain] = $this->expander([['id' => 'mod-c', 'referentiecomponenten' => ['rc-unknown']]])->expandModulesToViewNodes([$unmatched]);
		$this->assertArrayNotHasKey('viewRelationships', $plain, 'no module matched, so nothing is added');
	}//end testEachModuleNodeIsTiedToItsReferentiecomponentBySpecialization()
}
