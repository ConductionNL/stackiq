<?php

/**
 * Sheet read plan test
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Service\Cmdb\SheetReadPlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A plan keeps the sheet name, the limit and the key column it was given.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
#[CoversClass(SheetReadPlan::class)]
#[UsesClass(\OCA\Stackiq\Exception\CmdbImportException::class)]
final class SheetReadPlanTest extends TestCase {
	/**
	 * The archive sheet has no key column; a source sheet has one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testKeepsNameLimitAndKeyColumn(): void {
		$archive = new SheetReadPlan(sheetName: 'Archief', limit: 500);
		$this->assertSame('Archief', $archive->sheetName);
		$this->assertSame(500, $archive->limit);
		$this->assertNull($archive->keyColumn);

		$source = new SheetReadPlan(sheetName: 'Applicaties', limit: 10, keyColumn: 'App ID');
		$this->assertSame('App ID', $source->keyColumn);
	}//end testKeepsNameLimitAndKeyColumn()

	/**
	 * A sheet with room for another row passes; one at its limit is refused with the sheet and the limit.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testAssertRoomForRefusesARowBeyondTheLimit(): void {
		$plan = new SheetReadPlan(sheetName: 'Applicaties', limit: 2);
		$plan->assertRoomFor(count: 0);
		$plan->assertRoomFor(count: 1);

		try {
			$plan->assertRoomFor(count: 2);
			$this->fail('expected TOO_MANY_ROWS');
		} catch (CmdbImportException $exception) {
			$this->assertSame(expected: CmdbImportException::TOO_MANY_ROWS, actual: $exception->getErrorCode());
			$this->assertSame(expected: ['sheet' => 'Applicaties', 'limit' => 2], actual: $exception->getDetails());
		}
	}//end testAssertRoomForRefusesARowBeyondTheLimit()

	/**
	 * A row entry names the sheet, the row, its cells and uncached columns; a row beyond the limit is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testRowEntryNamesTheSheetAndRefusesARowBeyondTheLimit(): void {
		$plan = new SheetReadPlan(sheetName: 'Applicaties', limit: 1);
		$read = ['cells' => ['App ID' => 'A-1'], 'uncached' => ['Naam'], 'row' => 2, 'count' => 0, 'empty' => false];

		$this->assertSame(
			expected: ['sheet' => 'Applicaties', 'row' => 2, 'cells' => ['App ID' => 'A-1'], 'uncached' => ['Naam']],
			actual: $plan->rowEntry(read: $read)
		);

		$this->expectException(CmdbImportException::class);
		$plan->rowEntry(read: ['count' => 1] + $read);
	}//end testRowEntryNamesTheSheetAndRefusesARowBeyondTheLimit()
}//end class
