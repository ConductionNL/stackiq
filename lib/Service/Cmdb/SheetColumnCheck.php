<?php

/**
 * Sheet column check
 *
 * A sheet's resolved columns and the columns an absent-column warning is not raised for.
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
 * A sheet's resolved columns and the columns an absent-column warning is not raised for.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class SheetColumnCheck {
	/**
	 * Bring a sheet name, its resolved columns and the columns to skip together.
	 *
	 * @param string                $sheetName The sheet name.
	 * @param array<string, string> $columns   Column letter => referenced column name.
	 * @param array<int, string>    $skip      Required columns and the columns the sheet is known to lack.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function __construct(
		public readonly string $sheetName,
		public readonly array $columns,
		public readonly array $skip,
	) {
	}//end __construct()
}//end class
