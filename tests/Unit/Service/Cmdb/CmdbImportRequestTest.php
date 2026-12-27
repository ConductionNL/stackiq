<?php

/**
 * Unit tests for CmdbImportRequest.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use Error;
use OCA\Stackiq\Service\Cmdb\CmdbImportRequest;
use PHPUnit\Framework\TestCase;

/**
 * A CMDB import request keeps the file, the options and the start time it was built with, and cannot be changed.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
final class CmdbImportRequestTest extends TestCase {

	/**
	 * The request hands back exactly what it was built with.
	 *
	 * @return void
	 */
	public function testItKeepsThePathTheOptionsAndTheStartTime(): void {
		$options = ['dryRun' => true, 'profile' => 'itsm'];
		$request = new CmdbImportRequest(path: '/tmp/cmdb.xlsx', options: $options, startedAt: '2026-12-27T15:00:00+00:00');

		$this->assertSame(expected: '/tmp/cmdb.xlsx', actual: $request->path);
		$this->assertSame(expected: $options, actual: $request->options);
		$this->assertSame(expected: '2026-12-27T15:00:00+00:00', actual: $request->startedAt);
	}//end testItKeepsThePathTheOptionsAndTheStartTime()

	/**
	 * A request refuses a later change, so the run under the lock sees what was asked for.
	 *
	 * @return void
	 */
	public function testARequestCannotBeChangedAfterItIsBuilt(): void {
		$request = new CmdbImportRequest(path: '/tmp/cmdb.xlsx', options: [], startedAt: '2026-12-27T15:00:00+00:00');

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'readonly');
		$request->path = '/tmp/other.xlsx';
	}//end testARequestCannotBeChangedAfterItIsBuilt()
}//end class
