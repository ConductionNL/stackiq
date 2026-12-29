<?php

/**
 * Sheet column check
 *
 * One sheet's resolved columns, set against the pack columns the import expects of it.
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
 * The sheet name, the pack columns, the resolved columns and the columns to leave out of the check.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class SheetColumnCheck {
	/**
	 * Name what to check for one sheet.
	 *
	 * @param string                $sheetName The sheet name.
	 * @param array<int, string>    $mapped    The sheet-mapped pack sources.
	 * @param array<string, string> $columns   The sheet's resolved columns.
	 * @param array<int, string>    $skip      Required columns and the columns the sheet is known to lack.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function __construct(
		public readonly string $sheetName,
		public readonly array $mapped,
		public readonly array $columns,
		public readonly array $skip,
	) {
	}//end __construct()
}//end class
