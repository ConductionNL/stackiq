<?php

/**
 * Stackiq availability roll-up job.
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

use DateTimeZone;
use OCA\Stackiq\Service\Environment\AvailabilityDayWriter;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Closes yesterday (and any earlier day) for workplace checks that got no
 * result since: a check that went quiet still gets its day written, and its
 * counters start over. A day with results on a later date is closed by the
 * listener instead. Runs hourly so the day is written soon after midnight UTC.
 *
 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
 */
class AvailabilityRollupJob extends TimedJob {

	/**
	 * Once an hour.
	 */
	public const INTERVAL_SECONDS = 3600;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory          $timeFactory The clock.
	 * @param AvailabilityDayWriter $writer      Writes the days.
	 * @param LoggerInterface       $logger      The logger.
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public function __construct(
		ITimeFactory $timeFactory,
		private readonly AvailabilityDayWriter $writer,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $timeFactory);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
	}//end __construct()

	/**
	 * Close the stale days; a failure is logged and the next run tries again.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	#[Override]
	protected function run($argument): void {
		$today = $this->time->getDateTime('now', new DateTimeZone('UTC'))->format('Y-m-d');
		try {
			$this->writer->closeStale(today: $today);
		} catch (Throwable $e) {
			$this->logger->warning('[AvailabilityRollupJob] Could not close the availability days: '.$e->getMessage());
		}
	}//end run()
}//end class
