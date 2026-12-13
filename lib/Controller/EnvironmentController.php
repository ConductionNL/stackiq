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
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
 */
class EnvironmentController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest               $request The request.
	 * @param EnvironmentStaffGroups $staff   The setting.
	 * @param LoggerInterface        $logger  The logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly EnvironmentStaffGroups $staff,
		private readonly LoggerInterface $logger,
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
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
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
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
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
}//end class
