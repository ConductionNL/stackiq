<?php

/**
 * Sheet row collector
 *
 * Collects the non-empty data rows of one sheet as the rows are read, and the rows that read as empty
 * only because a formula in them has no cached value.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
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

namespace OCA\Stackiq\Service\Cmdb;

use OCA\Stackiq\Exception\CmdbImportException;

/**
 * Keeps the rows of one sheet read, up to the plan's limit.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
final class SheetRowCollector {

	/**
	 * The non-empty rows collected so far.
	 *
	 * @var array<int, array{sheet: string, row: int, cells: array<string, mixed>, uncached: array<int, string>}>
	 */
	private array $rows = [];

	/**
	 * The numbers of the rows that read as empty only because of a formula without a cached value.
	 *
	 * @var array<int, int>
	 */
	private array $unseen = [];

	/**
	 * Reads the cells of each row.
	 *
	 * @var CmdbCellReader
	 */
	private readonly CmdbCellReader $cells;

	/**
	 * Collect the rows of the sheet the plan names.
	 *
	 * @param SheetReadPlan       $plan  The sheet name, the row limit and, for a source sheet, the key column.
	 * @param CmdbCellReader|null $cells The cell reader; a new one when none is given.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function __construct(
		private readonly SheetReadPlan $plan,
		?CmdbCellReader $cells=null,
	) {
		$this->cells = ($cells ?? new CmdbCellReader());
	}//end __construct()

	/**
	 * Read one row: keep it when it has content, note it when only an uncached formula emptied it.
	 *
	 * @param SheetRowAddress $address The row to read.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS when the sheet already holds the most rows the plan allows.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function collect(SheetRowAddress $address): void {
		$read = $this->cells->readRow(address: $address);
		if ($read['empty'] === true) {
			$this->noteUnseen(rowNumber: $address->rowNumber, uncached: $read['uncached']);
			return;
		}

		$this->assertRoom();
		$this->rows[] = ['sheet' => $this->plan->sheetName, 'row' => $address->rowNumber, 'cells' => $read['cells'], 'uncached' => $read['uncached']];
	}//end collect()

	/**
	 * The non-empty rows collected so far, in sheet order.
	 *
	 * @return array<int, array{sheet: string, row: int, cells: array<string, mixed>, uncached: array<int, string>}>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function rows(): array {
		return $this->rows;
	}//end rows()

	/**
	 * The numbers of the rows that read as empty only because a formula in them has no cached value.
	 *
	 * @return array<int, int>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function unseen(): array {
		return $this->unseen;
	}//end unseen()

	/**
	 * Note an empty row when its uncached formulas include the plan's key column.
	 *
	 * @param int               $rowNumber The row number.
	 * @param array<int,string> $uncached  The columns of the row whose formula has no cached value.
	 *
	 * @return void
	 */
	private function noteUnseen(int $rowNumber, array $uncached): void {
		if ($this->cells->uncachedAt(uncached: $uncached, keyColumn: $this->plan->keyColumn) === true) {
			$this->unseen[] = $rowNumber;
		}
	}//end noteUnseen()

	/**
	 * Refuse another row when the sheet already holds the most rows the plan allows.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 */
	private function assertRoom(): void {
		if (count($this->rows) < $this->plan->limit) {
			return;
		}

		throw new CmdbImportException(
			errorCode: CmdbImportException::TOO_MANY_ROWS,
			message: 'A source sheet has more rows than the profile allows',
			details: ['sheet' => $this->plan->sheetName, 'limit' => $this->plan->limit]
		);
	}//end assertRoom()
}//end class
