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
 * @spec openspec/changes/admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use OCA\Stackiq\Service\ArchiMate\LastRoundTripCheck;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Answers the report of the last round-trip check for the Data tab's ArchiMate card.
 *
 * @spec openspec/changes/admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */
class ArchiMateRoundTripController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string             $appName      The app name.
	 * @param IRequest           $request      The request.
	 * @param LastRoundTripCheck $lastCheck    The stored last check.
	 * @param IUserSession       $userSession  The signed-in user.
	 * @param IGroupManager      $groupManager Whether that user is an admin.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly LastRoundTripCheck $lastCheck,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The report of the last round-trip check, or `last: null` when none has run.
	 *
	 * @return JSONResponse `{success, last}`, or 401/403.
	 *
	 * @spec openspec/changes/admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only, and the method checks again.
	 */
	public function last(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->groupManager->isAdmin($user->getUID()) === false) {
			return new JSONResponse(['message' => 'Admin privileges required'], Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse(['success' => true, 'last' => $this->lastCheck->read()]);
	}//end last()
}//end class
