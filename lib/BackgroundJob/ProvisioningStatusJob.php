<?php

/**
 * Stackiq provisioning status job.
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
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
 */

declare(strict_types=1);

namespace OCA\Stackiq\BackgroundJob;

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\ProvisioningStatusRun;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Every five minutes, moves each waiting provisioning request on from the portal reading the status flow stored.
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
 */
class ProvisioningStatusJob extends TimedJob {

	/**
	 * How often the job runs, the same as the status flow.
	 */
	public const INTERVAL_SECONDS = 300;

	/**
	 * Set the collaborators and the interval.
	 *
	 * @param ITimeFactory          $timeFactory The clock.
	 * @param LoggerInterface       $logger      Logs a pass that failed.
	 * @param ProvisioningStatusRun $statusRun   Moves the waiting requests on.
	 */
	public function __construct(
		ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
		private readonly ProvisioningStatusRun $statusRun,
	) {
		parent::__construct(time: $timeFactory);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		// Like the environment probe: a request waiting on readiness should not sit out a maintenance window.
		$this->setTimeSensitivity(sensitivity: IJob::TIME_SENSITIVE);
	}//end __construct()

	/**
	 * Run one pass; a failed pass is logged and the next run tries again.
	 *
	 * @param mixed $argument The job argument, which this job does not use.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	#[Override]
	protected function run($argument): void {
		$this->pass(now: new DateTimeImmutable('@'.$this->time->getTime()));
	}//end run()

	/**
	 * One status pass at the given time; a failure is logged so the next run tries again.
	 *
	 * @param DateTimeImmutable $now The time of the pass.
	 *
	 * @return void
	 */
	private function pass(DateTimeImmutable $now): void {
		try {
			$this->statusRun->run(now: $now);
		} catch (Throwable $e) {
			$this->logger->warning('[ProvisioningStatusJob] Could not move the provisioning requests: '.$e->getMessage());
		}
	}//end pass()
}//end class
