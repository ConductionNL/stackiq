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
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A plan keeps the sheet name, the limit and the key column it was given.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
#[CoversClass(SheetReadPlan::class)]
#[UsesClass(CmdbImportException::class)]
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
	 * A sheet below its row limit has room for another row.
	 *
	 * @return void
	 */
	public function testRoomBelowTheLimitPassesSilently(): void {
		$plan = new SheetReadPlan(sheetName: 'Applicaties', limit: 2);

		$plan->assertRoom(count: 0);
		$plan->assertRoom(count: 1);

		$this->addToAssertionCount(count: 1);
	}//end testRoomBelowTheLimitPassesSilently()

	/**
	 * A sheet at its row limit refuses another row, naming the sheet and the limit.
	 *
	 * @return void
	 */
	public function testAFullSheetRefusesAnotherRow(): void {
		$plan = new SheetReadPlan(sheetName: 'Applicaties', limit: 2);

		try {
			$plan->assertRoom(count: 2);
			$this->fail(message: 'A full sheet must refuse another row.');
		} catch (CmdbImportException $exception) {
			$this->assertSame(expected: CmdbImportException::TOO_MANY_ROWS, actual: $exception->getErrorCode());
			$this->assertSame(expected: ['sheet' => 'Applicaties', 'limit' => 2], actual: $exception->getDetails());
		}
	}//end testAFullSheetRefusesAnotherRow()
}//end class
