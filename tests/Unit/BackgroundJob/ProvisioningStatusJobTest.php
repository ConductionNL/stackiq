<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use DateTimeImmutable;
use OCA\Stackiq\BackgroundJob\ProvisioningStatusJob;
use OCA\Stackiq\Service\Environment\ProvisioningStatusRun;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Every five minutes the job runs one status pass at the clock time, and a failure is logged, not thrown.
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
 */
#[CoversClass(\OCA\Stackiq\BackgroundJob\ProvisioningStatusJob::class)]
final class ProvisioningStatusJobTest extends TestCase {

	private function invoke(ProvisioningStatusRun $statusRun, LoggerInterface $logger): void {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1798286400);
		$job    = new ProvisioningStatusJob(timeFactory: $time, logger: $logger, statusRun: $statusRun);
		$method = new ReflectionMethod($job, 'run');
		$method->setAccessible(true);
		$method->invoke($job, null);
	}//end invoke()

	public function testItRunsOnePassAtTheClockTime(): void {
		$statusRun = $this->createMock(ProvisioningStatusRun::class);
		$statusRun->expects(self::once())->method('run')->with(self::callback(static fn (DateTimeImmutable $now): bool => $now->getTimestamp() === 1798286400))->willReturn([]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');

		$this->invoke(statusRun: $statusRun, logger: $logger);
	}//end testItRunsOnePassAtTheClockTime()

	public function testAFailedPassIsLoggedAndNotThrown(): void {
		$statusRun = $this->createMock(ProvisioningStatusRun::class);
		$statusRun->method('run')->willThrowException(new RuntimeException('register missing'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(self::stringContains('register missing'));

		$this->invoke(statusRun: $statusRun, logger: $logger);
	}//end testAFailedPassIsLoggedAndNotThrown()

	public function testItRunsEveryFiveMinutes(): void {
		self::assertSame(300, ProvisioningStatusJob::INTERVAL_SECONDS);
	}//end testItRunsEveryFiveMinutes()
}//end class
