<?php

/**
 * The uuid a relation holds, by every shape OpenRegister stores it in.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/derived-connections/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\RelationRefs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RelationRefs.
 */
#[CoversClass(RelationRefs::class)]
class RelationRefsTest extends TestCase {

	/**
	 * A uuid string is trimmed and returned.
	 *
	 * @return void
	 */
	public function testAStringIsTrimmed(): void {
		$this->assertSame(expected: 'u-1', actual: RelationRefs::ref(value: '  u-1 '));
	}//end testAStringIsTrimmed()

	/**
	 * An object gives its id first, then uuid, then @self.id.
	 *
	 * @return void
	 */
	public function testAnObjectGivesIdThenUuidThenSelfId(): void {
		$this->assertSame(expected: 'by-id', actual: RelationRefs::ref(value: ['id' => 'by-id', 'uuid' => 'by-uuid']));
		$this->assertSame(expected: 'by-uuid', actual: RelationRefs::ref(value: ['uuid' => 'by-uuid', '@self' => ['id' => 'x']]));
		$this->assertSame(expected: 'by-self', actual: RelationRefs::ref(value: ['@self' => ['id' => ' by-self ']]));
	}//end testAnObjectGivesIdThenUuidThenSelfId()

	/**
	 * Empty strings, blanks, numbers, null and objects without an id hold no uuid.
	 *
	 * @return void
	 */
	public function testEmptyAndNonStringValuesHoldNoUuid(): void {
		$this->assertNull(actual: RelationRefs::ref(value: ''));
		$this->assertNull(actual: RelationRefs::ref(value: '   '));
		$this->assertNull(actual: RelationRefs::ref(value: 42));
		$this->assertNull(actual: RelationRefs::ref(value: null));
		$this->assertNull(actual: RelationRefs::ref(value: ['name' => 'no id']));
		$this->assertNull(actual: RelationRefs::ref(value: ['id' => 7]));
	}//end testEmptyAndNonStringValuesHoldNoUuid()

	/**
	 * A list keeps the uuids in order, drops what holds none and reindexes.
	 *
	 * @return void
	 */
	public function testAListKeepsItsUuidsInOrder(): void {
		$this->assertSame(
			expected: ['a', 'b', 'c'],
			actual: RelationRefs::refs(values: ['skip' => '', 'x' => 'a', 'y' => ['uuid' => 'b'], 'z' => null, 'w' => ['@self' => ['id' => 'c']]])
		);
	}//end testAListKeepsItsUuidsInOrder()

	/**
	 * A relation list that is not a list holds no uuids.
	 *
	 * @return void
	 */
	public function testANonListHoldsNoUuids(): void {
		$this->assertSame(expected: [], actual: RelationRefs::refs(values: 'u-1'));
		$this->assertSame(expected: [], actual: RelationRefs::refs(values: null));
	}//end testANonListHoldsNoUuids()
}//end class
