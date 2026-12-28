<?php

/**
 * Sheet row collector test
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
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

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Service\Cmdb\SheetReadPlan;
use OCA\Stackiq\Service\Cmdb\SheetRowAddress;
use OCA\Stackiq\Service\Cmdb\SheetRowCollector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A collector keeps the rows with content up to the plan's limit, and notes the rows that only an
 * uncached key formula emptied.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
#[CoversClass(SheetRowCollector::class)]
#[UsesClass(SheetReadPlan::class)]
#[UsesClass(SheetRowAddress::class)]
#[UsesClass(\OCA\Stackiq\Service\Cmdb\CmdbCellReader::class)]
final class SheetRowCollectorTest extends TestCase {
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
	}//end worksheet()

	/**
	 * The address of one row of the fake worksheet.
	 *
	 * @param object $sheet  The worksheet.
	 * @param int    $number The row number.
	 *
	 * @return SheetRowAddress
	 */
	private function row(object $sheet, int $number): SheetRowAddress {
		return new SheetRowAddress(worksheet: $sheet, columns: ['A' => 'id', 'B' => 'note'], rowNumber: $number);
	}//end row()

	/**
	 * A row with content is kept under its sheet name and number, with its cells by column name.
	 *
	 * @return void
	 */
	public function testARowWithContentIsKept(): void {
		$sheet = $this->worksheet(['A2' => ['s', 'app-1'], 'B2' => ['s', 'first'], 'A3' => ['s', 'app-2']]);
		$collector = new SheetRowCollector(plan: new SheetReadPlan(sheetName: 'Apps', limit: 5));

		$collector->collect(address: $this->row(sheet: $sheet, number: 2));
		$collector->collect(address: $this->row(sheet: $sheet, number: 3));

		$this->assertSame(
			[
				['sheet' => 'Apps', 'row' => 2, 'cells' => ['id' => 'app-1', 'note' => 'first'], 'uncached' => []],
				['sheet' => 'Apps', 'row' => 3, 'cells' => ['id' => 'app-2', 'note' => null], 'uncached' => []],
			],
			$collector->rows()
		);
		$this->assertSame([], $collector->unseen());
	}//end testARowWithContentIsKept()

	/**
	 * An empty row is dropped, and is not noted when no formula in it lacks a cached value.
	 *
	 * @return void
	 */
	public function testAnEmptyRowIsDroppedAndNotNoted(): void {
		$sheet = $this->worksheet(['A2' => ['s', '   ']]);
		$collector = new SheetRowCollector(plan: new SheetReadPlan(sheetName: 'Apps', limit: 5, keyColumn: 'id'));

		$collector->collect(address: $this->row(sheet: $sheet, number: 2));

		$this->assertSame([], $collector->rows());
		$this->assertSame([], $collector->unseen());
	}//end testAnEmptyRowIsDroppedAndNotNoted()

	/**
	 * A row emptied only by a key formula without a cached value is noted; one emptied in another column is not.
	 *
	 * @return void
	 */
	public function testAnUncachedKeyFormulaIsNotedByRowNumber(): void {
		$sheet = $this->worksheet(['A2' => ['f', '=B9', null], 'B3' => ['f', '=B9', null]]);
		$collector = new SheetRowCollector(plan: new SheetReadPlan(sheetName: 'Apps', limit: 5, keyColumn: 'id'));

		$collector->collect(address: $this->row(sheet: $sheet, number: 2));
		$collector->collect(address: $this->row(sheet: $sheet, number: 3));

		$this->assertSame([], $collector->rows());
		$this->assertSame([2], $collector->unseen());
	}//end testAnUncachedKeyFormulaIsNotedByRowNumber()

	/**
	 * Without a key column any uncached formula in an empty row is noted.
	 *
	 * @return void
	 */
	public function testWithoutAKeyColumnAnyUncachedFormulaIsNoted(): void {
		$sheet = $this->worksheet(['B2' => ['f', '=B9', null]]);
		$collector = new SheetRowCollector(plan: new SheetReadPlan(sheetName: 'Archive', limit: 5));

		$collector->collect(address: $this->row(sheet: $sheet, number: 2));

		$this->assertSame([2], $collector->unseen());
	}//end testWithoutAKeyColumnAnyUncachedFormulaIsNoted()

	/**
	 * A row past the limit is refused with TOO_MANY_ROWS, naming the sheet and the limit; the rows before it stay.
	 *
	 * @return void
	 */
	public function testARowPastTheLimitIsRefused(): void {
		$sheet = $this->worksheet(['A2' => ['s', 'one'], 'A3' => ['s', 'two']]);
		$collector = new SheetRowCollector(plan: new SheetReadPlan(sheetName: 'Apps', limit: 1));
		$collector->collect(address: $this->row(sheet: $sheet, number: 2));

		try {
			$collector->collect(address: $this->row(sheet: $sheet, number: 3));
			$this->fail('The second row should be refused.');
		} catch (CmdbImportException $e) {
			$this->assertSame(CmdbImportException::TOO_MANY_ROWS, $e->getErrorCode());
			$this->assertSame(['sheet' => 'Apps', 'limit' => 1], $e->getDetails());
		}

		$this->assertCount(1, $collector->rows());
	}//end testARowPastTheLimitIsRefused()
}//end class
