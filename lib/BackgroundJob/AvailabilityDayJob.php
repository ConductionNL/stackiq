<?php

/**
 * Stackiq availability day job.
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

use OCA\Stackiq\Service\Environment\AvailabilityDayWriter;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the availabilityDay of a day a workplace check closed, outside the
 * request that saved the check (EnvironmentAvailabilityListener). A failed
 * write is tried again later, at most three times.
 *
 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
 */
class AvailabilityDayJob extends QueuedJob {

	public const MAX_ATTEMPTS = 3;

	public const RETRY_DELAY = 300;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory          $time    The clock.
	 * @param AvailabilityDayWriter $writer  Writes the day.
	 * @param IJobList              $jobList To schedule a retry.
	 * @param LoggerInterface       $logger  The logger.
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly AvailabilityDayWriter $writer,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Write the day named in the argument.
	 *
	 * @param mixed $argument {environment: uuid, client: ?uuid, closed: {date, samples, failed, interval}, attempt?: int}.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	#[Override]
	protected function run($argument): void {
		if ($this->isDay(argument: $argument) === false) {
			return;
		}

		$client = null;
		if (is_string($argument['client'] ?? null) === true) {
			$client = $argument['client'];
		}

		try {
			$this->writer->write(environment: $argument['environment'], client: $client, closed: $argument['closed']);
		} catch (Throwable $e) {
			$this->retryLater(argument: $argument, error: $e);
		}
	}//end run()

	/**
	 * Whether the argument names an environment and a closed day.
	 *
	 * @param mixed $argument The job argument.
	 *
	 * @return bool True when it does.
	 */
	private function isDay(mixed $argument): bool {
		return is_array($argument) === true
			&& is_string($argument['environment'] ?? null) === true
			&& is_array($argument['closed'] ?? null) === true;
	}//end isDay()

	/**
	 * Log a failed write and schedule another attempt, or give up.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 * @param Throwable            $error    What the write threw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	private function retryLater(array $argument, Throwable $error): void {
		$attempt = (int) ($argument['attempt'] ?? 1);
		$context = ['environment' => $argument['environment'], 'attempt' => $attempt, 'error' => $error->getMessage()];
		if ($attempt >= self::MAX_ATTEMPTS) {
			$this->logger->critical('AvailabilityDayJob: gave up writing the availability day', $context);
			return;
		}

		$this->logger->error('AvailabilityDayJob: could not write the availability day; tried again later', $context);
		$argument['attempt'] = ($attempt + 1);
		$this->jobList->scheduleAfter(self::class, ($this->time->getTime() + self::RETRY_DELAY), $argument);
	}//end retryLater()
}//end class
