<?php

/**
 * ArchiMate round-trip check: the last check.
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
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use OCA\Stackiq\Service\ArchiMate\LastRoundTripCheck;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers the report of the last round-trip check for the Data tab's ArchiMate card.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */
class ArchiMateRoundTripController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string             $appName   The app name.
	 * @param IRequest           $request   The request.
	 * @param LastRoundTripCheck $lastCheck The stored last check.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly LastRoundTripCheck $lastCheck,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The report of the last round-trip check, or `last: null` when none has run.
	 *
	 * The method carries neither NoAdminRequired nor PublicPage, so Nextcloud's
	 * security middleware answers 403 to anyone who is not an admin before it runs.
	 *
	 * @return JSONResponse `{success, last}`.
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function last(): JSONResponse {
		return new JSONResponse(['success' => true, 'last' => $this->lastCheck->read()]);
	}//end last()
}//end class
