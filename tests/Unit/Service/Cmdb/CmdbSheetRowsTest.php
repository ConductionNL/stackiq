<?php

/**
 * Sheet rows test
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
use OCA\Stackiq\Service\Cmdb\CmdbCellReader;
use OCA\Stackiq\Service\Cmdb\CmdbSheetRows;
use OCA\Stackiq\Service\Cmdb\SheetReadPlan;
use OCA\Stackiq\Service\Cmdb\SheetRowAddress;
use OCA\Stackiq\Service\Cmdb\SheetRowSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Reading the data rows of a worksheet: kept rows, skipped empty rows, rows hidden by an uncached formula and the row limit.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
#[CoversClass(CmdbSheetRows::class)]
#[UsesClass(CmdbCellReader::class)]
#[UsesClass(SheetReadPlan::class)]
#[UsesClass(SheetRowAddress::class)]
#[UsesClass(SheetRowSource::class)]
#[UsesClass(CmdbImportException::class)]
final class CmdbSheetRowsTest extends TestCase {
	/**
	 * A worksheet of string and formula cells with a highest data row.
	 *
	 * @param array<string, array{0: string, 1: mixed, 2?: mixed}> $cells The cells by coordinate: type, value, cached value.
	 * @param int                                                    $last  The highest data row.
	 *
	 * @return object
	 */
	private function worksheet(array $cells, int $last): object {
		return new class($cells, $last) {
			public function __construct(private readonly array $cells, private readonly int $last) {
			}

			public function getHighestDataRow(): int {
				return $this->last;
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

	/**
	 * Non-empty rows are kept with their sheet and row number; empty rows are skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testNonEmptyRowsAreKeptAndEmptyRowsAreSkipped(): void {
		$sheet = $this->worksheet(['A2' => ['s', 'app-1'], 'A4' => ['s', 'app-2']], 4);
		$source = new SheetRowSource(worksheet: $sheet, columns: ['A' => 'id'], plan: new SheetReadPlan(sheetName: 'Apps', limit: 10));

		$read = (new CmdbSheetRows())->read(source: $source);

		$this->assertSame(
			[
				['sheet' => 'Apps', 'row' => 2, 'cells' => ['id' => 'app-1'], 'uncached' => []],
				['sheet' => 'Apps', 'row' => 4, 'cells' => ['id' => 'app-2'], 'uncached' => []],
			],
			$read['rows']
		);
		$this->assertSame([], $read['unseen']);
	}//end testNonEmptyRowsAreKeptAndEmptyRowsAreSkipped()

	/**
	 * A row that only reads as empty because its key formula has no cached value is listed as unseen.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testARowHiddenByAnUncachedKeyFormulaIsListedAsUnseen(): void {
		$sheet = $this->worksheet(['A2' => ['f', '=B2', null], 'B3' => ['f', '=C3', null]], 3);
		$plan = new SheetReadPlan(sheetName: 'Apps', limit: 10, keyColumn: 'id');

		$read = (new CmdbSheetRows())->read(source: new SheetRowSource(worksheet: $sheet, columns: ['A' => 'id', 'B' => 'note'], plan: $plan));

		$this->assertSame([], $read['rows']);
		$this->assertSame([2], $read['unseen']);
	}//end testARowHiddenByAnUncachedKeyFormulaIsListedAsUnseen()

	/**
	 * One row over the limit is refused; empty rows do not count towards it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testOneRowOverTheLimitIsRefused(): void {
		$sheet = $this->worksheet(['A2' => ['s', 'app-1'], 'A5' => ['s', 'app-2']], 5);
		$source = new SheetRowSource(worksheet: $sheet, columns: ['A' => 'id'], plan: new SheetReadPlan(sheetName: 'Apps', limit: 1));

		try {
			(new CmdbSheetRows())->read(source: $source);
			$this->fail('The second row is over the limit.');
		} catch (CmdbImportException $refused) {
			$this->assertSame(CmdbImportException::TOO_MANY_ROWS, $refused->getErrorCode());
			$this->assertSame(['sheet' => 'Apps', 'limit' => 1], $refused->getDetails());
		}
	}//end testOneRowOverTheLimitIsRefused()
}//end class
