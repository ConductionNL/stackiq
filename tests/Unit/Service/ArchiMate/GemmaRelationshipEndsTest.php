<?php

/**
 * Tests for GemmaRelationshipEnds.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service\ArchiMate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\ArchiMate;

use OCA\Stackiq\Service\ArchiMate\GemmaRelationshipEnds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use TypeError;

/**
 * A relationship and its two ends start empty, carry what the linker collects, and stay typed.
 *
 * @spec openspec/specs/archimate-import/spec.md
 */
#[CoversClass(GemmaRelationshipEnds::class)]
class GemmaRelationshipEndsTest extends TestCase {
	/**
	 * A new pair has no relationship and two empty ends.
	 *
	 * @return void
	 */
	public function testANewPairHasNoRelationshipAndTwoEmptyEnds(): void {
		$pair = new GemmaRelationshipEnds();

		$this->assertSame(expected: [], actual: $pair->relationship);
		$this->assertSame(expected: ['', ''], actual: $pair->ends);
	}//end testANewPairHasNoRelationshipAndTwoEmptyEnds()

	/**
	 * The pair carries the relationship and its source and target identifiers, in that order.
	 *
	 * @return void
	 */
	public function testThePairCarriesTheRelationshipAndItsEnds(): void {
		$pair               = new GemmaRelationshipEnds();
		$pair->relationship = ['identifier' => 'rel-1', 'type' => 'Serving'];
		$pair->ends         = ['app-1', 'comp-2'];

		$this->assertSame(expected: 'Serving', actual: $pair->relationship['type']);
		[$source, $target] = $pair->ends;
		$this->assertSame(expected: 'app-1', actual: $source);
		$this->assertSame(expected: 'comp-2', actual: $target);
	}//end testThePairCarriesTheRelationshipAndItsEnds()

	/**
	 * The ends are a list, not a single identifier.
	 *
	 * @return void
	 */
	public function testTheEndsRefuseASingleIdentifier(): void {
		$pair = new GemmaRelationshipEnds();

		$this->expectException(exception: TypeError::class);
		$pair->ends = 'app-1';
	}//end testTheEndsRefuseASingleIdentifier()
}//end class
