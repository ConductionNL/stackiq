<?php

/**
 * Sheet rows test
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
use OCA\Stackiq\Service\Cmdb\SheetRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The collector keeps non-empty rows in order, notes rows that are empty only for want of a cached key, and
 * refuses a row past the limit.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
#[CoversClass(SheetRows::class)]
#[UsesClass(SheetReadPlan::class)]
#[UsesClass(\OCA\Stackiq\Service\Cmdb\CmdbCellReader::class)]
final class SheetRowsTest extends TestCase {
	/**
	 * A row as the cell reader returns it.
	 *
	 * @param array<string, mixed> $cells    The cells.
	 * @param array<int, string>   $uncached The columns whose formula has no cached value.
	 * @param bool                 $empty    Whether the row read as empty.
	 *
	 * @return array{cells: array<string, mixed>, uncached: array<int, string>, empty: bool}
	 */
	private function row(array $cells, array $uncached=[], bool $empty=false): array {
		return ['cells' => $cells, 'uncached' => $uncached, 'empty' => $empty];
	}//end row()

	/**
	 * A non-empty row is kept with its sheet, number, cells and uncached columns, in the order it came.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testKeepsNonEmptyRowsInOrder(): void {
		$rows = new SheetRows(plan: new SheetReadPlan(sheetName: 'Applicaties', limit: 10, keyColumn: 'App ID'));
		$rows->add(rowNumber: 2, row: $this->row(cells: ['App ID' => 'A-1']));
		$rows->add(rowNumber: 4, row: $this->row(cells: ['App ID' => 'A-2'], uncached: ['Naam']));

		$this->assertSame(
			[
				['sheet' => 'Applicaties', 'row' => 2, 'cells' => ['App ID' => 'A-1'], 'uncached' => []],
				['sheet' => 'Applicaties', 'row' => 4, 'cells' => ['App ID' => 'A-2'], 'uncached' => ['Naam']],
			],
			$rows->rows()
		);
		$this->assertSame([], $rows->unseen());
	}//end testKeepsNonEmptyRowsInOrder()

	/**
	 * An empty row counts as unseen only when its uncached columns include the sheet's key column.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testNotesAnEmptyRowOnlyWhenItsKeyHasNoCachedValue(): void {
		$rows = new SheetRows(plan: new SheetReadPlan(sheetName: 'Applicaties', limit: 10, keyColumn: 'App ID'));
		$rows->add(rowNumber: 2, row: $this->row(cells: [], uncached: ['App ID'], empty: true));
		$rows->add(rowNumber: 3, row: $this->row(cells: [], uncached: ['Naam'], empty: true));
		$rows->add(rowNumber: 4, row: $this->row(cells: [], empty: true));

		$this->assertSame([2], $rows->unseen());
		$this->assertSame([], $rows->rows());
	}//end testNotesAnEmptyRowOnlyWhenItsKeyHasNoCachedValue()

	/**
	 * Without a key column any uncached formula in an empty row marks it unseen, as the archive sheet needs.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testWithoutAKeyColumnAnyUncachedFormulaMarksTheRowUnseen(): void {
		$rows = new SheetRows(plan: new SheetReadPlan(sheetName: 'Archief', limit: 10));
		$rows->add(rowNumber: 5, row: $this->row(cells: [], uncached: ['App ID'], empty: true));
		$rows->add(rowNumber: 6, row: $this->row(cells: [], empty: true));

		$this->assertSame([5], $rows->unseen());
	}//end testWithoutAKeyColumnAnyUncachedFormulaMarksTheRowUnseen()

	/**
	 * Empty rows do not count against the limit; the row past it is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testRefusesTheRowPastTheLimitButNotEmptyRows(): void {
		$rows = new SheetRows(plan: new SheetReadPlan(sheetName: 'Archief', limit: 2));
		$rows->add(rowNumber: 2, row: $this->row(cells: ['App ID' => 'A-1']));
		$rows->add(rowNumber: 3, row: $this->row(cells: [], empty: true));
		$rows->add(rowNumber: 4, row: $this->row(cells: ['App ID' => 'A-2']));

		$this->expectException(CmdbImportException::class);
		$rows->add(rowNumber: 5, row: $this->row(cells: ['App ID' => 'A-3']));
	}//end testRefusesTheRowPastTheLimitButNotEmptyRows()

	/**
	 * One column's values are listed per row, skipping a row without that column.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testListsOneColumnOfEveryRowThatHasIt(): void {
		$rows = new SheetRows(plan: new SheetReadPlan(sheetName: 'Archief', limit: 10));
		$rows->add(rowNumber: 2, row: $this->row(cells: ['App ID' => 'A-1', 'Naam' => 'x']));
		$rows->add(rowNumber: 3, row: $this->row(cells: ['Naam' => 'y']));
		$rows->add(rowNumber: 4, row: $this->row(cells: ['App ID' => 'A-3']));

		$this->assertSame(['A-1', 'A-3'], $rows->column(name: 'App ID'));
	}//end testListsOneColumnOfEveryRowThatHasIt()
}//end class
