<?php

/**
 * Sheet column tests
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

use OCA\Stackiq\Service\Cmdb\OptionalColumnWarnings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A sheet gets one warning per mapped column it lacks, except the columns to skip.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
#[CoversClass(OptionalColumnWarnings::class)]
final class OptionalColumnWarningsTest extends TestCase {
	/**
	 * Only a mapped column that is neither on the sheet nor skipped is warned about.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testWarnsOnlyForMappedColumnsTheSheetLacksAndIsNotToSkip(): void {
		$warnings = new OptionalColumnWarnings(mapped: ['Naam', 'Status', 'Eigenaar'], skip: ['Eigenaar']);

		$this->assertSame(
			expected: [['sheet' => 'Applicaties', 'column' => 'Status', 'message' => 'Optional column "Status" not found']],
			actual: $warnings->forSheet(sheetName: 'Applicaties', columns: ['A' => 'Naam'])
		);
	}//end testWarnsOnlyForMappedColumnsTheSheetLacksAndIsNotToSkip()

	/**
	 * A sheet that has every mapped column gets no warning.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testAFullSheetGetsNoWarning(): void {
		$warnings = new OptionalColumnWarnings(mapped: ['Naam'], skip: []);

		$this->assertSame(expected: [], actual: $warnings->forSheet(sheetName: 'Applicaties', columns: ['A' => 'Naam']));
	}//end testAFullSheetGetsNoWarning()
}//end class
