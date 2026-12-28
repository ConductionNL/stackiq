<?php

/**
 * Sheet rows
 *
 * Reads the non-empty data rows of one worksheet and notes the rows that only read as empty because a
 * formula in them has no cached value.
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
 * Reads the data rows of one worksheet.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
final class CmdbSheetRows {
	/**
	 * Read the non-empty data rows of one sheet.
	 *
	 * @param SheetRowSource $source The worksheet, its resolved columns and how it is read.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, unseen: array<int, int>}
	 *         The rows (sheet, row, cells and uncached columns each), and the number of each row that read as
	 *         empty only because a formula in it has no cached value.
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function read(SheetRowSource $source): array {
		$rows = [];
		$unseen = [];
		$lastRow = (int)$source->worksheet->getHighestDataRow();
		for ($rowNumber = 2; $rowNumber <= $lastRow; $rowNumber++) {
			$address = new SheetRowAddress(worksheet: $source->worksheet, columns: $source->columns, rowNumber: $rowNumber);
			$read = (new CmdbCellReader())->readRow(address: $address);
			if ($read['empty'] === false) {
				self::assertRoom(count: count($rows), plan: $source->plan);
				$rows[] = ['sheet' => $source->plan->sheetName, 'row' => $rowNumber, 'cells' => $read['cells'], 'uncached' => $read['uncached']];
			} elseif ((new CmdbCellReader())->uncachedAt(uncached: $read['uncached'], keyColumn: $source->plan->keyColumn) === true) {
				$unseen[] = $rowNumber;
			}
		}

		return ['rows' => $rows, 'unseen' => $unseen];
	}//end read()

	/**
	 * Refuse another row when the sheet already holds the most rows the profile allows.
	 *
	 * @param int $count The rows collected so far.
	 * @param SheetReadPlan $plan The sheet name and the most rows a sheet may hold.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 */
	private static function assertRoom(int $count, SheetReadPlan $plan): void {
		if ($count < $plan->limit) {
			return;
		}

		throw new CmdbImportException(
			errorCode: CmdbImportException::TOO_MANY_ROWS,
			message: 'A source sheet has more rows than the profile allows',
			details: ['sheet' => $plan->sheetName, 'limit' => $plan->limit]
		);
	}//end assertRoom()
}//end class
