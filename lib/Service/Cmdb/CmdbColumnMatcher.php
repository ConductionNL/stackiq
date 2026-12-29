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
	 * @param SheetColumnCheck $check The sheet's name, pack columns, resolved columns and the columns to skip.
	 *
	 * @return array<int, array{sheet: string, column: string, message: string}>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function missingOptionalColumns(SheetColumnCheck $check): array {
		$warnings = [];
		foreach ($check->mapped as $column) {
			if (in_array($column, $check->columns, true) === false && in_array($column, $check->skip, true) === false) {
				$warnings[] = ['sheet' => $check->sheetName, 'column' => $column, 'message' => sprintf('Optional column "%s" not found', $column)];
			}
		}

		return $warnings;
	}//end missingOptionalColumns()

	/**
	 * The first required column a sheet's resolved columns lack, or null when it has them all.
	 *
	 * @param array<int, string> $required The required column names.
	 * @param array<string, string> $columns The sheet's resolved columns.
	 *
	 * @return string|null The missing column, or null.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function firstMissing(array $required, array $columns): ?string {
		foreach ($required as $column) {
			if (in_array($column, $columns, true) === false) {
				return $column;
			}
		}

		return null;
	}//end firstMissing()
}
