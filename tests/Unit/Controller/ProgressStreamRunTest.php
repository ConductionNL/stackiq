<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\ProgressStreamRun;
use PHPUnit\Framework\TestCase;

/**
 * A progress stream starts with no progress sent and no polls made, and keeps
 * what the stream records on it.
 *
 * @spec openspec/specs/settings-admin-controller/spec.md
 */
class ProgressStreamRunTest extends TestCase {

	/**
	 * A new run holds its operation, no progress and no polls.
	 *
	 * @return void
	 */
	public function testANewRunHasSentNothingYet(): void {
		$run = new ProgressStreamRun(operationId: 'op-42');

		$this->assertSame('op-42', $run->operationId);
		$this->assertNull($run->lastProgress);
		$this->assertSame(0, $run->attempts);
	}//end testANewRunHasSentNothingYet()

	/**
	 * The stream records the last progress it sent and counts its polls.
	 *
	 * @return void
	 */
	public function testTheRunKeepsTheLastProgressAndCountsPolls(): void {
		$run = new ProgressStreamRun(operationId: 'op-42');
		$run->lastProgress = ['processed' => 3, 'total' => 10];
		$run->attempts++;
		$run->attempts++;

		$this->assertSame(['processed' => 3, 'total' => 10], $run->lastProgress);
		$this->assertSame(2, $run->attempts);
	}//end testTheRunKeepsTheLastProgressAndCountsPolls()

	/**
	 * The operation id cannot be changed once the stream started.
	 *
	 * @return void
	 */
	public function testTheOperationIdIsReadOnly(): void {
		$run = new ProgressStreamRun(operationId: 'op-42');

		$this->expectException(\Error::class);
		$run->operationId = 'other';
	}//end testTheOperationIdIsReadOnly()
}//end class
