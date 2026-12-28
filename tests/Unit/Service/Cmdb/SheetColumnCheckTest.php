<?php

/**
 * Sheet column check test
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

use OCA\Stackiq\Service\Cmdb\SheetColumnCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A column check keeps the sheet name, the resolved columns and the columns to skip it was given.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
#[CoversClass(SheetColumnCheck::class)]
final class SheetColumnCheckTest extends TestCase {
	/**
	 * The three values come back as given.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function testKeepsSheetNameColumnsAndSkip(): void {
		$check = new SheetColumnCheck(sheetName: 'Applicaties', columns: ['A' => 'App ID'], skip: ['Naam']);

		$this->assertSame('Applicaties', $check->sheetName);
		$this->assertSame(['A' => 'App ID'], $check->columns);
		$this->assertSame(['Naam'], $check->skip);
	}//end testKeepsSheetNameColumnsAndSkip()
}//end class
