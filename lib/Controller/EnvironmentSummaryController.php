<?php

/**
 * Stackiq environment summary controller.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use DateTimeImmutable;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Service\Environment\EnvironmentStaffGroups;
use OCA\Stackiq\Service\Environment\EnvironmentSummaryService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use stdClass;
use Throwable;

/**
 * The staff summary of all client environments, for launchpad. Only members of
 * the environment staff groups (administrators when none are set) read it, and
 * that is checked before anything is read.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-c-only-staff-read-the-summary
 */
class EnvironmentSummaryController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                  $request  The request.
	 * @param IUserSession              $session  The user session.
	 * @param IGroupManager             $groups   The group manager.
	 * @param EnvironmentStaffGroups    $staff    The staff groups setting.
	 * @param EnvironmentSummaryService $summary  The summary.
	 * @param LoggerInterface           $logger   The logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $session,
		private readonly IGroupManager $groups,
		private readonly EnvironmentStaffGroups $staff,
		private readonly EnvironmentSummaryService $summary,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The summary: active environments, 30-day availability, release plans, installations
	 * per day, clients and the windows of the next 7 days.
	 *
	 * @return JSONResponse The summary, 403 outside the staff groups, 500 when it could not be read.
	 *
	 * @auth staff group check on environment_staff_groups (administrators when empty) before any read.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	#[NoAdminRequired]
	public function summary(): JSONResponse {
		if ($this->isStaff() === false) {
			return new JSONResponse(['error' => 'Only environment staff may read the summary'], Http::STATUS_FORBIDDEN);
		}

		try {
			$summary = $this->summary->summary(now: new DateTimeImmutable('now'));
		} catch (Throwable $e) {
			$this->logger->error('EnvironmentSummaryController: could not read the summary', ['error' => $e->getMessage()]);
			return new JSONResponse(['error' => 'The summary could not be read'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		// An empty count per kind is still an object in JSON, never a list.
		if (($summary['environments']['byKind'] ?? null) === []) {
			$summary['environments']['byKind'] = new stdClass();
		}

		return new JSONResponse($summary);
	}//end summary()

	/**
	 * Whether the signed-in user is an administrator or in one of the staff groups.
	 *
	 * @return boolean
	 */
	private function isStaff(): bool {
		$user = $this->session->getUser();
		if ($user === null) {
			return false;
		}

		$uid = $user->getUID();
		if ($this->groups->isAdmin($uid) === true) {
			return true;
		}

		return $this->isInStaffGroup(uid: $uid);
	}//end isStaff()

	/**
	 * Whether the user belongs to one of the staff groups.
	 *
	 * @param string $uid The user id
	 *
	 * @return bool True when the user is in a staff group
	 */
	private function isInStaffGroup(string $uid): bool {
		foreach ($this->staff->groups() as $group) {
			if ($this->groups->isInGroup($uid, $group) === true) {
				return true;
			}
		}

		return false;
	}//end isInStaffGroup()
}//end class
