<?php

/**
 * Header sheets test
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

use OCA\Stackiq\Service\Cmdb\HeaderSheets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The header sheets keep the workbook and the sheet names they were given.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
#[CoversClass(HeaderSheets::class)]
final class HeaderSheetsTest extends TestCase {
	/**
	 * The workbook and the sheet names are read back unchanged, in profile order.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function testKeepsSpreadsheetAndSheetNames(): void {
		$spreadsheet = new \stdClass();
		$headers = new HeaderSheets(spreadsheet: $spreadsheet, sheetNames: ['Applicaties', 'Modules']);

		$this->assertSame($spreadsheet, $headers->spreadsheet);
		$this->assertSame(['Applicaties', 'Modules'], $headers->sheetNames);
	}//end testKeepsSpreadsheetAndSheetNames()
}//end class
