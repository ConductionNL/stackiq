<?php

/**
 * Header-row column resolution for CMDB workbooks.
 *
 * Picks the worksheets by name, maps a header row to the referenced column
 * names and refuses a sheet that lacks a required column. Split out of the
 * CmdbWorkbookReader.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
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
 * Resolves the columns of a CMDB sheet from its header row.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
class CmdbHeaderColumns {

	/**
	 * The worksheets of the named sheets, keyed by sheet name, in the given order.
	 *
	 * @param object $spreadsheet The workbook.
	 * @param array<int, string> $sheetNames The sheet names.
	 *
	 * @return array<string, object> Sheet name => worksheet.
	 */
	public static function worksheetsByName(object $spreadsheet, array $sheetNames): array {
		$worksheets = [];
		foreach ($sheetNames as $sheetName) {
			$worksheets[$sheetName] = $spreadsheet->getSheetByName($sheetName);
		}

		return $worksheets;
	}//end worksheetsByName()

	/**
	 * Refuse a sheet that lacks a required column, naming the first one it lacks.
	 *
	 * @param string $sheetName The sheet name.
	 * @param array<int, string> $missing The required columns the sheet lacks, in profile order.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException MISSING_COLUMN.
	 */
	public static function refuseMissingRequired(string $sheetName, array $missing): void {
		if ($missing === []) {
			return;
		}

		throw new CmdbImportException(
			errorCode: CmdbImportException::MISSING_COLUMN,
			message: 'A source sheet lacks a required column',
			details: ['sheet' => $sheetName, 'column' => reset($missing)]
		);
	}//end refuseMissingRequired()

	/**
	 * Map the header row to the referenced column names.
	 *
	 * @param object $worksheet The worksheet.
	 * @param array<int, string> $referenced The allowlisted column names.
	 *
	 * @return array<string, string> Column letter => referenced column name.
	 */
	public function resolveColumns(object $worksheet, array $referenced): array {
		$wanted = (new CmdbColumnMatcher())->wantedHeaders(referenced: $referenced);
		$reader = new CmdbCellReader();
		$columns = [];
		$lastColumn = $reader->columnIndex(letters: (string)$worksheet->getHighestDataColumn(1));
		for ($index = 1; $index <= $lastColumn; $index++) {
			$letters = $reader->columnLetters(index: $index);
			$name = (new CmdbColumnMatcher())->wantedName(wanted: $wanted, header: $reader->headerAt(worksheet: $worksheet, letters: $letters));
			// The first column with a matching header wins.
			if ($name !== null && in_array($name, $columns, true) === false) {
				$columns[$letters] = $name;
			}
		}

		return $columns;
	}//end resolveColumns()
}//end class
