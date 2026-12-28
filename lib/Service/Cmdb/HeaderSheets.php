<?php

/**
 * Header sheets
 *
 * The workbook loaded with the header row only, and the source sheets to resolve.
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
 * The header-only workbook and the names of the source sheets it holds.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class HeaderSheets {
	/**
	 * Bring the header-only workbook and its source sheet names together.
	 *
	 * @param object             $spreadsheet The workbook, loaded with the header row only.
	 * @param array<int, string> $sheetNames  The present source sheets, in profile order.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function __construct(
		public readonly object $spreadsheet,
		public readonly array $sheetNames,
	) {
	}//end __construct()
}//end class
