<?php

/**
 * Sheet columns
 *
 * One source sheet's name and the columns resolved from its header row.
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
 * The name of a source sheet and its resolved columns.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class SheetColumns {
	/**
	 * Bring a sheet's name and resolved columns together.
	 *
	 * @param string                $sheetName The sheet name.
	 * @param array<string, string> $columns   Column letter => referenced column name.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function __construct(
		public readonly string $sheetName,
		public readonly array $columns,
	) {
	}//end __construct()
}//end class
