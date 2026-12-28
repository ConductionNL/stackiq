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
#[UsesClass(SheetReadPlan::class)]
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
	 * The rows are read from the second one to the last data row, each beside its row number.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testReadsYieldsEveryDataRowByNumber(): void {
		$worksheet = new class() {
			/**
			 * The last data row.
			 *
			 * @return int
			 */
			public function getHighestDataRow(): int {
				return 4;
			}
		};
		$source = new SheetRowSource(worksheet: $worksheet, columns: [], plan: new SheetReadPlan(sheetName: 'Applicaties', limit: 10));

		$this->assertSame(expected: [2, 3, 4], actual: array_keys(iterator_to_array($source->reads())));
	}//end testReadsYieldsEveryDataRowByNumber()

	/**
	 * A sheet with no data row yields nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testReadsYieldsNothingForAHeaderOnlySheet(): void {
		$worksheet = new class() {
			/**
			 * The last data row.
			 *
			 * @return int
			 */
			public function getHighestDataRow(): int {
				return 1;
			}
		};
		$source = new SheetRowSource(worksheet: $worksheet, columns: [], plan: new SheetReadPlan(sheetName: 'Applicaties', limit: 10));

		$this->assertSame(expected: [], actual: iterator_to_array($source->reads()));
	}//end testReadsYieldsNothingForAHeaderOnlySheet()
}//end class
