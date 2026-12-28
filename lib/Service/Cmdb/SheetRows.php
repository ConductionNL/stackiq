<?php

/**
 * Sheet rows
 *
 * The non-empty rows one sheet read collected, and the numbers of the rows that read as empty only because
 * a formula in them has no cached value.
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
 * Collects the rows of one sheet, within the row limit its plan names.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
final class SheetRows {
	/**
	 * The collected rows.
	 *
	 * @var array<int, array{sheet: string, row: int, cells: array<string, mixed>, uncached: array<int, string>}>
	 */
	private array $rows = [];

	/**
	 * The numbers of the rows dropped as empty only because their key is a formula without a cached value.
	 *
	 * @var array<int, int>
	 */
	private array $unseen = [];

	/**
	 * Start collecting the rows of one sheet.
	 *
	 * @param SheetReadPlan $plan The sheet name, the row limit and the key column.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function __construct(
		private readonly SheetReadPlan $plan,
	) {
	}//end __construct()

	/**
	 * Take one read row: keep it, or note it as unseen when it is empty only for want of a cached key.
	 *
	 * @param int $rowNumber The row number in the sheet.
	 * @param array{cells: array<string, mixed>, uncached: array<int, string>, empty: bool} $row What the cell reader returned.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function add(int $rowNumber, array $row): void {
		if ($row['empty'] === true) {
			if ((new CmdbCellReader())->uncachedAt(uncached: $row['uncached'], keyColumn: $this->plan->keyColumn) === true) {
				$this->unseen[] = $rowNumber;
			}

			return;
		}

		$this->plan->assertRoomFor(count: count($this->rows));
		$this->rows[] = ['sheet' => $this->plan->sheetName, 'row' => $rowNumber, 'cells' => $row['cells'], 'uncached' => $row['uncached']];
	}//end add()

	/**
	 * Read every data row of a worksheet, from the second row on, into this collector.
	 *
	 * @param object $worksheet The worksheet.
	 *
	 * @return self This collector, with the rows read.
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function readFrom(object $worksheet): self {
		$cellReader = new CmdbCellReader();
		$lastRow = (int)$worksheet->getHighestDataRow();
		for ($rowNumber = 2; $rowNumber <= $lastRow; $rowNumber++) {
			$address = new SheetRowAddress(worksheet: $worksheet, columns: $this->plan->columns, rowNumber: $rowNumber);
			$this->add(rowNumber: $rowNumber, row: $cellReader->readRow(address: $address));
		}

		return $this;
	}//end readFrom()

	/**
	 * The collected rows, in sheet order.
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
	 * One column's value of every collected row.
	 *
	 * @param string $name The column name.
	 *
	 * @return array<int, mixed> The values of the rows that have the column.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function column(string $name): array {
		return array_column(array_column($this->rows, 'cells'), $name);
	}//end column()
}//end class
