<?php

/**
 * Sheet header matcher
 *
 * Matches the header cells of a sheet to the column names the import references.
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
 * Maps a header cell to the referenced column it names, ignoring case and spacing as normaliseHeader() does.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
final class SheetHeaderMatcher {
	/**
	 * The referenced column names, keyed by their normalised header.
	 *
	 * @var array<string, string>
	 */
	private array $wanted = [];

	/**
	 * Name the columns a header may match.
	 *
	 * @param array<int, string> $referenced The allowlisted column names.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The header normalisation is the reader's public static helper.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function __construct(array $referenced) {
		foreach ($referenced as $column) {
			$this->wanted[CmdbWorkbookReader::normaliseHeader(header: $column)] = $column;
		}
	}//end __construct()

	/**
	 * The referenced column a header cell names.
	 *
	 * @param string|null $header The header cell's text; null for an empty cell.
	 *
	 * @return string|null The referenced column name, or null when the cell is empty or names none.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The header normalisation is the reader's public static helper.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function nameFor(?string $header): ?string {
		if ($header === null) {
			return null;
		}

		return $this->wanted[CmdbWorkbookReader::normaliseHeader(header: $header)] ?? null;
	}//end nameFor()
}//end class
