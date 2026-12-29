<?php

/**
 * Tests for CmdbCellReader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Service\Cmdb\CmdbCellReader;
use OCA\Stackiq\Service\Cmdb\SheetReadPlan;
use OCA\Stackiq\Service\Cmdb\SheetRowAddress;
use OCA\Stackiq\Service\Cmdb\SheetRowSource;
use PHPUnit\Framework\TestCase;

/**
 * The cells of a worksheet row read as the import needs them: the cached value of a
 * formula, the columns whose formula has none, and whether the row is empty.
 */
class CmdbCellReaderTest extends TestCase {
	/**
	 * A fake worksheet whose cells are given as coordinate => [type, value, cached].
	 *
	 * @param array<string, array{0: string, 1: mixed, 2?: mixed}> $cells The cells.
	 *
	 * @return object
	 */
	private function worksheet(array $cells): object {
		return new class($cells) {
			public function __construct(private readonly array $cells) {
			}

			public function cellExists(string $coordinate): bool {
				return isset($this->cells[$coordinate]);
			}

			public function getCell(string $coordinate): object {
				[$type, $value, $cached] = $this->cells[$coordinate] + [2 => null];

				return new class($type, $value, $cached) {
					public function __construct(private readonly string $type, private readonly mixed $value, private readonly mixed $cached) {
					}

					public function getDataType(): string {
						return $this->type;
					}

					public function getValue(): mixed {
						return $this->value;
					}

					public function getOldCalculatedValue(): mixed {
						return $this->cached;
					}
				};
			}
		};
	}

	public function testARowReadsItsKeptCellsByColumnName(): void {
		$sheet = $this->worksheet(['A2' => ['s', 'app-1'], 'B2' => ['n', 7]]);

		$row = (new CmdbCellReader())->readRow(
			address: new SheetRowAddress(worksheet: $sheet, columns: ['A' => 'id', 'B' => 'count', 'C' => 'gap'], rowNumber: 2)
		);

		$this->assertSame(['id' => 'app-1', 'count' => 7, 'gap' => null], $row['cells']);
		$this->assertSame([], $row['uncached']);
		$this->assertFalse($row['empty']);
	}

	public function testAFormulaReadsItsCachedValueAndACachedZeroReadsAsEmpty(): void {
		$sheet = $this->worksheet(['A2' => ['f', '=B2', 'cached'], 'B2' => ['f', '=C2', 0]]);

		$row = (new CmdbCellReader())->readRow(
			address: new SheetRowAddress(worksheet: $sheet, columns: ['A' => 'id', 'B' => 'ref'], rowNumber: 2)
		);

		$this->assertSame(['id' => 'cached', 'ref' => null], $row['cells']);
		$this->assertSame([], $row['uncached']);
		$this->assertFalse($row['empty']);
	}

	public function testAFormulaWithoutACachedValueIsNamedAndTheRowReadsAsEmpty(): void {
		$sheet = $this->worksheet(['A2' => ['f', '=B2', null], 'B2' => ['s', '   ']]);

		$row = (new CmdbCellReader())->readRow(
			address: new SheetRowAddress(worksheet: $sheet, columns: ['A' => 'id', 'B' => 'note'], rowNumber: 2)
		);

		$this->assertSame(['id'], $row['uncached']);
		$this->assertTrue($row['empty']);
	}

	public function testAnUncachedFormulaCountsOnlyInTheKeyColumnWhenOneIsGiven(): void {
		$reader = new CmdbCellReader();

		$this->assertTrue($reader->uncachedAt(uncached: ['note'], keyColumn: null));
		$this->assertTrue($reader->uncachedAt(uncached: ['id', 'note'], keyColumn: 'id'));
		$this->assertFalse($reader->uncachedAt(uncached: ['note'], keyColumn: 'id'));
		$this->assertFalse($reader->uncachedAt(uncached: [], keyColumn: null));
	}

	public function testColumnLettersAndIndexesRoundTrip(): void {
		$reader = new CmdbCellReader();

		$this->assertSame(1, $reader->columnIndex(letters: 'A'));
		$this->assertSame(27, $reader->columnIndex(letters: 'aa'));
		$this->assertSame('AA', $reader->columnLetters(index: 27));
		$this->assertSame('Z', $reader->columnLetters(index: 26));
	}

	public function testTheHeaderIsReadFromRowOneAndAMissingOrNonScalarHeaderIsNull(): void {
		$sheet = $this->worksheet(['A1' => ['s', 'Naam'], 'B1' => ['n', 5]]);
		$reader = new CmdbCellReader();

		$this->assertSame('Naam', $reader->headerAt(worksheet: $sheet, letters: 'A'));
		$this->assertSame('5', $reader->headerAt(worksheet: $sheet, letters: 'B'));
		$this->assertNull($reader->headerAt(worksheet: $sheet, letters: 'C'));
	}

	/**
	 * A source row reads its cells and counts as unseen only when its key column holds an uncached formula.
	 *
	 * @return void
	 */
	public function testASourceRowIsUnseenOnlyForAnUncachedKeyColumn(): void {
		$sheet = $this->worksheet(['A2' => ['f', '=B2', null], 'A3' => ['s', 'app-3'], 'B4' => ['f', '=C4', null]]);
		$columns = ['A' => 'id', 'B' => 'note'];
		$source = new SheetRowSource(worksheet: $sheet, columns: $columns, plan: new SheetReadPlan(sheetName: 'Apps', limit: 10, keyColumn: 'id'));
		$reader = new CmdbCellReader();

		$uncachedKey = $reader->readSourceRow(source: $source, rowNumber: 2);
		$this->assertTrue(condition: $uncachedKey['empty']);
		$this->assertTrue(condition: $uncachedKey['unseen']);

		$filled = $reader->readSourceRow(source: $source, rowNumber: 3);
		$this->assertFalse(condition: $filled['empty']);
		$this->assertFalse(condition: $filled['unseen']);
		$this->assertSame(expected: ['id' => 'app-3', 'note' => null], actual: $filled['cells']);

		$uncachedOther = $reader->readSourceRow(source: $source, rowNumber: 4);
		$this->assertTrue(condition: $uncachedOther['empty']);
		$this->assertFalse(condition: $uncachedOther['unseen']);
	}//end testASourceRowIsUnseenOnlyForAnUncachedKeyColumn()

}
