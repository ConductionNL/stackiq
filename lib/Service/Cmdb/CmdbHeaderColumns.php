<?php

/**
 * Cmdb header columns
 *
 * Maps a worksheet's header row to the referenced column names.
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
 * Resolves the referenced columns of a worksheet from its header row.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class CmdbHeaderColumns {
	/**
	 * Map the header row to the referenced column names.
	 *
	 * @param object             $worksheet  The worksheet.
	 * @param array<int, string> $referenced The allowlisted column names.
	 *
	 * @return array<string, string> Column letter => referenced column name.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function resolve(object $worksheet, array $referenced): array {
		$wanted     = $this->wantedHeaders(referenced: $referenced);
		$columns    = [];
		$cellReader = new CmdbCellReader();
		$lastColumn = $cellReader->columnIndex(letters: (string)$worksheet->getHighestDataColumn(1));
		for ($index = 1; $index <= $lastColumn; $index++) {
			$letters = $cellReader->columnLetters(index: $index);
			$name    = $this->wantedName(wanted: $wanted, header: $cellReader->headerAt(worksheet: $worksheet, letters: $letters));
			// The first column with a matching header wins.
			if ($name !== null && in_array($name, $columns, true) === false) {
				$columns[$letters] = $name;
			}
		}

		return $columns;
	}//end resolve()

	/**
	 * Refuse a source sheet that lacks a required column.
	 *
	 * @param array{name: string, columns: array<string, string>} $sheet    The sheet name and its resolved columns.
	 * @param array<int, string>                                  $required The required column names.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException MISSING_COLUMN.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function assertRequired(array $sheet, array $required): void {
		foreach ($required as $column) {
			if (in_array($column, $sheet['columns'], true) === false) {
				throw new CmdbImportException(
					errorCode: CmdbImportException::MISSING_COLUMN,
					message: 'A source sheet lacks a required column',
					details: ['sheet' => $sheet['name'], 'column' => $column]
				);
			}
		}
	}//end assertRequired()

	/**
	 * Normalise a header or column name for matching.
	 *
	 * @param string $header The raw header.
	 *
	 * @return string The normalised name.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function normalise(string $header): string {
		$header = (string)preg_replace('/\s+/u', ' ', trim($header));
		$header = (string)preg_replace('/\s*(?::|⚡)+$/u', '', $header);

		return mb_strtolower(trim($header));
	}//end normalise()

	/**
	 * One import warning per pack column a sheet lacks, except the ones to skip.
	 *
	 * @param array{name: string, columns: array<string, string>, skip: array<int, string>} $sheet  The sheet name, its resolved
	 *                                                                                              columns and the columns to skip.
	 * @param array<int, string>                                                           $mapped The sheet-mapped pack sources.
	 *
	 * @return array<int, array{sheet: string, column: string, message: string}>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function missingOptional(array $sheet, array $mapped): array {
		$warnings = [];
		foreach ($mapped as $column) {
			if (in_array($column, $sheet['columns'], true) === false && in_array($column, $sheet['skip'], true) === false) {
				$warnings[] = ['sheet' => $sheet['name'], 'column' => $column, 'message' => sprintf('Optional column "%s" not found', $column)];
			}
		}

		return $warnings;
	}//end missingOptional()

	/**
	 * The referenced column names by their normalised header.
	 *
	 * @param array<int, string> $referenced The allowlisted column names.
	 *
	 * @return array<string, string>
	 */
	private function wantedHeaders(array $referenced): array {
		$wanted = [];
		foreach ($referenced as $column) {
			$wanted[$this->normalise(header: $column)] = $column;
		}

		return $wanted;
	}//end wantedHeaders()

	/**
	 * The referenced column a header names, or null when it names none.
	 *
	 * @param array<string, string> $wanted See wantedHeaders().
	 * @param string|null           $header The header text, null for an empty cell.
	 *
	 * @return string|null
	 */
	private function wantedName(array $wanted, ?string $header): ?string {
		if ($header === null) {
			return null;
		}

		return ($wanted[$this->normalise(header: $header)] ?? null);
	}//end wantedName()
}//end class
