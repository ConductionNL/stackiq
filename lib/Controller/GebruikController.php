<?php

/**
 * View Controller for Stackiq
 *
 * Handles HTTP requests for view-related operations including querying views
 * with enrichment options for products and usage data.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Stackiq\Controller;

use Exception;
use OCA\Stackiq\Kernel\Contracts\GebruikServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Controller for handling gebruik-related API operations.
 *
 * Answers the connections of the usages an organisation owns or takes part in.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/vendor-visibility-rbac/tasks.md#task-2
 */
class GebruikController extends Controller {
	/**
	 * Constructor for GebruikController.
	 *
	 * @param string $appName The app name
	 * @param IRequest $request The request object
	 * @param IUserSession $userSession The user session service
	 * @param IGroupManager $groupManager The group manager service
	 * @param IConfig $config The configuration service
	 * @param GebruikServiceInterface $gebruikService The gebruik service
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly IConfig $config,
		private readonly GebruikServiceInterface $gebruikService,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The connections of the usages the caller's organisation owns or takes
	 * part in, each with the organisations it is shared with.
	 *
	 * Answers the Connections page's "Shared with" column and the
	 * participant's own list of shared connections: OpenRegister cannot
	 * express "a participant of a usage that lists this connection" as a
	 * read rule on the connection schema.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse `{connections: {<uuid>: {sharedWith, usages}}}`, 401 without a session,
	 *                      403 without a gebruik role or an organisation.
	 *
	 * @spec openspec/changes/archive/2026-11-24-shared-usage-visible-to-participants/specs/deelnames-gebruik/spec.md#requirement-the-connections-list-says-with-whom-a-connection-is-shared-req-dlg-011
	 */
	public function getSharedConnections(): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$orgUuid = $this->organisationOf(user: $user);
		if ($this->mayReadSharedConnections(user: $user, orgUuid: $orgUuid) === false) {
			return new JSONResponse(['message' => 'Not allowed'], Http::STATUS_FORBIDDEN);
		}

		try {
			return new JSONResponse(['connections' => $this->gebruikService->getSharedConnections(orgUuid: $orgUuid)]);
		} catch (Exception $e) {
			return new JSONResponse(['error' => $e->getMessage()], statusCode: 500);
		}
	}//end getSharedConnections()

	/**
	 * Whether the user may read shared connections: a gebruik group member with an organisation.
	 *
	 * @param \OCP\IUser $user    The signed-in user
	 * @param string      $orgUuid The user's organisation uuid, empty when none
	 *
	 * @return bool True when the user may read them
	 */
	private function mayReadSharedConnections(\OCP\IUser $user, string $orgUuid): bool {
		$groups = $this->groupNamesOf(user: $user);
		return array_intersect(['gebruik-beheerder', 'gebruik-raadpleger'], $groups) !== [] && $orgUuid !== '';
	}//end mayReadSharedConnections()

	/**
	 * The ids of the groups the user is a member of.
	 *
	 * @param \OCP\IUser $user The authenticated user.
	 *
	 * @return array<int,string>
	 */
	private function groupNamesOf(\OCP\IUser $user): array {
		$groups = $this->groupManager->getUserGroups(user: $user);
		return array_map(
			function (IGroup $group) {
				return $group->getGID();
			},
			$groups
		);

	}//end groupNamesOf()

	/**
	 * The organisation UUID stored on the user's account ('' when unset).
	 *
	 * @param \OCP\IUser $user The authenticated user.
	 *
	 * @return string
	 */
	private function organisationOf(\OCP\IUser $user): string {
		return (string)$this->config->getUserValue(
			userId: $user->getUID(),
			appName: 'core',
			key: 'organisation'
		);

	}//end organisationOf()
}//end class
