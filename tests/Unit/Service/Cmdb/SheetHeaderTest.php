<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Service\Cmdb\SheetHeader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * A sheet header keeps the name and the worksheet it was given.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
#[CoversClass(SheetHeader::class)]
final class SheetHeaderTest extends TestCase {
	/**
	 * The name and the worksheet come back as given.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function testKeepsNameAndWorksheet(): void {
		$worksheet = new stdClass();
		$header = new SheetHeader(sheetName: 'Applicaties', worksheet: $worksheet);

		$this->assertSame('Applicaties', $header->sheetName);
		$this->assertSame($worksheet, $header->worksheet);
	}//end testKeepsNameAndWorksheet()
}//end class
