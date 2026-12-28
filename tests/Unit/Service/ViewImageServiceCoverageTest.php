<?php

/**
 * Coverage tests for the view renderer edge cases.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Stackiq\Service\ViewImageService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests the renderer on malformed nodes and connections.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 */
#[CoversClass(\OCA\Stackiq\Service\ViewImageService::class)]
#[CoversClass(\OCA\Stackiq\Service\ViewGeometry::class)]
class ViewImageServiceCoverageTest extends TestCase {

	/**
	 * Nodes without an id are skipped, and a bendpoint at the centre of a box
	 * makes the line leave the box at its centre.
	 *
	 * @return void
	 */
	public function testNodesWithoutIdAreSkippedAndACentredBendpointStartsAtTheCentre(): void {
		$svg = (new ViewImageService())->renderSvg(
			[
				'name' => 'v',
				'nodes' => [
					['viewNodeId' => 'a', 'x' => 0, 'y' => 0, 'width' => 100, 'height' => 50],
					'not-a-node',
					['viewNodeId' => '', 'x' => 500, 'y' => 500],
				],
				'viewRelationships' => [
					['sourceId' => 'a', 'targetId' => 'a', 'bendpoints' => [['x' => 50, 'y' => 25]]],
				],
			],
			new DateTimeImmutable('2026-12-10')
		);

		$this->assertSame(1, substr_count($svg, ' rx="3"'));
		$this->assertStringContainsString('<path d="M50 25 L50 25 L50 25" fill="none"', $svg);
		$this->assertStringContainsString('width="120" height="110"', $svg);
	}//end testNodesWithoutIdAreSkippedAndACentredBendpointStartsAtTheCentre()

	/**
	 * A node without a size gets the default box, and a zero size is lifted to 1.
	 *
	 * @return void
	 */
	public function testNodeSizeDefaultsAndHasAMinimumOfOne(): void {
		$svg = (new ViewImageService())->renderSvg(
			[
				'name' => 'v',
				'nodes' => [
					['viewNodeId' => 'a'],
					['viewNodeId' => 'b', 'x' => 0, 'y' => 0, 'width' => 0, 'height' => 0],
				],
			],
			new DateTimeImmutable('2026-12-10')
		);

		$this->assertStringContainsString('width="100" height="50"', $svg);
		$this->assertStringContainsString('width="1" height="1"', $svg);
	}//end testNodeSizeDefaultsAndHasAMinimumOfOne()

	/**
	 * Connections that are not a list draw no line at all.
	 *
	 * @return void
	 */
	public function testConnectionsThatAreNotAListDrawNothing(): void {
		$svg = (new ViewImageService())->renderSvg(
			[
				'name' => 'v',
				'nodes' => [['viewNodeId' => 'a', 'x' => 0, 'y' => 0, 'width' => 100, 'height' => 50]],
				'viewRelationships' => 'nope',
			],
			new DateTimeImmutable('2026-12-10')
		);

		$this->assertStringNotContainsString('stroke-width="1.2"', $svg);
		$this->assertStringContainsString('drawn by stackiq', $svg);
	}//end testConnectionsThatAreNotAListDrawNothing()
}//end class
