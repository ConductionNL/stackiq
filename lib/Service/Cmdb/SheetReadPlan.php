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

use OCA\Stackiq\Exception\CmdbImportException;

/**
 * The sheet name, the row limit and the key column of one sheet read.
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
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function __construct(
		public readonly string $sheetName,
		public readonly int $limit,
		public readonly ?string $keyColumn=null,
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

	/**
	 * The entry of one non-empty data row, refused when the sheet already holds the most rows allowed.
	 *
	 * @param array<string, mixed> $read The row as the cell reader read it, plus its `row` number and the `count` of rows collected so far.
	 *
	 * @return array<string, mixed> The sheet, row, cells and uncached columns.
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function rowEntry(array $read): array {
		$this->assertRoomFor(count: $read['count']);

		return ['sheet' => $this->sheetName, 'row' => $read['row'], 'cells' => $read['cells'], 'uncached' => $read['uncached']];
	}//end rowEntry()
}//end class
