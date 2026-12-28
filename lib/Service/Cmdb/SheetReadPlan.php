<?php

/**
 * Sheet read plan
 *
 * What one sheet read is told besides the worksheet and its columns: the sheet's name, the row limit
 * and, for a source sheet, the key column.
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
 * The worksheet, its columns, the sheet name, the row limit and the key column of one sheet read.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
final class SheetReadPlan {
	/**
	 * Name how one sheet is read.
	 *
	 * @param string               $sheetName The sheet name.
	 * @param int                  $limit     The maximum number of non-empty rows.
	 * @param object               $worksheet The worksheet to read.
	 * @param array<string,string> $columns   Column letter => column name to read.
	 * @param string|null          $keyColumn When set, only a row whose uncached columns include this one is collected.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function __construct(
		public readonly string $sheetName,
		public readonly int $limit,
		public readonly object $worksheet,
		public readonly array $columns,
		public readonly ?string $keyColumn=null,
	) {
	}//end __construct()
}//end class
