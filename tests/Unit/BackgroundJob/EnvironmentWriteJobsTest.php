<?php

/**
 * Unit tests for the environment write jobs (events and availability days).
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use OCA\Stackiq\BackgroundJob\AvailabilityDayJob;
use OCA\Stackiq\BackgroundJob\EnvironmentEventsJob;
use OCA\Stackiq\Service\Environment\AvailabilityDayWriter;
use OCA\Stackiq\Service\Environment\EnvironmentEventWriter;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests that both jobs hand their argument to the writer, ignore bad arguments and retry a failed write a bounded number of times.
 */
#[CoversClass(\OCA\Stackiq\BackgroundJob\EnvironmentEventsJob::class)]
#[CoversClass(\OCA\Stackiq\BackgroundJob\AvailabilityDayJob::class)]
class EnvironmentWriteJobsTest extends TestCase {

	/**
	 * The job list.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList $jobList;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The clock.
	 *
	 * @var ITimeFactory&MockObject
	 */
	private ITimeFactory $time;

	/**
	 * Builds the shared doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->jobList = $this->createMock(IJobList::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->time    = $this->createMock(ITimeFactory::class);
		$this->time->method('getTime')->willReturn(1000);
	}//end setUp()

	/**
	 * Runs a job's protected run().
	 *
	 * @param QueuedJob $job      The job.
	 * @param mixed     $argument The argument.
	 *
	 * @return void
	 */
	private function runJob(QueuedJob $job, mixed $argument): void {
		(new \ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}//end runJob()

	/**
	 * The events job writes the events with the client.
	 *
	 * @return void
	 */
	public function testEventsJobWrites(): void {
		$writer = $this->createMock(EnvironmentEventWriter::class);
		$writer->expects($this->once())->method('write')->with('env-1', 'c-1', [['type' => 'deploy']])->willReturn(1);
		$job = new EnvironmentEventsJob(time: $this->time, writer: $writer, jobList: $this->jobList, logger: $this->logger);

		$this->runJob($job, ['environment' => 'env-1', 'client' => 'c-1', 'events' => ['a' => ['type' => 'deploy']]]);
	}//end testEventsJobWrites()

	/**
	 * The events job ignores an argument without environment or events, and writes without a client when none is a string.
	 *
	 * @return void
	 */
	public function testEventsJobIgnoresBadArguments(): void {
		$writer = $this->createMock(EnvironmentEventWriter::class);
		$writer->expects($this->once())->method('write')->with('env-1', null, [])->willReturn(0);
		$job = new EnvironmentEventsJob(time: $this->time, writer: $writer, jobList: $this->jobList, logger: $this->logger);

		$this->runJob($job, 'nope');
		$this->runJob($job, ['events' => []]);
		$this->runJob($job, ['environment' => 'env-1']);
		$this->runJob($job, ['environment' => 'env-1', 'client' => 5, 'events' => []]);
	}//end testEventsJobIgnoresBadArguments()

	/**
	 * A failed events write is queued again with the next attempt, and given up after the last.
	 *
	 * @return void
	 */
	public function testEventsJobRetriesThenGivesUp(): void {
		$writer = $this->createMock(EnvironmentEventWriter::class);
		$writer->method('write')->willThrowException(new \RuntimeException('down'));
		$this->jobList->expects($this->once())->method('scheduleAfter')->with(
			EnvironmentEventsJob::class,
			1000 + EnvironmentEventsJob::RETRY_DELAY,
			['environment' => 'env-1', 'events' => [], 'attempt' => 2]
		);
		$this->logger->expects($this->once())->method('error');
		$this->logger->expects($this->once())->method('critical');
		$job = new EnvironmentEventsJob(time: $this->time, writer: $writer, jobList: $this->jobList, logger: $this->logger);

		$this->runJob($job, ['environment' => 'env-1', 'events' => []]);
		$this->runJob($job, ['environment' => 'env-1', 'events' => [], 'attempt' => EnvironmentEventsJob::MAX_ATTEMPTS]);
	}//end testEventsJobRetriesThenGivesUp()

	/**
	 * The day job writes the closed day with the client.
	 *
	 * @return void
	 */
	public function testDayJobWrites(): void {
		$writer = $this->createMock(AvailabilityDayWriter::class);
		$writer->expects($this->once())->method('write')->with('env-1', 'c-1', ['date' => '2026-12-16'])->willReturn(true);
		$job = new AvailabilityDayJob(time: $this->time, writer: $writer, jobList: $this->jobList, logger: $this->logger);

		$this->runJob($job, ['environment' => 'env-1', 'client' => 'c-1', 'closed' => ['date' => '2026-12-16']]);
	}//end testDayJobWrites()

	/**
	 * The day job ignores an argument without environment or closed day.
	 *
	 * @return void
	 */
	public function testDayJobIgnoresBadArguments(): void {
		$writer = $this->createMock(AvailabilityDayWriter::class);
		$writer->expects($this->once())->method('write')->with('env-1', null, [])->willReturn(false);
		$job = new AvailabilityDayJob(time: $this->time, writer: $writer, jobList: $this->jobList, logger: $this->logger);

		$this->runJob($job, null);
		$this->runJob($job, ['closed' => []]);
		$this->runJob($job, ['environment' => 'env-1', 'closed' => 'x']);
		$this->runJob($job, ['environment' => 'env-1', 'closed' => []]);
	}//end testDayJobIgnoresBadArguments()

	/**
	 * A failed day write is queued again with the next attempt, and given up after the last.
	 *
	 * @return void
	 */
	public function testDayJobRetriesThenGivesUp(): void {
		$writer = $this->createMock(AvailabilityDayWriter::class);
		$writer->method('write')->willThrowException(new \RuntimeException('down'));
		$this->jobList->expects($this->once())->method('scheduleAfter')->with(
			AvailabilityDayJob::class,
			1000 + AvailabilityDayJob::RETRY_DELAY,
			['environment' => 'env-1', 'closed' => [], 'attempt' => 3]
		);
		$this->logger->expects($this->once())->method('error');
		$this->logger->expects($this->once())->method('critical');
		$job = new AvailabilityDayJob(time: $this->time, writer: $writer, jobList: $this->jobList, logger: $this->logger);

		$this->runJob($job, ['environment' => 'env-1', 'closed' => [], 'attempt' => 2]);
		$this->runJob($job, ['environment' => 'env-1', 'closed' => [], 'attempt' => 7]);
	}//end testDayJobRetriesThenGivesUp()

	/**
	 * The attempt that equals the maximum is the last one: it is logged as critical and not queued again.
	 *
	 * @return void
	 */
	public function testDayJobGivesUpAtExactlyTheMaximumAttempt(): void {
		$writer = $this->createMock(AvailabilityDayWriter::class);
		$writer->method('write')->willThrowException(new \RuntimeException('down'));
		$this->jobList->expects($this->never())->method('scheduleAfter');
		$this->logger->expects($this->once())->method('critical');
		$this->logger->expects($this->never())->method('error');
		$job = new AvailabilityDayJob(time: $this->time, writer: $writer, jobList: $this->jobList, logger: $this->logger);

		$this->runJob($job, ['environment' => 'env-1', 'closed' => [], 'attempt' => AvailabilityDayJob::MAX_ATTEMPTS]);
	}//end testDayJobGivesUpAtExactlyTheMaximumAttempt()
}//end class
