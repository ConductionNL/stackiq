<?php

/**
 * Sheet read plan test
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A plan keeps the worksheet, its columns, the sheet name, the limit and the key column it was given.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
#[CoversClass(SheetReadPlan::class)]
final class SheetReadPlanTest extends TestCase {
	/**
	 * The archive sheet has no key column; a source sheet has one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testKeepsNameLimitAndKeyColumn(): void {
		$sheet = new \stdClass();
		$archive = new SheetReadPlan(sheetName: 'Archief', limit: 500, worksheet: $sheet, columns: ['A' => 'App ID']);
		$this->assertSame('Archief', $archive->sheetName);
		$this->assertSame(500, $archive->limit);
		$this->assertSame($sheet, $archive->worksheet);
		$this->assertSame(['A' => 'App ID'], $archive->columns);
		$this->assertNull($archive->keyColumn);

		$source = new SheetReadPlan(sheetName: 'Applicaties', limit: 10, worksheet: $sheet, columns: [], keyColumn: 'App ID');
		$this->assertSame('App ID', $source->keyColumn);
	}//end testKeepsNameLimitAndKeyColumn()
}//end class
