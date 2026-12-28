<?php

/**
 * Optional column warnings
 *
 * One import warning per pack column a sheet lacks, except the columns to skip.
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
 * The warnings for the optional pack columns a sheet does not have.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
final class OptionalColumnWarnings {
	/**
	 * Name the pack columns to look for and the ones not to warn about.
	 *
	 * @param array<int, string> $mapped The sheet-mapped pack sources.
	 * @param array<int, string> $skip   Required columns and the columns the sheet is known to lack.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function __construct(
		private readonly array $mapped,
		private readonly array $skip,
	) {
	}//end __construct()

	/**
	 * One warning per mapped column the sheet lacks and that is not to be skipped.
	 *
	 * @param string               $sheetName The sheet name.
	 * @param array<string, string> $columns   The sheet's resolved columns.
	 *
	 * @return array<int, array{sheet: string, column: string, message: string}>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function forSheet(string $sheetName, array $columns): array {
		$warnings = [];
		foreach ($this->mapped as $column) {
			if (in_array($column, $columns, true) === false && in_array($column, $this->skip, true) === false) {
				$warnings[] = ['sheet' => $sheetName, 'column' => $column, 'message' => sprintf('Optional column "%s" not found', $column)];
			}
		}

		return $warnings;
	}//end forSheet()
}//end class
