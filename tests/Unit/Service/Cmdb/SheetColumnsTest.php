<?php

/**
 * Sheet columns test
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

use OCA\Stackiq\Service\Cmdb\CmdbImportProfile;
use OCA\Stackiq\Service\Cmdb\SheetColumns;
use OCA\Stackiq\Service\Cmdb\SheetHeaderSet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * A sheet's known columns are those it has, requires or lacks; a header set keeps what it was given.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
#[CoversClass(SheetColumns::class)]
#[CoversClass(SheetHeaderSet::class)]
#[UsesClass(SheetColumns::class)]
final class SheetColumnsTest extends TestCase {
	/**
	 * The known columns join the resolved names, the required and the absent ones.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function testKnownJoinsResolvedRequiredAndAbsentColumns(): void {
		$sheet = new SheetColumns(name: 'Apps', columns: ['A' => 'Naam', 'C' => 'Eigenaar'], required: ['Naam', 'ID'], absent: ['Notitie']);

		$this->assertSame(expected: ['Naam', 'Eigenaar', 'Naam', 'ID', 'Notitie'], actual: $sheet->known());
		$this->assertSame(expected: 'Apps', actual: $sheet->name);
	}//end testKnownJoinsResolvedRequiredAndAbsentColumns()

	/**
	 * A header set keeps the workbook and the sheet names as given.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function testAHeaderSetKeepsTheWorkbookAndSheetNames(): void {
		$workbook = new stdClass();
		$profile = $this->createMock(originalClassName: CmdbImportProfile::class);
		$set = new SheetHeaderSet(spreadsheet: $workbook, sheetNames: ['Apps', 'Servers'], profile: $profile);

		$this->assertSame(expected: $workbook, actual: $set->spreadsheet);
		$this->assertSame(expected: ['Apps', 'Servers'], actual: $set->sheetNames);
		$this->assertSame(expected: $profile, actual: $set->profile);
	}//end testAHeaderSetKeepsTheWorkbookAndSheetNames()

	/**
	 * A header set builds a sheet's columns from the profile's required and absent columns.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function testAHeaderSetBuildsASheetFromTheProfile(): void {
		$profile = $this->createMock(originalClassName: CmdbImportProfile::class);
		$profile->method('requiredColumns')->willReturn(['Naam']);
		$profile->method('absentColumns')->with('Apps')->willReturn(['Notitie']);
		$set = new SheetHeaderSet(spreadsheet: new stdClass(), sheetNames: ['Apps'], profile: $profile);

		$sheet = $set->sheetColumns(name: 'Apps', columns: ['A' => 'Naam']);

		$this->assertSame(expected: 'Apps', actual: $sheet->name);
		$this->assertSame(expected: ['A' => 'Naam'], actual: $sheet->columns);
		$this->assertSame(expected: ['Naam'], actual: $sheet->required);
		$this->assertSame(expected: ['Notitie'], actual: $sheet->absent);
	}//end testAHeaderSetKeepsTheWorkbookAndSheetNames()
}//end class
