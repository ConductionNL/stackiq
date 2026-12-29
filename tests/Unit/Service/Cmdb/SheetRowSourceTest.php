<?php

/**
 * Sheet row source test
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

use OCA\Stackiq\Service\Cmdb\SheetReadPlan;
use OCA\Stackiq\Service\Cmdb\SheetRowSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * A source keeps the worksheet, the columns and the plan it was given.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
#[CoversClass(SheetRowSource::class)]
#[UsesClass(\OCA\Stackiq\Service\Cmdb\SheetReadPlan::class)]
#[UsesClass(\OCA\Stackiq\Service\Cmdb\CmdbCellReader::class)]
#[UsesClass(\OCA\Stackiq\Service\Cmdb\SheetRowAddress::class)]
final class SheetRowSourceTest extends TestCase {
	/**
	 * The worksheet, its columns and its plan come back as given.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testKeepsWorksheetColumnsAndPlan(): void {
		$worksheet = new stdClass();
		$plan = new SheetReadPlan(sheetName: 'Applicaties', limit: 10, keyColumn: 'App ID');

		$source = new SheetRowSource(worksheet: $worksheet, columns: ['A' => 'App ID'], plan: $plan);

		$this->assertSame(expected: $worksheet, actual: $source->worksheet);
		$this->assertSame(expected: ['A' => 'App ID'], actual: $source->columns);
		$this->assertSame(expected: $plan, actual: $source->plan);
	}//end testKeepsWorksheetColumnsAndPlan()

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
	 * A row with content comes back as the kept row, with the sheet and row number.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testAFilledRowIsKeptWithItsSheetAndRowNumber(): void {
		$source = new SheetRowSource(
			worksheet: $this->worksheet(['A3' => ['s', 'app-1'], 'B3' => ['n', 7]]),
			columns: ['A' => 'id', 'B' => 'count'],
			plan: new SheetReadPlan(sheetName: 'Applicaties', limit: 10, keyColumn: 'id')
		);

		$entry = $source->entry(rowNumber: 3);

		$this->assertFalse($entry['empty']);
		$this->assertFalse($entry['unseen']);
		$this->assertSame(['sheet' => 'Applicaties', 'row' => 3, 'cells' => ['id' => 'app-1', 'count' => 7], 'uncached' => []], $entry['row']);
	}//end testAFilledRowIsKeptWithItsSheetAndRowNumber()

	/**
	 * A blank row is empty and unseen only when the key column's formula has no cached value.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testABlankRowIsUnseenOnlyWhenTheKeyColumnFormulaHasNoCachedValue(): void {
		$plan    = new SheetReadPlan(sheetName: 'Applicaties', limit: 10, keyColumn: 'id');
		$columns = ['A' => 'id', 'B' => 'note'];

		$blank = (new SheetRowSource(worksheet: $this->worksheet(['A2' => ['s', '  ']]), columns: $columns, plan: $plan))->entry(rowNumber: 2);
		$this->assertTrue($blank['empty']);
		$this->assertFalse($blank['unseen']);

		$uncachedKey = (new SheetRowSource(worksheet: $this->worksheet(['A2' => ['f', '=B2', null]]), columns: $columns, plan: $plan))->entry(rowNumber: 2);
		$this->assertTrue($uncachedKey['empty']);
		$this->assertTrue($uncachedKey['unseen']);

		$uncachedOther = (new SheetRowSource(worksheet: $this->worksheet(['B2' => ['f', '=A2', null]]), columns: $columns, plan: $plan))->entry(rowNumber: 2);
		$this->assertTrue($uncachedOther['empty']);
		$this->assertFalse($uncachedOther['unseen']);
	}//end testABlankRowIsUnseenOnlyWhenTheKeyColumnFormulaHasNoCachedValue()
}//end class
