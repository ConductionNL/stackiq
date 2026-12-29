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

use OCA\Stackiq\Service\Cmdb\CmdbImportProfile;
use OCA\Stackiq\Service\Cmdb\HeaderSheets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * The header sheets keep the workbook, the sheet names and the profile they were given.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
#[CoversClass(HeaderSheets::class)]
final class HeaderSheetsTest extends TestCase {
	/**
	 * What goes in comes out, in the order given.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function testKeepsWorkbookSheetNamesAndProfile(): void {
		$workbook = new stdClass();
		$profile = $this->createMock(CmdbImportProfile::class);

		$sheets = new HeaderSheets(spreadsheet: $workbook, sheetNames: ['Applicaties', 'Modules'], profile: $profile);

		$this->assertSame($workbook, $sheets->spreadsheet);
		$this->assertSame(['Applicaties', 'Modules'], $sheets->sheetNames);
		$this->assertSame($profile, $sheets->profile);
	}//end testKeepsWorkbookSheetNamesAndProfile()
}//end class
