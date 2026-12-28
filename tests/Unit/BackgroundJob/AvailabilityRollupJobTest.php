<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use DateTime;
use OCA\Stackiq\BackgroundJob\AvailabilityRollupJob;
use OCA\Stackiq\Service\Environment\AvailabilityDayWriter;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The hourly job closes the stale availability days and survives a failure.
 */
#[CoversClass(\OCA\Stackiq\BackgroundJob\AvailabilityRollupJob::class)]
final class AvailabilityRollupJobTest extends TestCase {

	/**
	 * Build the job over a fixed clock and invoke its protected run().
	 *
	 * @param AvailabilityDayWriter $writer The day writer.
	 * @param LoggerInterface       $logger The logger.
	 *
	 * @return AvailabilityRollupJob
	 */
	private function runJob(AvailabilityDayWriter $writer, LoggerInterface $logger): AvailabilityRollupJob {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-18 03:00:00'));
		$job = new AvailabilityRollupJob($time, $writer, $logger);

		$method = new ReflectionMethod($job, 'run');
		$method->setAccessible(true);
		$method->invoke($job, null);

		return $job;
	}//end runJob()

	/**
	 * It closes the days before today (UTC).
	 *
	 * @return void
	 */
	public function testItClosesTheStaleDaysBeforeToday(): void {
		$writer = $this->createMock(AvailabilityDayWriter::class);
		$writer->expects(self::once())->method('closeStale')->with(today: '2026-12-18');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');

		$job = $this->runJob($writer, $logger);

		self::assertSame(AvailabilityRollupJob::INTERVAL_SECONDS, $job->getInterval());
	}//end testItClosesTheStaleDaysBeforeToday()

	/**
	 * A failure is logged and does not escape the job.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedNotThrown(): void {
		$writer = $this->createMock(AvailabilityDayWriter::class);
		$writer->method('closeStale')->willThrowException(new RuntimeException('boom'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(self::stringContains('boom'));

		$this->runJob($writer, $logger);
	}//end testAFailureIsLoggedNotThrown()
}//end class
