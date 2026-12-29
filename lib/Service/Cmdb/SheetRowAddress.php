<?php

/**
 * Sheet row address
 *
 * Which row of which worksheet a cell read covers, and the columns kept from it.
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
 * The worksheet, the kept columns and the row number of one row read.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class SheetRowAddress {
	/**
	 * Name the row to read.
	 *
	 * @param object                $worksheet The worksheet.
	 * @param array<string, string> $columns   Column letter => column name.
	 * @param int                   $rowNumber The 1-based row number.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function __construct(
		public readonly object $worksheet,
		public readonly array $columns,
		public readonly int $rowNumber,
	) {
	}//end __construct()
}//end class
