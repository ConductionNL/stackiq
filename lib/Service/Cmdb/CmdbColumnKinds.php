<?php

/**
 * CMDB column kinds.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What {@see CmdbRowNormaliser::normalise()} needs to know about a row's
 * columns: which hold Excel serial dates, which hold identifiers, which
 * values mean empty per column, and the workbook's date system.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Cmdb;

/**
 * The column kinds of one row, as the import profile describes them.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class CmdbColumnKinds {
	/**
	 * Whether the workbook uses the 1904 date system.
	 *
	 * @var boolean
	 */
	private bool $date1904 = false;

	/**
	 * Values that mean empty, per column.
	 *
	 * @var array<string, array<int, string>>
	 */
	private array $emptyValues = [];

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $dateColumns Columns holding Excel serial dates.
	 * @param array<int, string> $idColumns   Columns holding identifiers.
	 */
	public function __construct(
		public readonly array $dateColumns,
		public readonly array $idColumns,
	) {
	}//end __construct()

	/**
	 * The same column kinds with the values that mean empty, per column.
	 *
	 * @param array<string, array<int, string>> $emptyValues Values that mean empty, per column.
	 *
	 * @return self A copy with those empty values.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function withEmptyValues(array $emptyValues): self {
		$copy = clone $this;
		$copy->emptyValues = $emptyValues;
		return $copy;
	}//end withEmptyValues()

	/**
	 * The values that mean empty in one column.
	 *
	 * @param string $column The column name.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function emptyValuesOf(string $column): array {
		return ($this->emptyValues[$column] ?? []);
	}//end emptyValuesOf()

	/**
	 * The same column kinds for a workbook with the given date system.
	 *
	 * @param bool $date1904 Whether the workbook uses the 1904 date system.
	 *
	 * @return self A copy with that date system.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The date system is a property of the workbook, not a mode switch.
	 */
	public function withDate1904(bool $date1904): self {
		$copy = clone $this;
		$copy->date1904 = $date1904;
		return $copy;
	}//end withDate1904()

	/**
	 * Whether the workbook uses the 1904 date system.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function date1904(): bool {
		return $this->date1904;
	}//end date1904()
}//end class
