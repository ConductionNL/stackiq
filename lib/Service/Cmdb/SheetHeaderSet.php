<?php

/**
 * Sheet header set
 *
 * The workbook loaded with its header row only, and the source sheets whose columns are resolved from it.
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
 * A workbook loaded with the header row only, the source sheets to resolve from it and the profile that judges them.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class SheetHeaderSet {
	/**
	 * Bring the header-only workbook and the sheet names together.
	 *
	 * @param object             $spreadsheet The workbook, loaded with the header row only.
	 * @param array<int, string> $sheetNames  The present source sheets, in profile order.
	 * @param CmdbImportProfile  $profile     The import profile the columns are judged by.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function __construct(
		public readonly object $spreadsheet,
		public readonly array $sheetNames,
		public readonly CmdbImportProfile $profile,
	) {
	}//end __construct()

	/**
	 * One sheet's resolved columns, with the columns the profile requires and the ones it says the sheet lacks.
	 *
	 * @param string                $name    The sheet name.
	 * @param array<string, string> $columns Column letter => referenced column name.
	 *
	 * @return SheetColumns
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function sheetColumns(string $name, array $columns): SheetColumns {
		return new SheetColumns(
			name: $name,
			columns: $columns,
			required: $this->profile->requiredColumns(),
			absent: $this->profile->absentColumns(sheetName: $name)
		);
	}//end sheetColumns()
}//end class
