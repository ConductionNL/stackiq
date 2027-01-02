<?php

/**
 * Environment report send job.
 *
 * Daily TimedJob that sends this instance's version report to the operator when a
 * report URL and token are set (self-hosted clients). The sender decides whether to
 * send and never throws; this job is the scheduler shell.
 *
 * @category  BackgroundJob
 * @package   OCA\Stackiq\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-report-sender/specs/environment-report-sender/spec.md#requirement-a-self-hosted-instance-sends-its-versions-to-the-operator-req-ers-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\BackgroundJob;

use OCA\Stackiq\Service\Environment\EnvironmentReportSender;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;

/**
 * Sends the environment report once a day.
 *
 * @spec openspec/changes/environment-report-sender/specs/environment-report-sender/spec.md#requirement-a-self-hosted-instance-sends-its-versions-to-the-operator-req-ers-001
 */
class EnvironmentReportSendJob extends TimedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $timeFactory The clock.
	 * @param EnvironmentReportSender $sender Sends the report when configured.
	 */
	public function __construct(
		ITimeFactory $timeFactory,
		private readonly EnvironmentReportSender $sender,
	) {
		parent::__construct(time: $timeFactory);
		$this->setInterval(seconds: 86400);
		$this->setTimeSensitivity(sensitivity: self::TIME_INSENSITIVE);
	}//end __construct()

	/**
	 * Send the report.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/environment-report-sender/specs/environment-report-sender/spec.md#requirement-a-self-hosted-instance-sends-its-versions-to-the-operator-req-ers-001
	 */
	#[Override]
	protected function run($argument): void {
		$this->sender->send();
	}//end run()
}//end class
