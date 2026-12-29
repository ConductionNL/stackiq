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
	 * A row's address carries the source's worksheet and columns and the row number asked for.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testAddressOfNamesTheRowOfTheSameWorksheet(): void {
		$worksheet = new stdClass();
		$source = new SheetRowSource(worksheet: $worksheet, columns: ['A' => 'App ID'], plan: new SheetReadPlan(sheetName: 'Applicaties', limit: 10, keyColumn: 'App ID'));

		$address = $source->addressOf(rowNumber: 7);

		$this->assertSame(expected: $worksheet, actual: $address->worksheet);
		$this->assertSame(expected: ['A' => 'App ID'], actual: $address->columns);
		$this->assertSame(expected: 7, actual: $address->rowNumber);
	}//end testAddressOfNamesTheRowOfTheSameWorksheet()
}//end class
