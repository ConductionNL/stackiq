<?php

/**
 * Tests for the box geometry of the drawn view.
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
 *
 * @spec openspec/specs/architecture-view-office-export/spec.md#requirement-req-avo-001-stackiq-shall-draw-a-view-as-a-standalone-svg-from-its-stored-geometry
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ViewGeometry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The centre of a box and where a line from it leaves the box. Boxes carry floats, as ViewImageService hands them over.
 *
 *
 * @spec openspec/specs/architecture-view-office-export/spec.md#requirement-req-avo-001-stackiq-shall-draw-a-view-as-a-standalone-svg-from-its-stored-geometry
 */
#[CoversClass(\OCA\Stackiq\Service\ViewGeometry::class)]
final class ViewGeometryTest extends TestCase {

	/**
	 * A 100 x 50 box at (10, 20).
	 *
	 * @return array<string, float>
	 */
	private function box(): array {
		return ['x' => 10.0, 'y' => 20.0, 'width' => 100.0, 'height' => 50.0];
	}//end box()

	/**
	 * The centre is the middle of the box.
	 *
	 * @return void
	 */
	public function testTheCentreIsTheMiddleOfTheBox(): void {
		$this->assertSame([60.0, 45.0], (new ViewGeometry())->centre(box: $this->box()));
	}//end testTheCentreIsTheMiddleOfTheBox()

	/**
	 * A line toward the centre itself leaves from the centre.
	 *
	 * @return void
	 */
	public function testALineTowardTheCentreLeavesFromTheCentre(): void {
		$this->assertSame([60.0, 45.0], (new ViewGeometry())->edgePoint(box: $this->box(), toward: [60.0, 45.0]));
	}//end testALineTowardTheCentreLeavesFromTheCentre()

	/**
	 * A horizontal line leaves through the side, a vertical one through the top or bottom.
	 *
	 * @return void
	 */
	public function testAStraightLineLeavesThroughTheNearestSide(): void {
		$geometry = new ViewGeometry();

		$this->assertSame([110.0, 45.0], $geometry->edgePoint(box: $this->box(), toward: [300.0, 45.0]));
		$this->assertSame([10.0, 45.0], $geometry->edgePoint(box: $this->box(), toward: [-100.0, 45.0]));
		$this->assertSame([60.0, 70.0], $geometry->edgePoint(box: $this->box(), toward: [60.0, 200.0]));
		$this->assertSame([60.0, 20.0], $geometry->edgePoint(box: $this->box(), toward: [60.0, -100.0]));
	}//end testAStraightLineLeavesThroughTheNearestSide()

	/**
	 * A diagonal line leaves through the side it reaches first.
	 *
	 * @return void
	 */
	public function testADiagonalLeavesThroughTheSideItReachesFirst(): void {
		$geometry = new ViewGeometry();

		// Wide box: a steep line hits the bottom edge (25 high) before the side.
		$this->assertSame([85.0, 70.0], $geometry->edgePoint(box: $this->box(), toward: [110.0, 95.0]));
		// A flat line hits the right edge (50 wide) first.
		$this->assertSame([110.0, 50.0], $geometry->edgePoint(box: $this->box(), toward: [160.0, 55.0]));
		// Both sides at once: the corner.
		$this->assertSame([110.0, 70.0], $geometry->edgePoint(box: $this->box(), toward: [160.0, 95.0]));
	}//end testADiagonalLeavesThroughTheSideItReachesFirst()

	/**
	 * A point inside the box is where the line ends: the line never overshoots it.
	 *
	 * @return void
	 */
	public function testAPointInsideTheBoxIsWhereTheLineEnds(): void {
		$this->assertSame([70.0, 50.0], (new ViewGeometry())->edgePoint(box: $this->box(), toward: [70.0, 50.0]));
	}//end testAPointInsideTheBoxIsWhereTheLineEnds()
}//end class
