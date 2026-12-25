<?php

/**
 * Stackiq environment events job.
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

use OCA\Stackiq\Service\Environment\EnvironmentEventWriter;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the change events of one environment write, outside that write
 * (ADR-078, design.md D3). Tries three times, five minutes apart.
 *
 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
 */
class EnvironmentEventsJob extends QueuedJob {

	public const MAX_ATTEMPTS = 3;

	public const RETRY_DELAY = 300;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory           $time    The clock.
	 * @param EnvironmentEventWriter $writer  Writes the events.
	 * @param IJobList               $jobList To schedule a retry.
	 * @param LoggerInterface        $logger  The logger.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly EnvironmentEventWriter $writer,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Write the events named in the argument.
	 *
	 * @param mixed $argument {environment: uuid, client: ?uuid, events: list, attempt?: int}.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
	 */
	#[Override]
	protected function run($argument): void {
		if (is_array($argument) === false
			|| is_string($argument['environment'] ?? null) === false
			|| is_array($argument['events'] ?? null) === false
		) {
			return;
		}

		$client = null;
		if (is_string($argument['client'] ?? null) === true) {
			$client = $argument['client'];
		}

		try {
			$this->writer->write(
				environment: $argument['environment'],
				client: $client,
				events: array_values($argument['events'])
			);
		} catch (Throwable $e) {
			$attempt = (int) ($argument['attempt'] ?? 1);
			$context = ['environment' => $argument['environment'], 'attempt' => $attempt, 'error' => $e->getMessage()];
			if ($attempt >= self::MAX_ATTEMPTS) {
				$this->logger->critical('EnvironmentEventsJob: gave up writing the environment events', $context);
				return;
			}

			$this->logger->error('EnvironmentEventsJob: could not write the environment events; tried again later', $context);
			$argument['attempt'] = ($attempt + 1);
			$this->jobList->scheduleAfter(self::class, ($this->time->getTime() + self::RETRY_DELAY), $argument);
		}//end try
	}//end run()
}//end class
