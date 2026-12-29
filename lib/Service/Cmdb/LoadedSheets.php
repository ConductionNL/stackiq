<?php

/**
 * Loaded sheets
 *
 * A workbook loaded for reading, with the names of the source sheets it holds.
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
 * A loaded workbook and the present source sheets, in profile order.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class LoadedSheets {
	/**
	 * Bring a loaded workbook and its present source sheets together.
	 *
	 * @param object             $spreadsheet The loaded workbook.
	 * @param array<int, string> $names       The present source sheet names, in profile order.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function __construct(
		public readonly object $spreadsheet,
		public readonly array $names,
	) {
	}//end __construct()
}//end class
