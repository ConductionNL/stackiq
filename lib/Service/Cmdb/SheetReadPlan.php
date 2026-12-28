<?php

/**
 * Sheet read plan
 *
 * What one sheet read is told besides the worksheet: the sheet's name, the row limit, the columns to read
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

use OCA\Stackiq\Exception\CmdbImportException;

/**
 * The sheet name, the row limit, the columns and the key column of one sheet read.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
final class SheetReadPlan {
	/**
	 * Name how one sheet is read.
	 *
	 * @param string      $sheetName The sheet name.
	 * @param int         $limit     The maximum number of non-empty rows.
	 * @param string|null $keyColumn When set, only a row whose uncached columns include this one is collected.
	 * @param array<string, string> $columns Column letter => column name to read.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function __construct(
		public readonly string $sheetName,
		public readonly int $limit,
		public readonly ?string $keyColumn=null,
		public readonly array $columns=[],
	) {
	}//end __construct()

	/**
	 * Refuse another row when the sheet already holds the most rows the profile allows.
	 *
	 * @param int $count The rows collected so far.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function assertRoomFor(int $count): void {
		if ($count < $this->limit) {
			return;
		}

		throw new CmdbImportException(
			errorCode: CmdbImportException::TOO_MANY_ROWS,
			message: 'A source sheet has more rows than the profile allows',
			details: ['sheet' => $this->sheetName, 'limit' => $this->limit]
		);
	}//end assertRoomFor()
}//end class
