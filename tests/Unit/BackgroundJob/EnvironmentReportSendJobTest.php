<?php

/**
 * Tests for EnvironmentReportSendJob.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-report-sender/specs/environment-report-sender/spec.md#requirement-a-self-hosted-instance-sends-its-versions-to-the-operator-req-ers-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use OCA\Stackiq\BackgroundJob\EnvironmentReportSendJob;
use OCA\Stackiq\Service\Environment\EnvironmentReportSender;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class EnvironmentReportSendJobTest extends TestCase {

	public function testTheJobRunsDailyAndSendsTheReport(): void {
		$sender = $this->createMock(EnvironmentReportSender::class);
		$sender->expects($this->once())->method('send')->willReturn(true);

		$job = new EnvironmentReportSendJob($this->createMock(ITimeFactory::class), $sender);
		$this->assertSame(86400, $job->getInterval());

		$run = new ReflectionMethod($job, 'run');
		$run->invoke($job, null);
	}//end testTheJobRunsDailyAndSendsTheReport()
}//end class
