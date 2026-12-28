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

use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Service\Cmdb\SheetReadPlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A plan keeps the sheet name, the limit and the key column it was given.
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
		$archive = new SheetReadPlan(sheetName: 'Archief', limit: 500);
		$this->assertSame('Archief', $archive->sheetName);
		$this->assertSame(500, $archive->limit);
		$this->assertNull($archive->keyColumn);

		$source = new SheetReadPlan(sheetName: 'Applicaties', limit: 10, keyColumn: 'App ID');
		$this->assertSame('App ID', $source->keyColumn);
	}//end testKeepsNameLimitAndKeyColumn()

	/**
	 * The plan keeps the columns it was given, none by default.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testKeepsTheColumnsToRead(): void {
		$this->assertSame([], (new SheetReadPlan(sheetName: 'Archief', limit: 5))->columns);
		$this->assertSame(['A' => 'App ID'], (new SheetReadPlan(sheetName: 'Applicaties', limit: 5, columns: ['A' => 'App ID']))->columns);
	}//end testKeepsTheColumnsToRead()

	/**
	 * A sheet may fill up to its limit; the row after that is refused with the sheet and the limit named.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testRefusesARowOnlyOnceTheLimitIsReached(): void {
		$plan = new SheetReadPlan(sheetName: 'Applicaties', limit: 3);
		$plan->assertRoomFor(count: 2);

		try {
			$plan->assertRoomFor(count: 3);
			$this->fail('The row after the limit must be refused');
		} catch (CmdbImportException $e) {
			$this->assertSame(CmdbImportException::TOO_MANY_ROWS, $e->getErrorCode());
			$this->assertSame(['sheet' => 'Applicaties', 'limit' => 3], $e->getDetails());
		}
	}//end testRefusesARowOnlyOnceTheLimitIsReached()
}//end class
