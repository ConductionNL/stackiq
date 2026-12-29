<?php

/**
 * Cell reading for CMDB workbooks.
 *
 * Reads one worksheet row into its cells, a cell into its value (the cached
 * value for a formula the file never calculated), and turns column letters
 * into indexes and back. Split out of the CmdbWorkbookReader.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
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
 * Reads the cells of a CMDB worksheet.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
class CmdbCellReader {

	/**
	 * The value of one cell and whether its formula has no cached value.
	 *
	 * @param object $worksheet The worksheet.
	 * @param string $coordinate The cell coordinate, such as B7.
	 *
	 * @return array{value: mixed, uncached: bool}
	 */
	private function readCell(object $worksheet, string $coordinate): array {
		if ($worksheet->cellExists($coordinate) !== true) {
			return ['value' => null, 'uncached' => false];
		}

		$cell = $worksheet->getCell($coordinate);

		return [
			'value' => $this->cellValue(cell: $cell),
			'uncached' => $this->isUncachedFormula(cell: $cell) === true,
		];
	}//end readCell()

	/**
	 * The kept cells of one row, the columns whose formula has no cached value,
	 * and whether every kept cell is empty.
	 *
	 * @param SheetRowAddress $address The worksheet, the kept columns and the row number.
	 *
	 * @return array{cells: array<string, mixed>, uncached: array<int, string>, empty: bool}
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function readRow(SheetRowAddress $address): array {
		$cells = [];
		$uncached = [];
		foreach ($address->columns as $letters => $name) {
			['value' => $value, 'uncached' => $isUncached] = $this->readCell(worksheet: $address->worksheet, coordinate: $letters . $address->rowNumber);
			if ($isUncached === true) {
				$uncached[] = $name;
			}

			$cells[$name] = $value;
		}

		$empty = array_filter($cells, fn (mixed $value): bool => $this->hasContent(value: $value)) === [];

		return ['cells' => $cells, 'uncached' => $uncached, 'empty' => $empty];
	}//end readRow()

	/**
	 * The stored value of a cell; for a formula, the value Excel cached.
	 *
	 * A formula without a cached value, and a formula whose cached value is
	 * the number 0 (Excel's result for a reference to an empty cell), yield
	 * null.
	 *
	 * @param object $cell The PhpSpreadsheet cell.
	 *
	 * @return mixed A scalar or null.
	 */
	private function cellValue(object $cell): mixed {
		$value = $this->storedCellValue(cell: $cell);
		if (is_object($value) === true && method_exists($value, 'getPlainText') === true) {
			return (string)$value->getPlainText();
		}

		if (is_scalar($value) === false) {
			return null;
		}

		return $value;
	}//end cellValue()

	/**
	 * The value stored in a cell; for a formula the value Excel cached (the formula is never evaluated), with a cached zero read as empty.
	 *
	 * @param object $cell The worksheet cell
	 *
	 * @return mixed The stored value, or null for a formula whose cached result is zero
	 */
	private function storedCellValue(object $cell): mixed {
		if ($cell->getDataType() !== 'f') {
			return $cell->getValue();
		}

		$value = $cell->getOldCalculatedValue();
		if ((is_int($value) === true || is_float($value) === true) && (float)$value === 0.0) {
			return null;
		}

		return $value;
	}//end storedCellValue()

	/**
	 * Whether a cell holds a formula without a cached value.
	 *
	 * @param object $cell The PhpSpreadsheet cell.
	 *
	 * @return bool
	 */
	private function isUncachedFormula(object $cell): bool {
		return $cell->getDataType() === 'f' && $cell->getOldCalculatedValue() === null;
	}//end isUncachedFormula()

	/**
	 * Whether a cell value holds anything besides whitespace.
	 *
	 * @param mixed $value The cell value.
	 *
	 * @return bool True when the value is not null, not an empty string.
	 */
	private function hasContent(mixed $value): bool {
		if ($value === null) {
			return false;
		}

		return is_string($value) === false || trim($value) !== '';
	}//end hasContent()

	/**
	 * Column letters to a 1-based index ("A" = 1, "AA" = 27).
	 *
	 * @param string $letters The column letters.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function columnIndex(string $letters): int {
		$index = 0;
		foreach (str_split(strtoupper($letters)) as $char) {
			$index = (($index * 26) + (ord($char) - 64));
		}

		return $index;
	}//end columnIndex()

	/**
	 * A 1-based column index to its letters.
	 *
	 * @param int $index The column index.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function columnLetters(int $index): string {
		$letters = '';
		while ($index > 0) {
			$remainder = (($index - 1) % 26);
			$letters = chr(65 + $remainder) . $letters;
			$index = intdiv(($index - 1), 26);
		}

		return $letters;
	}//end columnLetters()

	/**
	 * The header text of a column, or null when its header cell is missing or not a plain value.
	 *
	 * @param object $worksheet The worksheet.
	 * @param string $letters The column letters.
	 *
	 * @return string|null The header, or null.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function headerAt(object $worksheet, string $letters): ?string {
		$coordinate = $letters . '1';
		if ($worksheet->cellExists($coordinate) === false) {
			return null;
		}

		$header = $this->cellValue(cell: $worksheet->getCell($coordinate));
		if (is_scalar($header) === false) {
			return null;
		}

		return (string)$header;
	}//end headerAt()

	/**
	 * Whether a formula has no cached value in the key column, or in any column when there is no key column.
	 *
	 * @param array<int, string> $uncached The columns whose formula has no cached value.
	 * @param string|null $keyColumn The key column, or null for any column.
	 *
	 * @return bool True when such a column exists.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function uncachedAt(array $uncached, ?string $keyColumn): bool {
		return $uncached !== [] && ($keyColumn === null || in_array($keyColumn, $uncached, true) === true);
	}//end uncachedAt()

	/**
	 * Read one data row of a sheet.
	 *
	 * @param SheetRowSource $source The worksheet, its resolved columns and how it is read.
	 * @param int $rowNumber The row number.
	 *
	 * @return array{empty: bool, cells: array<string, mixed>, uncached: array<int, string>, unseen: bool}
	 *         The row as readRow() reads it, plus whether it reads as empty only because
	 *         a formula in its key column has no cached value.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function readSourceRow(SheetRowSource $source, int $rowNumber): array {
		$read = $this->readRow(
			address: new SheetRowAddress(worksheet: $source->worksheet, columns: $source->columns, rowNumber: $rowNumber)
		);
		$read['unseen'] = $read['empty'] === true
			&& $this->uncachedAt(uncached: $read['uncached'], keyColumn: $source->plan->keyColumn) === true;

		return $read;
	}//end readSourceRow()

	/**
	 * The worksheets of the named sheets, keyed by sheet name, in the given order.
	 *
	 * @param object $book The workbook.
	 * @param array<int, string> $names The sheet names.
	 *
	 * @return array<string, object|null> Sheet name => worksheet, null for a sheet the workbook lacks.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function worksheetsByName(object $book, array $names): array {
		$worksheets = [];
		foreach ($names as $name) {
			$worksheets[$name] = $book->getSheetByName($name);
		}

		return $worksheets;
	}//end worksheetsByName()
}//end class
