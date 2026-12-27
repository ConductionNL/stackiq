<?php

/**
 * Stackiq environment probe job.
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

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\ProbeRunner;
use OCA\Stackiq\Service\Environment\ProbeSchedule;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Every minute, calls the probes that are due and saves their results as the
 * environments' workplace checks (design D4).
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */
class EnvironmentProbeJob extends TimedJob {

	/**
	 * How often the job looks for due probes.
	 */
	public const INTERVAL_SECONDS = 60;

	/**
	 * Set the collaborators and the interval.
	 *
	 * @param ITimeFactory    $timeFactory The clock.
	 * @param LoggerInterface $logger      Logs a run that failed.
	 * @param ProbeSchedule   $schedule    Picks the due environments.
	 * @param ProbeRunner     $runner      Calls them and saves the results.
	 */
	public function __construct(
		ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
		private readonly ProbeSchedule $schedule,
		private readonly ProbeRunner $runner,
	) {
		parent::__construct(time: $timeFactory);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_SENSITIVE);
	}//end __construct()

	/**
	 * Run the due probes.
	 *
	 * @param mixed $argument The job argument, which this job does not use.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	#[Override]
	protected function run($argument): void {
		$this->runDue(now: new DateTimeImmutable('@'.$this->time->getTime()));
	}//end run()

	/**
	 * Probe the environments that are due at the given time; a failed run is logged and the next tick tries again.
	 *
	 * @param DateTimeImmutable $now The time of this run.
	 *
	 * @return void
	 */
	private function runDue(DateTimeImmutable $now): void {
		try {
			$due = $this->schedule->due(now: $now);
			$this->runner->run(environments: $due, now: $now);
		} catch (Throwable $e) {
			$this->logger->warning('[EnvironmentProbeJob] Could not run the probes: '.$e->getMessage());
		} finally {
			// Promises, closures and the HTTP client hold each other in cycles; collect them now so
			// the cron process's memory is back where it was when Nextcloud measures it after the job.
			gc_collect_cycles();
		}
	}//end runDue()
}//end class
