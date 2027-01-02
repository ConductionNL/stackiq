<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ViewNodeTree;
use PHPUnit\Framework\TestCase;

final class ViewNodeTreeTest extends TestCase {

	public function testLeavesSkipBoxesLabelsAndNodesThatPointAtNothing(): void {
		$tree = new ViewNodeTree(view: ['viewNodes' => [
			['viewNodeId' => 'b1', 'name' => 'Box', 'elementRef' => 'box-element'],
			['viewNodeId' => 'n1', 'parent' => 'b1', 'elementRef' => 'c1'],
			['viewNodeId' => 'n2', 'type' => 'label', 'elementRef' => 'label-element'],
			['viewNodeId' => 'n3', 'name' => 'Nothing'],
			['viewNodeId' => 'n4', 'modelNodeId' => 'm4', 'elementRef' => 'e4'],
			'not a node',
		]]);

		self::assertSame(['c1', 'm4'], array_column($tree->leaves(), 0));
		self::assertSame('n1', $tree->leaves()[0][1]['viewNodeId']);
	}//end testLeavesSkipBoxesLabelsAndNodesThatPointAtNothing()

	public function testTheGroupIsTheNearestNamedBoxAndACycleEndsTheWalk(): void {
		$tree = new ViewNodeTree(view: ['viewNodes' => [
			['viewNodeId' => 'outer', 'name' => 'Outer'],
			['viewNodeId' => 'inner', 'parent' => 'outer'],
			['viewNodeId' => 'leaf', 'parent' => 'inner', 'elementRef' => 'c1'],
			['viewNodeId' => 'a', 'parent' => 'b'],
			['viewNodeId' => 'b', 'parent' => 'a'],
			['viewNodeId' => 'loose', 'parent' => 'a', 'elementRef' => 'c2'],
		]]);

		self::assertSame('Outer', $tree->groupName(node: ['parent' => 'inner']));
		self::assertSame('', $tree->groupName(node: ['parent' => 'a']));
		self::assertSame('', $tree->groupName(node: ['elementRef' => 'c3']));
	}//end testTheGroupIsTheNearestNamedBoxAndACycleEndsTheWalk()

	public function testAViewWithoutNodesHasNoLeaves(): void {
		self::assertSame([], (new ViewNodeTree(view: []))->leaves());
	}//end testAViewWithoutNodesHasNoLeaves()
}//end class
