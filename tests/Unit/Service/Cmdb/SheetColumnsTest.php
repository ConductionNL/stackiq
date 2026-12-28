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
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Service\Cmdb\SheetColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A sheet keeps the name and the columns it was given.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
#[CoversClass(SheetColumns::class)]
final class SheetColumnsTest extends TestCase {
	/**
	 * The name and the column map are read back unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function testKeepsNameAndColumns(): void {
		$sheet = new SheetColumns(sheetName: 'Applicaties', columns: ['A' => 'Naam', 'C' => 'Status']);

		$this->assertSame('Applicaties', $sheet->sheetName);
		$this->assertSame(['A' => 'Naam', 'C' => 'Status'], $sheet->columns);
	}//end testKeepsNameAndColumns()
}//end class
