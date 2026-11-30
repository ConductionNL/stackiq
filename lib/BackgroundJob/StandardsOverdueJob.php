<?php

/**
 * Counts the overdue applications of the standards bulk update once a day.
 *
 * @category  BackgroundJob
 * @package   OCA\Stackiq\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */

declare(strict_types=1);

namespace OCA\Stackiq\BackgroundJob;

use DateTimeImmutable;
use OCA\Stackiq\Kernel\Contracts\ModuleComplianceServiceInterface;
use OCA\Stackiq\Service\StandardsOverdueRecord;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Runs the standards bulk sync as a dry run and keeps its overdue count.
 *
 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */
class StandardsOverdueJob extends TimedJob {

	/**
	 * Once a day.
	 */
	public const INTERVAL_SECONDS = 86400;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                     $timeFactory The clock.
	 * @param ModuleComplianceServiceInterface $compliance  The bulk sync.
	 * @param StandardsOverdueRecord           $record      Keeps the count.
	 * @param IAppManager                      $appManager  Whether OpenRegister is there.
	 * @param LoggerInterface                  $logger      The logger.
	 */
	public function __construct(
		ITimeFactory $timeFactory,
		private readonly ModuleComplianceServiceInterface $compliance,
		private readonly StandardsOverdueRecord $record,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $timeFactory);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
	}//end __construct()

	/**
	 * Count the overdue applications; a failure is logged and keeps the last count.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
	 */
	protected function run($argument): void {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			return;
		}

		try {
			$results = $this->compliance->bulkSyncModuleStandards(dryRun: true);
			$this->record->record(results: $results, dryRun: true, checkedAt: new DateTimeImmutable());
		} catch (\Throwable $e) {
			$this->logger->warning('[StandardsOverdueJob] Could not count the overdue applications: ' . $e->getMessage());
		}
	}//end run()
}//end class
