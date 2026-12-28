<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use OCA\Stackiq\BackgroundJob\EnvironmentProbeJob;
use OCA\Stackiq\Service\Environment\ProbeRunner;
use OCA\Stackiq\Service\Environment\ProbeSchedule;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Every minute the job hands the due environments to the runner, and a failure is logged, not thrown.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */
#[CoversClass(\OCA\Stackiq\BackgroundJob\EnvironmentProbeJob::class)]
final class EnvironmentProbeJobTest extends TestCase {

	private function job(ProbeSchedule $schedule, ProbeRunner $runner, LoggerInterface $logger): EnvironmentProbeJob {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1797600000);

		return new EnvironmentProbeJob(timeFactory: $time, logger: $logger, schedule: $schedule, runner: $runner);
	}//end job()

	private function invoke(EnvironmentProbeJob $job): void {
		$method = new ReflectionMethod($job, 'run');
		$method->setAccessible(true);
		$method->invoke($job, null);
	}//end invoke()

	public function testItRunsTheDueEnvironmentsAtTheClockTime(): void {
		$due      = [['uuid' => 'env-1']];
		$schedule = $this->createMock(ProbeSchedule::class);
		$schedule->expects(self::once())->method('due')->willReturn($due);
		$runner = $this->createMock(ProbeRunner::class);
		$runner->expects(self::once())->method('run')->with($due, self::callback(static fn (DateTimeImmutable $now): bool => $now->getTimestamp() === 1797600000))->willReturn([]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');

		$this->invoke(job: $this->job(schedule: $schedule, runner: $runner, logger: $logger));
	}//end testItRunsTheDueEnvironmentsAtTheClockTime()

	public function testAFailedRunIsLoggedAndNotThrown(): void {
		$schedule = $this->createMock(ProbeSchedule::class);
		$schedule->method('due')->willThrowException(new RuntimeException('register missing'));
		$runner = $this->createMock(ProbeRunner::class);
		$runner->expects(self::never())->method('run');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(self::stringContains('register missing'));

		$this->invoke(job: $this->job(schedule: $schedule, runner: $runner, logger: $logger));
	}//end testAFailedRunIsLoggedAndNotThrown()
}//end class
