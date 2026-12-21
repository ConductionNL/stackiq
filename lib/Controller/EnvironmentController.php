<?php

/**
 * Stackiq environment controller.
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

use InvalidArgumentException;
use OCA\Stackiq\Kernel\AppIdentity;
use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\EnvironmentHealthService;
use OCA\Stackiq\Service\Environment\EnvironmentStaffGroups;
use OCA\Stackiq\Service\Environment\ReleasePlanService;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Admin-only: which Nextcloud groups may see and edit client environments.
 * No NoAdminRequired attribute, so Nextcloud refuses every non-administrator.
 *
 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
 */
class EnvironmentController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest               $request The request.
	 * @param EnvironmentStaffGroups $staff   The setting.
	 * @param LoggerInterface        $logger  The logger.
	 * @param ReleasePlanService     $plans   The release plans.
	 * @param EnvironmentHealthService $health The environment health.
	 */
	public function __construct(
		IRequest $request,
		private readonly EnvironmentStaffGroups $staff,
		private readonly LoggerInterface $logger,
		private readonly ReleasePlanService $plans,
		private readonly EnvironmentHealthService $health,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The configured staff groups.
	 *
	 * @return JSONResponse {groups: list<string>, administratorsOnly: bool}
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 *
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	public function getStaffGroups(): JSONResponse {
		$groups = $this->staff->groups();
		return new JSONResponse(['groups' => $groups, 'administratorsOnly' => ($groups === [])]);
	}//end getStaffGroups()

	/**
	 * Save the staff groups and apply them to the environment schemas.
	 *
	 * @param mixed $groups The group ids; an empty list means administrators only.
	 *
	 * @return JSONResponse The saved groups, 400 for an invalid list, 500 when it could not be applied.
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 *
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	public function setStaffGroups(mixed $groups=null): JSONResponse {
		try {
			$saved = $this->staff->save(groups: $groups);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			$this->logger->error('EnvironmentController: could not save the staff groups', ['error' => $e->getMessage()]);
			return new JSONResponse(['error' => 'The staff groups could not be saved'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(['groups' => $saved['groups'], 'administratorsOnly' => ($saved['groups'] === []), 'schemas' => $saved['schemas']]);
	}//end setStaffGroups()

	/**
	 * How many active hosted environments have planned a release: {release, planned, total}.
	 * Read with the caller's rights, so outside the staff groups both numbers are 0.
	 *
	 * @param string $release The release, for example 2026.12.
	 *
	 * @return JSONResponse The count.
	 *
	 * @no-admin-idor-exempt The count is read with the caller's rights, so outside the environment staff groups both numbers are 0;
	 *      no per-object id from the request is read.
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	#[NoAdminRequired]
	public function releasePlan(string $release): JSONResponse {
		try {
			return new JSONResponse($this->plans->plan(release: $release));
		} catch (Throwable $e) {
			$this->logger->error('EnvironmentController: could not read the release plan', ['error' => $e->getMessage()]);
			return new JSONResponse(['error' => 'The release plan could not be read'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end releasePlan()

	/**
	 * Plan a release for several environments: one planned window each, skipping those that have one.
	 * Written with the caller's rights, so only the environment staff groups can plan.
	 *
	 * @param string $release      The release.
	 * @param mixed  $environments The environment ids.
	 * @param mixed  $window       The window's fields (title, startsAt, endsAt, changes, downtimeMinutes, runbookUrl).
	 *
	 * @return JSONResponse {created, skipped}, 400 for incomplete input, 403 without the right to create windows, 500 when a write failed.
	 *
	 * @no-admin-idor-exempt Written with the caller's rights: creating a window without the right raises NotAuthorizedException,
	 *      mapped to 403 here, so only the environment staff groups can plan.
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	#[NoAdminRequired]
	public function planRelease(string $release, mixed $environments=null, mixed $window=null): JSONResponse {
		if (is_array($window) === false) {
			return new JSONResponse(['error' => 'window must be an object'], Http::STATUS_BAD_REQUEST);
		}

		try {
			return new JSONResponse($this->plans->planFor(release: $release, environments: $environments, window: $window), Http::STATUS_CREATED);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (Throwable $e) {
			if (str_ends_with(get_class($e), 'NotAuthorizedException') === true) {
				return new JSONResponse(['error' => 'You may not plan maintenance windows'], Http::STATUS_FORBIDDEN);
			}

			$this->logger->error('EnvironmentController: could not plan the release', ['error' => $e->getMessage()]);
			return new JSONResponse(['error' => 'The release could not be planned'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end planRelease()

	/**
	 * The health of one environment: its checks (stale past twice their interval), its availability over
	 * the last days ending yesterday, and its back-up policy, last run and last restore test.
	 * Read with the caller's rights.
	 *
	 * @param string $id   The environment uuid.
	 * @param mixed  $days The period in days, 1 to 366 (default 30).
	 *
	 * @return JSONResponse {environment, checks, availability, backups}, 400 for a bad period, 404 when not readable.
	 *
	 * @no-admin-idor-exempt The environment is read with the caller's rights; one the caller cannot read returns 404.
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	#[NoAdminRequired]
	public function health(string $id, mixed $days=30): JSONResponse {
		if (is_numeric($days) === false || (int) $days < 1 || (int) $days > 366) {
			return new JSONResponse(['error' => 'days must be between 1 and 366'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$health = $this->health->health(environment: $id, days: (int) $days, now: new DateTimeImmutable('now'));
		} catch (Throwable $e) {
			$this->logger->error('EnvironmentController: could not read the environment health', ['error' => $e->getMessage()]);
			return new JSONResponse(['error' => 'The environment health could not be read'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($health === null) {
			return new JSONResponse(['error' => 'Environment not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($health);
	}//end health()
}//end class
