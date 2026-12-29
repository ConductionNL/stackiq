<?php

/**
 * Sheet header
 *
 * A source sheet by name, loaded with its header row only.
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
 * A sheet name and its worksheet, whose header row is resolved to columns.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class SheetHeader {
	/**
	 * Bring a sheet's name and its worksheet together.
	 *
	 * @param string $sheetName The sheet name.
	 * @param object $worksheet The worksheet.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function __construct(
		public readonly string $sheetName,
		public readonly object $worksheet,
	) {
	}//end __construct()
}//end class
