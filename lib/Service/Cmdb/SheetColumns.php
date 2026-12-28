<?php

/**
 * Sheet columns
 *
 * The resolved columns of one source sheet beside the columns the profile requires and the ones the sheet is known to lack.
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
 * One source sheet's resolved columns, with the columns the import requires and the ones it is known to lack.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class SheetColumns {
	/**
	 * Bring one sheet's resolved columns together with what the profile says about them.
	 *
	 * @param string                $name     The sheet name.
	 * @param array<string, string> $columns  Column letter => referenced column name.
	 * @param array<int, string>    $required The columns every source sheet must have.
	 * @param array<int, string>    $absent   The columns this sheet is known not to have.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function __construct(
		public readonly string $name,
		public readonly array $columns,
		public readonly array $required,
		public readonly array $absent,
	) {
	}//end __construct()

	/**
	 * The column names a sheet needs no optional-column warning for: those it has, requires or is known to lack.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function known(): array {
		return array_merge(array_values($this->columns), $this->required, $this->absent);
	}//end known()
}//end class
