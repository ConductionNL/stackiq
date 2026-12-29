<?php

/**
 * Stackiq maintenance agreement job.
 *
 * @category  BackgroundJob
 * @package   OCA\Stackiq\BackgroundJob
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\BackgroundJob;

use OCA\Stackiq\Service\Environment\MaintenanceAgreementService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Opens a window's agreement ticket, or records the client's agreement on the
 * window, outside the write that asked for it (ADR-078, design D3). Tries
 * three times, five minutes apart.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
 */
class MaintenanceAgreementJob extends QueuedJob {

	public const OPEN = 'open';

	public const AGREED = 'agreed';

	public const MOVE = 'move';

	public const MAX_ATTEMPTS = 3;

	public const RETRY_DELAY = 300;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                $time    The clock.
	 * @param MaintenanceAgreementService $service Opens tickets and records agreements.
	 * @param IJobList                    $jobList To schedule a retry.
	 * @param LoggerInterface             $logger  The logger.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly MaintenanceAgreementService $service,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Open the ticket of the window in the argument.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return void
	 */
	private function open(array $argument): void {
		if (is_string($argument['window'] ?? null) === true) {
			$this->service->openTicket(windowUuid: $argument['window']);
		}
	}//end open()

	/**
	 * Record the agreement on the request in the argument.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return void
	 */
	private function agreed(array $argument): void {
		if (is_string($argument['request'] ?? null) === false) {
			return;
		}

		$message = (array) ($argument['message'] ?? []);
		$this->service->recordAgreement(requestUuid: $argument['request'], message: $message);
	}//end agreed()

	/**
	 * Record the client's ask to move on the ticket in the argument.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return void
	 */
	private function move(array $argument): void {
		if (is_string($argument['ticket'] ?? null) === true) {
			$this->service->recordMoveRequest(ticketUuid: $argument['ticket']);
		}
	}//end move()

	/**
	 * Queue the argument again five minutes later, or give up after the last attempt.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 * @param Throwable            $error    What went wrong.
	 *
	 * @return void
	 */
	private function retry(array $argument, Throwable $error): void {
		$attempt = (int) ($argument['attempt'] ?? 1);
		$context = ['kind' => ($argument['kind'] ?? null), 'attempt' => $attempt, 'error' => $error->getMessage()];
		if ($attempt >= self::MAX_ATTEMPTS) {
			$this->logger->critical('MaintenanceAgreementJob: gave up', $context);
			return;
		}

		$this->logger->error('MaintenanceAgreementJob: failed; tried again later', $context);
		$argument['attempt'] = ($attempt + 1);
		$this->jobList->scheduleAfter(self::class, ($this->time->getTime() + self::RETRY_DELAY), $argument);
	}//end retry()

	/**
	 * Run the step named in the argument.
	 *
	 * @param mixed $argument {kind: open, window: uuid} or {kind: agreed, request: uuid, message: array} or {kind: move, ticket: uuid}, plus attempt.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
	 */
	#[Override]
	protected function run($argument): void {
		if (is_array($argument) === false) {
			return;
		}

		try {
			match ($argument['kind'] ?? null) {
				self::OPEN => $this->open(argument: $argument),
				self::AGREED => $this->agreed(argument: $argument),
				self::MOVE => $this->move(argument: $argument),
				default => null,
			};
		} catch (Throwable $e) {
			$this->retry(argument: $argument, error: $e);
		}
	}//end run()
}//end class
