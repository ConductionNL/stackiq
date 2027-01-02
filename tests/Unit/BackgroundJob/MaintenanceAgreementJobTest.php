<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use OCA\Stackiq\BackgroundJob\MaintenanceAgreementJob;
use OCA\Stackiq\Service\Environment\MaintenanceAgreementService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The job hands each step to the service and retries a failure, three times at most.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
 */
final class MaintenanceAgreementJobTest extends TestCase {

	private function invokeRun(MaintenanceAgreementJob $job, array $argument): void {
		$method = new ReflectionMethod($job, 'run');
		$method->invoke($job, $argument);
	}

	private function job(MaintenanceAgreementService $service, IJobList $jobs): MaintenanceAgreementJob {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1000);
		return new MaintenanceAgreementJob($time, $service, $jobs, $this->createMock(LoggerInterface::class));
	}

	public function testOpenHandsTheWindowToTheService(): void {
		$service = $this->createMock(MaintenanceAgreementService::class);
		$service->expects(self::once())->method('openTicket')->with('window-1');
		$service->expects(self::never())->method('recordAgreement');

		$this->invokeRun($this->job($service, $this->createMock(IJobList::class)), ['kind' => 'open', 'window' => 'window-1']);
	}

	public function testAgreedHandsTheRequestAndMessageToTheService(): void {
		$service = $this->createMock(MaintenanceAgreementService::class);
		$service->expects(self::once())->method('recordAgreement')->with('ticket-1', ['occurredAt' => 'x']);

		$this->invokeRun($this->job($service, $this->createMock(IJobList::class)), ['kind' => 'agreed', 'request' => 'ticket-1', 'message' => ['occurredAt' => 'x']]);
	}

	public function testMoveHandsTheTicketToTheService(): void {
		$service = $this->createMock(MaintenanceAgreementService::class);
		$service->expects(self::once())->method('recordMoveRequest')->with('ticket-2');
		$service->expects(self::never())->method('recordAgreement');

		$this->invokeRun($this->job($service, $this->createMock(IJobList::class)), ['kind' => 'move', 'ticket' => 'ticket-2']);
	}

	public function testAFailureIsTriedAgainFiveMinutesLater(): void {
		$service = $this->createMock(MaintenanceAgreementService::class);
		$service->method('openTicket')->willThrowException(new RuntimeException('pipelinq not ready'));
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects(self::once())->method('scheduleAfter')->with(MaintenanceAgreementJob::class, 1300, ['kind' => 'open', 'window' => 'window-1', 'attempt' => 2]);

		$this->invokeRun($this->job($service, $jobs), ['kind' => 'open', 'window' => 'window-1']);
	}

	public function testTheThirdFailureGivesUp(): void {
		$service = $this->createMock(MaintenanceAgreementService::class);
		$service->method('openTicket')->willThrowException(new RuntimeException('pipelinq not ready'));
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects(self::never())->method('scheduleAfter');

		$this->invokeRun($this->job($service, $jobs), ['kind' => 'open', 'window' => 'window-1', 'attempt' => 3]);
	}
}
