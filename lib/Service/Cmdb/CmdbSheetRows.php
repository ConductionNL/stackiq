<?php

/**
 * Cmdb sheet rows
 *
 * The non-empty data rows of one worksheet, read under the profile's row limit.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Cmdb;

use OCA\Stackiq\Exception\CmdbImportException;

/**
 * Reads the data rows of one worksheet, from row 2, up to the row limit.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class CmdbSheetRows {
	/**
	 * Read the non-empty data rows of one sheet.
	 *
	 * @param SheetReadPlan $plan The worksheet, its columns, the sheet name, the row limit and, for a source sheet, the key column.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, unseen: array<int, int>}
	 *         The non-empty rows, and the number of each row that read as empty only because a formula in it has no
	 *         cached value.
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function read(SheetReadPlan $plan): array {
		$found   = ['rows' => [], 'unseen' => []];
		$lastRow = (int)$plan->worksheet->getHighestDataRow();
		for ($rowNumber = 2; $rowNumber <= $lastRow; $rowNumber++) {
			$entry = $this->readSheetRow(plan: $plan, rowNumber: $rowNumber);
			if ($entry['empty'] === true) {
				$found['unseen'] = [...$found['unseen'], ...$entry['unseen']];
				continue;
			}

			self::assertRowRoom(count: count($found['rows']), plan: $plan);
			$found['rows'][] = $entry['row'];
		}

		return $found;
	}//end read()

	/**
	 * Read one row of a sheet: its entry, or, when it reads as empty, whether only an uncached key made it so.
	 *
	 * @param SheetReadPlan $plan      How the sheet is read.
	 * @param int           $rowNumber The row number.
	 *
	 * @return array{empty: bool, unseen: array<int, int>, row: array<string, mixed>}
	 */
	private function readSheetRow(SheetReadPlan $plan, int $rowNumber): array {
		$cellReader = new CmdbCellReader();
		['cells' => $cells, 'uncached' => $uncached, 'empty' => $empty] = $cellReader->readRow(
			address: new SheetRowAddress(worksheet: $plan->worksheet, columns: $plan->columns, rowNumber: $rowNumber)
		);
		if ($empty === true) {
			$uncachedKey = $cellReader->uncachedAt(uncached: $uncached, keyColumn: $plan->keyColumn);

			return ['empty' => true, 'unseen' => self::unseenRow(rowNumber: $rowNumber, uncached: $uncachedKey), 'row' => []];
		}

		$row = ['sheet' => $plan->sheetName, 'row' => $rowNumber, 'cells' => $cells, 'uncached' => $uncached];

		return ['empty' => false, 'unseen' => [], 'row' => $row];
	}//end readSheetRow()

	/**
	 * The row number as a list when the row read as empty only because its key is uncached, else nothing.
	 *
	 * @param int  $rowNumber The row number.
	 * @param bool $uncached  Whether the key column is a formula without a cached value.
	 *
	 * @return array<int, int>
	 */
	private static function unseenRow(int $rowNumber, bool $uncached): array {
		if ($uncached === true) {
			return [$rowNumber];
		}

		return [];
	}//end unseenRow()

	/**
	 * Refuse another row when the sheet already holds the most rows the profile allows.
	 *
	 * @param int           $count The rows collected so far.
	 * @param SheetReadPlan $plan  The sheet name and the most rows it may hold.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 */
	private static function assertRowRoom(int $count, SheetReadPlan $plan): void {
		if ($count < $plan->limit) {
			return;
		}

		throw new CmdbImportException(
			errorCode: CmdbImportException::TOO_MANY_ROWS,
			message: 'A source sheet has more rows than the profile allows',
			details: ['sheet' => $plan->sheetName, 'limit' => $plan->limit]
		);
	}//end assertRowRoom()
}//end class
