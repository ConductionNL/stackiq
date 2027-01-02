<?php

/**
 * Tests that the EOL background job runs the matcher on its interval and records the status.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/eol-feed-integration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use OCA\Stackiq\BackgroundJob\EolSyncJob;
use OCA\Stackiq\Kernel\Contracts\EolSyncServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The job is a thin shell around the sync service: it picks the interval and calls it.
 */
final class EolSyncJobTest extends TestCase {

	/**
	 * Build the job and run its protected run().
	 *
	 * @param EolSyncServiceInterface $service The sync service.
	 * @param LoggerInterface         $logger  The logger.
	 *
	 * @return EolSyncJob
	 */
	private function runJob(EolSyncServiceInterface $service, LoggerInterface $logger): EolSyncJob {
		$job = new EolSyncJob($this->createMock(ITimeFactory::class), $service, $logger);

		$method = new ReflectionMethod($job, 'run');
		$method->setAccessible(true);
		$method->invoke($job, null);

		return $job;
	}//end runJob()

	/**
	 * When the interval elapses the job runs the sync once and logs its status summary.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#scenario-the-scheduled-job-runs-the-match
	 *
	 * @return void
	 */
	public function testTheJobRunsTheSyncOnItsConfiguredInterval(): void {
		$status = ['available' => true, 'matched' => 4, 'skipped' => 2, 'lastRun' => '2026-12-19T10:00:00+00:00'];
		$service = $this->createMock(EolSyncServiceInterface::class);
		$service->method('getConfig')->willReturn(['intervalSeconds' => 3600]);
		$service->expects(self::once())->method('run')->willReturn($status);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('info')->with('[EolSyncJob] EOL sync run completed', $status);

		$job = $this->runJob(service: $service, logger: $logger);

		self::assertSame(3600, $job->getInterval());
	}//end testTheJobRunsTheSyncOnItsConfiguredInterval()

	/**
	 * A mistyped interval never schedules a tighter loop than five minutes.
	 *
	 * @return void
	 */
	public function testTheIntervalHasAFloorOfFiveMinutes(): void {
		$service = $this->createMock(EolSyncServiceInterface::class);
		$service->method('getConfig')->willReturn(['intervalSeconds' => 5]);
		$service->method('run')->willReturn([]);

		$job = $this->runJob(service: $service, logger: $this->createMock(LoggerInterface::class));

		self::assertSame(300, $job->getInterval());
	}//end testTheIntervalHasAFloorOfFiveMinutes()

	/**
	 * A sync that throws is logged and does not break the shared cron pass.
	 *
	 * @return void
	 */
	public function testAFailingSyncIsLoggedNotThrown(): void {
		$service = $this->createMock(EolSyncServiceInterface::class);
		$service->method('getConfig')->willReturn([]);
		$service->method('run')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error');

		$this->runJob(service: $service, logger: $logger);
	}//end testAFailingSyncIsLoggedNotThrown()
}//end class
