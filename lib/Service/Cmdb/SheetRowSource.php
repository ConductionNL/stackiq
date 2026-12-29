<?php

/**
 * Sheet row source
 *
 * The worksheet one sheet read draws its rows from, with its resolved columns and how it is read.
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

/**
 * A worksheet, its resolved columns and the plan for reading it.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
final class SheetRowSource {
	/**
	 * Bring one sheet's worksheet, columns and read plan together.
	 *
	 * @param object                $worksheet The worksheet.
	 * @param array<string, string> $columns   Column letter => column name.
	 * @param SheetReadPlan         $plan      The sheet name, the row limit and, for a source sheet, the key column.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function __construct(
		public readonly object $worksheet,
		public readonly array $columns,
		public readonly SheetReadPlan $plan,
	) {
	}//end __construct()

	/**
	 * Read one data row: the row as it is kept, whether it is empty, and whether it only reads as empty
	 * because a formula in it has no cached value.
	 *
	 * @param int $rowNumber The worksheet row.
	 *
	 * @return array{empty: bool, unseen: bool, row: array<string, mixed>}
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function entry(int $rowNumber): array {
		$reader = new CmdbCellReader();
		$read = $reader->readRow(address: new SheetRowAddress(worksheet: $this->worksheet, columns: $this->columns, rowNumber: $rowNumber));
		$unseen = $read['empty'] === true && $reader->uncachedAt(uncached: $read['uncached'], keyColumn: $this->plan->keyColumn) === true;

		return [
			'empty'  => $read['empty'],
			'unseen' => $unseen,
			'row'    => ['sheet' => $this->plan->sheetName, 'row' => $rowNumber, 'cells' => $read['cells'], 'uncached' => $read['uncached']],
		];
	}//end entry()
}//end class
