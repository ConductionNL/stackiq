<?php

/**
 * Stackiq EnvironmentStaffGroupsJob
 *
 * @category  BackgroundJob
 * @package   OCA\Stackiq\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\BackgroundJob;

use OCA\Stackiq\Service\Environment\EnvironmentStaffAccess;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Hourly: keeps the staff groups in the authorization of the environment schemas.
 *
 * A register re-import writes the declared authorization (administrators
 * only) back; a setting written by an example set or occ does not pass
 * through the controller. This reconcile closes both gaps.
 *
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
 */
class EnvironmentStaffGroupsJob extends TimedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory           $time   The time factory.
	 * @param EnvironmentStaffAccess $staff  The staff groups.
	 * @param LoggerInterface        $logger The logger.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly EnvironmentStaffAccess $staff,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: 3600);
	}//end __construct()

	/**
	 * Write the staff groups into the schemas.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	protected function run($argument): void {
		try {
			$this->staff->apply();
		} catch (Throwable $e) {
			$this->logger->warning('EnvironmentStaffGroupsJob: could not apply the staff groups', ['error' => $e->getMessage()]);
		}
	}//end run()
}//end class
