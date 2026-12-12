<?php

/**
 * Stackiq ApplyEnvironmentStaffGroups repair step
 *
 * @category  Repair
 * @package   OCA\Stackiq\Repair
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

namespace OCA\Stackiq\Repair;

use OCA\Stackiq\Service\Environment\EnvironmentStaffAccess;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Throwable;

/**
 * After the register import: writes the staff groups back into the environment schemas.
 *
 * The import writes the declared authorization (administrators only); the
 * staff groups of `environment_staff_groups` go back in here. It never throws.
 *
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
 */
class ApplyEnvironmentStaffGroups implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param EnvironmentStaffAccess $staff The staff groups.
	 */
	public function __construct(
		private readonly EnvironmentStaffAccess $staff,
	) {
	}//end __construct()

	/**
	 * Step name shown by `occ maintenance:repair`.
	 *
	 * @return string
	 */
	public function getName(): string {
		return 'Let the environment staff groups read and write client environments';
	}//end getName()

	/**
	 * Write the groups into the schemas.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	public function run(IOutput $output): void {
		try {
			$output->info(sprintf('ApplyEnvironmentStaffGroups: %d schema(s) rewritten.', $this->staff->apply()));
		} catch (Throwable $e) {
			$output->info('ApplyEnvironmentStaffGroups: nothing done: ' . $e->getMessage());
		}
	}//end run()
}//end class
