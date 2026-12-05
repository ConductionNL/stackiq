<?php

/**
 * The overdue count of the standards bulk update.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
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

namespace OCA\Stackiq\Controller;

use OCA\Stackiq\Service\StandardsOverdueRecord;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers the stored overdue count for the Data tab's bulk update card.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */
class StandardsOverdueController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string                 $appName The app name.
	 * @param IRequest               $request The request.
	 * @param StandardsOverdueRecord $record  The stored count.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly StandardsOverdueRecord $record,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The stored count, `overdue: null` before the first count.
	 *
	 * The method carries neither NoAdminRequired nor PublicPage, so Nextcloud's
	 * security middleware answers 403 to anyone who is not an admin.
	 *
	 * @return JSONResponse `{success, overdue}`.
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function show(): JSONResponse {
		return new JSONResponse(['success' => true, 'overdue' => $this->record->read()]);
	}//end show()
}//end class
