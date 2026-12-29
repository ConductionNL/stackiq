<?php

/**
 * Loaded sheets test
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

use OCA\Stackiq\Service\Cmdb\LoadedSheets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * The loaded sheets keep the workbook and the sheet names in the order given.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
#[CoversClass(LoadedSheets::class)]
final class LoadedSheetsTest extends TestCase {
	/**
	 * The workbook and the names come back as given.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function testKeepsTheWorkbookAndTheNamesInOrder(): void {
		$workbook = new stdClass();

		$sheets = new LoadedSheets(spreadsheet: $workbook, names: ['Applicaties', 'Koppelingen']);

		$this->assertSame(expected: $workbook, actual: $sheets->spreadsheet);
		$this->assertSame(expected: ['Applicaties', 'Koppelingen'], actual: $sheets->names);
	}//end testKeepsTheWorkbookAndTheNamesInOrder()
}//end class
