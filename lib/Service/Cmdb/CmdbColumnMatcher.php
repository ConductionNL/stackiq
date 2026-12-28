<?php

/**
 * Matches a worksheet's header cells to the allowlisted column names.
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
 * Header and column matching for the CMDB workbook reader.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
class CmdbColumnMatcher {
	/**
	 * Normalise a header cell: collapse whitespace, drop a trailing colon or lightning mark, lower-case.
	 *
	 * @param string $header The header cell's text.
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
	 * The referenced column names keyed by their normalised header.
	 *
	 * @param array<int, string> $referenced The allowlisted column names.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function wantedHeaders(array $referenced): array {
		$wanted = [];
		foreach ($referenced as $column) {
			$wanted[$this->normalise(header: $column)] = $column;
		}

		return $wanted;
	}//end wantedHeaders()

	/**
	 * The referenced column name a header stands for, or null for an empty or unwanted header.
	 *
	 * @param array<string, string> $wanted The referenced names keyed by normalised header.
	 * @param string|null $header The header cell's text.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function wantedName(array $wanted, ?string $header): ?string {
		if ($header === null) {
			return null;
		}

		return ($wanted[$this->normalise(header: $header)] ?? null);
	}//end wantedName()

	/**
	 * One import warning per pack column a sheet lacks, except the ones to skip.
	 *
	 * @param string $sheetName The sheet name.
	 * @param array{mapped: array<int, string>, columns: array<string, string>, skip: array<int, string>} $lookup The
	 *        sheet-mapped pack sources, the sheet's resolved columns, and the required columns plus
	 *        the columns the sheet is known to lack.
	 *
	 * @return array<int, array{sheet: string, column: string, message: string}>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function missingOptionalColumns(string $sheetName, array $lookup): array {
		$warnings = [];
		foreach ($lookup['mapped'] as $column) {
			if (in_array($column, $lookup['columns'], true) === false && in_array($column, $lookup['skip'], true) === false) {
				$warnings[] = ['sheet' => $sheetName, 'column' => $column, 'message' => sprintf('Optional column "%s" not found', $column)];
			}
		}

		return $warnings;
	}//end missingOptionalColumns()

	/**
	 * Refuse a sheet that lacks a required column.
	 *
	 * @param string $sheetName The sheet name.
	 * @param array{columns: array<string, string>, required: array<int, string>} $lookup The sheet's resolved columns and the required column names.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException MISSING_COLUMN.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function assertRequired(string $sheetName, array $lookup): void {
		foreach ($lookup['required'] as $column) {
			if (in_array($column, $lookup['columns'], true) === false) {
				throw new CmdbImportException(
					errorCode: CmdbImportException::MISSING_COLUMN,
					message: 'A source sheet lacks a required column',
					details: ['sheet' => $sheetName, 'column' => $column]
				);
			}
		}
	}//end assertRequired()
}
