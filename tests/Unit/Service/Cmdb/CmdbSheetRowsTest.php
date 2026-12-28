<?php

/**
 * Cmdb sheet rows test
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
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

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Service\Cmdb\CmdbSheetRows;
use OCA\Stackiq\Service\Cmdb\SheetReadPlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The data rows of one worksheet: the non-empty ones, the rows hidden by an uncached key, and the row limit.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
#[CoversClass(CmdbSheetRows::class)]
#[UsesClass(SheetReadPlan::class)]
final class CmdbSheetRowsTest extends TestCase {
	/**
	 * A fake worksheet whose cells are given as coordinate => [type, value, cached].
	 *
	 * @param array<string, array{0: string, 1: mixed, 2?: mixed}> $cells   The cells.
	 * @param int                                                   $lastRow The last data row.
	 * @param string                                                $lastCol The last data column.
	 *
	 * @return object
	 */
	private function worksheet(array $cells, int $lastRow=1, string $lastCol='A'): object {
		return new class($cells, $lastRow, $lastCol) {
			public function __construct(private readonly array $cells, private readonly int $lastRow, private readonly string $lastCol) {
			}

			public function getHighestDataRow(): int {
				return $this->lastRow;
			}

			public function getHighestDataColumn(int $row): string {
				return $this->lastCol;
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

	public function testEmptyRowsAreSkippedAndTheOthersKeepTheirNumber(): void {
		$sheet = $this->worksheet(['A2' => ['s', 'app-1'], 'A4' => ['s', 'app-3']], lastRow: 4);
		$plan = new SheetReadPlan(sheetName: 'Apps', limit: 10, worksheet: $sheet, columns: ['A' => 'id']);

		$found = (new CmdbSheetRows())->read(plan: $plan);

		$this->assertSame([2, 4], array_column($found['rows'], 'row'));
		$this->assertSame(['id' => 'app-3'], $found['rows'][1]['cells']);
		$this->assertSame('Apps', $found['rows'][0]['sheet']);
		$this->assertSame([], $found['unseen']);
	}

	public function testARowEmptyOnlyForAnUncachedKeyIsListedAsUnseen(): void {
		$sheet = $this->worksheet(['A2' => ['f', '=B9', null], 'A3' => ['s', 'app-2']], lastRow: 3);
		$plan = new SheetReadPlan(sheetName: 'Apps', limit: 10, worksheet: $sheet, columns: ['A' => 'id'], keyColumn: 'id');

		$found = (new CmdbSheetRows())->read(plan: $plan);

		$this->assertSame([3], array_column($found['rows'], 'row'));
		$this->assertSame([2], $found['unseen']);
	}

	public function testAnUncachedColumnOtherThanTheKeyIsNotUnseen(): void {
		$sheet = $this->worksheet(['A2' => ['f', '=B9', null]], lastRow: 2);
		$plan = new SheetReadPlan(sheetName: 'Apps', limit: 10, worksheet: $sheet, columns: ['A' => 'note'], keyColumn: 'id');

		$found = (new CmdbSheetRows())->read(plan: $plan);

		$this->assertSame([], $found['rows']);
		$this->assertSame([], $found['unseen']);
	}

	public function testMoreRowsThanTheLimitRefuseTheSheet(): void {
		$sheet = $this->worksheet(['A2' => ['s', 'a'], 'A3' => ['s', 'b'], 'A4' => ['s', 'c']], lastRow: 4);
		$plan = new SheetReadPlan(sheetName: 'Apps', limit: 2, worksheet: $sheet, columns: ['A' => 'id']);

		try {
			(new CmdbSheetRows())->read(plan: $plan);
			$this->fail('The third row should have been refused.');
		} catch (CmdbImportException $e) {
			$this->assertSame(CmdbImportException::TOO_MANY_ROWS, $e->getErrorCode());
		}
	}

	public function testExactlyTheLimitIsAllowed(): void {
		$sheet = $this->worksheet(['A2' => ['s', 'a'], 'A3' => ['s', 'b']], lastRow: 3);
		$plan = new SheetReadPlan(sheetName: 'Apps', limit: 2, worksheet: $sheet, columns: ['A' => 'id']);

		$this->assertCount(2, (new CmdbSheetRows())->read(plan: $plan)['rows']);
	}
}//end class
