<?php

/**
 * SearchRows tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\Stackiq\Service\SearchRows;
use PHPUnit\Framework\TestCase;

/**
 * The rows of a search answer as plain arrays.
 */
class SearchRowsTest extends TestCase {
	/**
	 * An entity becomes its object plus its uuid, an array row is kept, anything else is dropped.
	 *
	 * @return void
	 */
	public function testEntitiesArraysAndOtherRowsInAResultsAnswer(): void {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn(['name' => 'Test', 'id' => 'kept']);
		$entity->method('getUuid')->willReturn('uuid-1');

		$rows = SearchRows::fromFound(found: ['results' => [$entity, ['name' => 'Array'], 'text', null], 'total' => 4]);

		$this->assertSame([['name' => 'Test', 'id' => 'kept'], ['name' => 'Array']], $rows);
	}//end testEntitiesArraysAndOtherRowsInAResultsAnswer()

	/**
	 * An entity without an id gets its uuid; a list answer without a results key is read as the rows.
	 *
	 * @return void
	 */
	public function testAListAnswerAndAnEntityWithoutId(): void {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn(['name' => 'Test']);
		$entity->method('getUuid')->willReturn('uuid-2');

		$this->assertSame([['name' => 'Test', 'id' => 'uuid-2'], ['a' => 1]], SearchRows::fromFound(found: [$entity, ['a' => 1]]));
	}//end testAListAnswerAndAnEntityWithoutId()

	/**
	 * A non-array answer has no rows.
	 *
	 * @return void
	 */
	public function testANonArrayAnswerHasNoRows(): void {
		$this->assertSame([], SearchRows::fromFound(found: null));
		$this->assertSame([], SearchRows::fromFound(found: 'error'));
	}//end testANonArrayAnswerHasNoRows()
}//end class
