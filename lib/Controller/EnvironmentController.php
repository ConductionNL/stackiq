<?php

/**
 * Stackiq EnvironmentController
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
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

namespace OCA\Stackiq\Controller;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Service\Environment\EnvironmentService;
use OCA\Stackiq\Service\Environment\EnvironmentStaffAccess;
use OCA\Stackiq\Settings\StackiqAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Staff endpoints on client environments: the summary launchpad reads, the release plan, the report token, and the staff-group setting.
 *
 * Every staff endpoint checks the staff groups before it reads anything.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-c-only-staff-read-the-summary
 */
class EnvironmentController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest               $request      The request.
	 * @param EnvironmentService     $environments The environment actions.
	 * @param EnvironmentStaffAccess $staff        The staff groups.
	 * @param IUserSession           $userSession  The user session.
	 */
	public function __construct(
		IRequest $request,
		private readonly EnvironmentService $environments,
		private readonly EnvironmentStaffAccess $staff,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The summary of every client environment (launchpad's Conduction dashboard).
	 *
	 * @return JSONResponse 403 for anyone outside the staff groups.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	#[NoAdminRequired]
	public function summary(): JSONResponse {
		if ($this->staff->isStaff(user: $this->userSession->getUser()) === false) {
			return self::forbidden();
		}

		return new JSONResponse($this->environments->summary(now: new DateTimeImmutable()));
	}//end summary()

	/**
	 * The release plan of one release.
	 *
	 * @param string $release The release, for example 2026.12.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	#[NoAdminRequired]
	public function releasePlan(string $release): JSONResponse {
		if ($this->staff->isStaff(user: $this->userSession->getUser()) === false) {
			return self::forbidden();
		}

		return new JSONResponse($this->environments->releasePlan(release: trim($release)));
	}//end releasePlan()

	/**
	 * Plan one release for several environments in one action.
	 *
	 * @return JSONResponse 201 with the windows created, 400 for an incomplete plan.
	 *
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	#[NoAdminRequired]
	public function planRelease(): JSONResponse {
		if ($this->staff->isStaff(user: $this->userSession->getUser()) === false) {
			return self::forbidden();
		}

		try {
			$result = $this->environments->planRelease(plan: $this->request->getParams());
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['status' => 'invalid', 'message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($result, Http::STATUS_CREATED);
	}//end planRelease()

	/**
	 * Issue the report token of one environment. Shown once; any earlier token stops working.
	 *
	 * @param string $id The environment id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	#[NoAdminRequired]
	public function issueReportToken(string $id): JSONResponse {
		if ($this->staff->isStaff(user: $this->userSession->getUser()) === false) {
			return self::forbidden();
		}

		$token = $this->environments->issueReportToken(environmentId: $id);
		if ($token === null) {
			return new JSONResponse(['status' => 'not_found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['token' => $token, 'endpoint' => '/index.php/apps/stackiq/api/environments/report'], Http::STATUS_CREATED);
	}//end issueReportToken()

	/**
	 * The staff groups.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	#[AuthorizedAdminSetting(settings: StackiqAdmin::class)]
	public function staffGroups(): JSONResponse {
		return new JSONResponse(['groups' => $this->staff->groups()]);
	}//end staffGroups()

	/**
	 * Set the staff groups. An empty list means administrators only.
	 *
	 * @param array<int, mixed> $groups The group ids.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	#[AuthorizedAdminSetting(settings: StackiqAdmin::class)]
	public function saveStaffGroups(array $groups=[]): JSONResponse {
		return new JSONResponse($this->staff->setGroups(groups: $groups));
	}//end saveStaffGroups()

	/**
	 * The answer for anyone outside the staff groups.
	 *
	 * @return JSONResponse
	 */
	private static function forbidden(): JSONResponse {
		return new JSONResponse(['status' => 'forbidden', 'message' => 'Only staff read client environments.'], Http::STATUS_FORBIDDEN);
	}//end forbidden()
}//end class
