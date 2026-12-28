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
	 * The data rows of the sheet, one at a time, each read as the cell reader sees it.
	 *
	 * @return \Generator<int, array{empty: bool, cells: array<string, mixed>, uncached: array<int, string>}> Row number => the row as read.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function reads(): \Generator {
		$cellReader = new CmdbCellReader();
		$lastRow = (int)$this->worksheet->getHighestDataRow();
		for ($rowNumber = 2; $rowNumber <= $lastRow; $rowNumber++) {
			yield $rowNumber => $cellReader->readRow(
				address: new SheetRowAddress(worksheet: $this->worksheet, columns: $this->columns, rowNumber: $rowNumber)
			);
		}
	}//end reads()
}//end class
