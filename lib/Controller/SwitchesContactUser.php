<?php

/**
 * Switches the user account of a contactpersoon on or off and answers the call.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use Exception;
use OCA\Stackiq\Exception\ContactPersonWithoutAccountException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The one answer behind the enable and disable endpoints. Used by the controller
 * that holds the contactpersoon service, the logger and the user session.
 */
trait SwitchesContactUser {

	/**
	 * Enable or disable the user account of a contactpersoon and answer the call.
	 *
	 * @param string $contactPersonId The contactpersoon ID.
	 * @param bool   $enabled         True to enable the account, false to disable it.
	 *
	 * @return JSONResponse Result of the operation.
	 */
	private function switchUser(string $contactPersonId, bool $enabled): JSONResponse {
		$verb = ['enable', 'disable'][(int) ($enabled === false)];
		$refusal = $this->validateConvertToUserPermission();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			// Delegate to service.
			$switch = [
				1 => fn (string $id) => $this->contactSvc->enableUserForContactpersoon($id),
				0 => fn (string $id) => $this->contactSvc->disableUserForContactpersoon($id),
			];
			$switch[(int) $enabled]($contactPersonId);

			$this->logger->info(
				'User account '.$verb.'d',
				[
					'contactpersoonId' => $contactPersonId,
					$verb.'d_by' => $this->userSession->getUser()->getUID(),
				]
			);
			return new JSONResponse(
				[
					'success' => true,
					'message' => 'User account '.$verb.'d successfully',
				]
			);
		} catch (DoesNotExistException $e) {
			// An unknown id is the caller's mistake, not a server failure.
			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Contactpersoon not found',
				],
				Http::STATUS_NOT_FOUND
			);
		} catch (ContactPersonWithoutAccountException $e) {
			// The contact exists but has no user account: nothing to switch.
			return new JSONResponse(
				[
					'success' => false,
					'message' => 'This contact person has no user account',
				],
				Http::STATUS_CONFLICT
			);
		} catch (Exception $e) {
			$this->logger->error('Failed to '.$verb.' user account', ['contactpersoonId' => $contactPersonId, 'error' => $e->getMessage()]);
			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Failed to '.$verb.' user account: ' . $e->getMessage(),
				],
				500
			);
		}//end try
	}//end switchUser()
}//end trait
