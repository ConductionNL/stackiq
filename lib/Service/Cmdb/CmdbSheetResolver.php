<?php

/**
 * Sheet resolver
 *
 * Maps the header row of every source sheet to the column names an import profile references, refuses a
 * sheet that lacks a required column and lists the optional ones it lacks.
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
 * Resolves the columns of the source sheets of one workbook against one import profile.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class CmdbSheetResolver {
	/**
	 * Bring the import profile the sheets are resolved against.
	 *
	 * @param CmdbImportProfile $profile The import profile.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function __construct(
		private readonly CmdbImportProfile $profile,
	) {
	}//end __construct()

	/**
	 * A header cell's text in the form headers are compared in.
	 *
	 * @param string $header The header cell's text.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public static function normaliseHeader(string $header): string {
		return (new CmdbColumnMatcher())->normalise(header: $header);
	}//end normaliseHeader()

	/**
	 * Resolve the columns of every present source sheet from its header row.
	 *
	 * Every sheet is resolved before a single data row is read, so a missing
	 * required column stops the import first.
	 *
	 * @param object $spreadsheet The workbook, loaded with the header row only.
	 * @param array<int, string> $sheetNames The present source sheets, in profile order.
	 *
	 * @return array{columns: array<string, array<string, string>>, warnings: array<int, array{sheet: string, column: string, message: string}>}
	 *         Per sheet, column letter => referenced column name; and the import warnings.
	 *
	 * @throws CmdbImportException MISSING_COLUMN.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function resolve(object $spreadsheet, array $sheetNames): array {
		$columnsPerSheet = [];
		$warnings = [];
		foreach ($sheetNames as $sheetName) {
			$resolved = $this->resolveSheet(worksheet: $spreadsheet->getSheetByName($sheetName), sheetName: $sheetName);
			array_push($warnings, ...$resolved['warnings']);
			$columnsPerSheet[$sheetName] = $resolved['columns'];
		}

		return ['columns' => $columnsPerSheet, 'warnings' => $warnings];
	}//end resolve()

	/**
	 * Resolve one source sheet's columns, refuse a missing required one and list the optional ones it lacks.
	 *
	 * @param object $worksheet The sheet, loaded with the header row only.
	 * @param string $sheetName The sheet name.
	 *
	 * @return array{columns: array<string, string>, warnings: array<int, array{sheet: string, column: string, message: string}>}
	 *
	 * @throws CmdbImportException MISSING_COLUMN.
	 */
	private function resolveSheet(object $worksheet, string $sheetName): array {
		$columns = $this->columns(worksheet: $worksheet, referenced: $this->profile->referencedColumns());
		$this->assertRequired(columns: $columns, sheetName: $sheetName);

		$skip = array_merge($this->profile->requiredColumns(), $this->profile->absentColumns(sheetName: $sheetName));
		$check = new SheetColumnCheck(sheetName: $sheetName, columns: $columns, skip: $skip);

		return [
			'columns' => $columns,
			'warnings' => (new CmdbColumnMatcher())->missingOptionalColumns(mapped: $this->packSources(), check: $check),
		];
	}//end resolveSheet()

	/**
	 * Refuse a sheet that lacks a column the profile requires.
	 *
	 * @param array<string, string> $columns The sheet's resolved columns.
	 * @param string $sheetName The sheet name.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException MISSING_COLUMN.
	 */
	private function assertRequired(array $columns, string $sheetName): void {
		foreach ($this->profile->requiredColumns() as $column) {
			if (in_array($column, $columns, true) === false) {
				throw new CmdbImportException(
					errorCode: CmdbImportException::MISSING_COLUMN,
					message: 'A source sheet lacks a required column',
					details: ['sheet' => $sheetName, 'column' => $column]
				);
			}
		}
	}//end assertRequired()

	/**
	 * Map the header row to the referenced column names.
	 *
	 * @param object $worksheet The worksheet.
	 * @param array<int, string> $referenced The allowlisted column names.
	 *
	 * @return array<string, string> Column letter => referenced column name.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function columns(object $worksheet, array $referenced): array {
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
	}//end columns()


	/**
	 * The sources of every sheet-mapped pack field.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-1
	 */
	private function packSources(): array {
		$constants = $this->profile->constantColumns();
		$sources = [];
		foreach ($this->profile->targets() as $target) {
			if ($target === 'municipality') {
				continue;
			}

			foreach (($this->profile->pack(target: $target)['fieldMappings'] ?? []) as $mapping) {
				$sources[] = (string)($mapping['source'] ?? '');
			}
		}

		return array_values(
			array_unique(
				array_filter(
					$sources,
					fn (string $source): bool => $source !== '' && in_array($source, $constants, true) === false
				)
			)
		);
	}//end packSources()

}//end class
