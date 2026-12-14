<?php

/**
 * Module Standards Preview.
 *
 * The standards bulk sync as a dry run: it reads the same compliance claims
 * and modules and counts the modules whose standards differ as
 * `modulesUpdated`, but saves nothing. That count is the overdue count of
 * the Data tab's bulk update card (board SkSettingsData, Achterstallig).
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use Override;

/**
 * Counts what the standards bulk sync would change, saving nothing.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */
class ModuleStandardsPreview extends ModuleComplianceService {

	/**
	 * Save nothing: the bulk sync still counts the module as one it would update.
	 *
	 * @param object $moduleObject         The module object.
	 * @param array  $standaardversieUuids The standard versions its claims name.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
	 */
	#[Override]
	protected function updateModuleStandards(object $moduleObject, array $standaardversieUuids): void {
	}//end updateModuleStandards()
}//end class
