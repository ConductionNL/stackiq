<?php

/**
 * Unit tests for AvailabilityRollupJob
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use DateTime;
use DateTimeZone;
use OCA\Stackiq\BackgroundJob\AvailabilityRollupJob;
use OCA\Stackiq\Service\Environment\AvailabilityDayWriter;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The hourly job closes availability days that are still open before today (UTC).
 *
 * @covers \OCA\Stackiq\BackgroundJob\AvailabilityRollupJob
 */
final class AvailabilityRollupJobTest extends TestCase {

	/**
	 * Run the job's protected run() at a fixed time.
	 *
	 * @param AvailabilityDayWriter $writer The day writer.
	 * @param LoggerInterface       $logger The logger.
	 *
	 * @return AvailabilityRollupJob The job.
	 */
	private function runJob(AvailabilityDayWriter $writer, LoggerInterface $logger): AvailabilityRollupJob {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-18 23:30:00', new DateTimeZone('UTC')));
		$job = new AvailabilityRollupJob($time, $writer, $logger);

		$method = new ReflectionMethod($job, 'run');
		$method->setAccessible(true);
		$method->invoke($job, null);

		return $job;
	}//end runJob()

	/**
	 * It runs hourly and closes the stale days as of today's UTC date.
	 *
	 * @return void
	 */
	public function testItClosesStaleDaysAsOfTodayHourly(): void {
		$writer = $this->createMock(AvailabilityDayWriter::class);
		$writer->expects(self::once())->method('closeStale')->with(today: '2026-12-18')->willReturn(2);

		$job = $this->runJob($writer, $this->createMock(LoggerInterface::class));

		self::assertSame(3600, $job->getInterval());
	}//end testItClosesStaleDaysAsOfTodayHourly()

	/**
	 * A failure is logged as a warning, never thrown.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedNotThrown(): void {
		$writer = $this->createMock(AvailabilityDayWriter::class);
		$writer->method('closeStale')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(self::stringContains('db down'));

		$this->runJob($writer, $logger);
	}//end testAFailureIsLoggedNotThrown()
}//end class
