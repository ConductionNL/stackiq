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
 */

declare(strict_types=1);

namespace OCA\Stackiq\BackgroundJob;

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\ProbeRunner;
use OCA\Stackiq\Service\Environment\ProbeSchedule;
use OCP\AppFramework\Utility\ITimeFactory;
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
	 * @param ProbeSchedule   $schedule    Picks the due environments.
	 * @param ProbeRunner     $runner      Calls them and saves the results.
	 * @param LoggerInterface $logger      Logs a run that failed.
	 */
	public function __construct(
		ITimeFactory $timeFactory,
		private readonly ProbeSchedule $schedule,
		private readonly ProbeRunner $runner,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $timeFactory);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
	}//end __construct()

	/**
	 * Run the due probes.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	#[Override]
	protected function run($argument): void {
		$now = new DateTimeImmutable('@'.$this->time->getTime());
		try {
			$this->runner->run(environments: $this->schedule->due(now: $now), now: $now);
		} catch (Throwable $e) {
			$this->logger->warning('[EnvironmentProbeJob] Could not run the probes: '.$e->getMessage());
		}
	}//end run()
}//end class
