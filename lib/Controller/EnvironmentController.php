<?php

/**
 * Stackiq environment controller.
 *
 * @category Controller
 * @package  OCA\Stackiq\Controller
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use InvalidArgumentException;
use OCA\Stackiq\Kernel\AppIdentity;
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
	 */
	public function __construct(
		IRequest $request,
		private readonly EnvironmentStaffGroups $staff,
		private readonly LoggerInterface $logger,
		private readonly ReleasePlanService $plans,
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
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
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
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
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
}//end class
