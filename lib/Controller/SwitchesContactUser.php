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
		return ($this->validateConvertToUserPermission() ?? $this->switchUserAnswered(contactPersonId: $contactPersonId, enabled: $enabled));
	}//end switchUser()

	/**
	 * Switch the account and answer every failure with its own status.
	 *
	 * @param string $contactPersonId The contactpersoon ID.
	 * @param bool   $enabled         True to enable the account, false to disable it.
	 *
	 * @return JSONResponse Result of the operation.
	 */
	private function switchUserAnswered(string $contactPersonId, bool $enabled): JSONResponse {
		try {
			return $this->applyUserSwitch(contactPersonId: $contactPersonId, enabled: $enabled);
		} catch (DoesNotExistException $e) {
			// An unknown id is the caller's mistake, not a server failure.
			return $this->switchFailure(message: 'Contactpersoon not found', status: Http::STATUS_NOT_FOUND);
		} catch (ContactPersonWithoutAccountException $e) {
			// The contact exists but has no user account: nothing to switch.
			return $this->switchFailure(message: 'This contact person has no user account', status: Http::STATUS_CONFLICT);
		} catch (Exception $e) {
			$verb = $this->switchVerb(enabled: $enabled);
			$this->logger->error('Failed to '.$verb.' user account', ['contactpersoonId' => $contactPersonId, 'error' => $e->getMessage()]);
			return $this->switchFailure(message: 'Failed to '.$verb.' user account: '.$e->getMessage(), status: 500);
		}
	}//end switchUserAnswered()

	/**
	 * Switch the account through the service, log who did it and answer success.
	 *
	 * @param string $contactPersonId The contactpersoon ID.
	 * @param bool   $enabled         True to enable the account, false to disable it.
	 *
	 * @return JSONResponse The success response.
	 */
	private function applyUserSwitch(string $contactPersonId, bool $enabled): JSONResponse {
		$verb = $this->switchVerb(enabled: $enabled);
		if ($enabled === true) {
			$this->contactSvc->enableUserForContactpersoon($contactPersonId);
		}

		if ($enabled === false) {
			$this->contactSvc->disableUserForContactpersoon($contactPersonId);
		}

		$this->logger->info(
			'User account '.$verb.'d',
			['contactpersoonId' => $contactPersonId, $verb.'d_by' => $this->userSession->getUser()->getUID()]
		);
		return new JSONResponse(['success' => true, 'message' => 'User account '.$verb.'d successfully']);
	}//end applyUserSwitch()

	/**
	 * The verb the messages use: enable or disable.
	 *
	 * @param bool $enabled True when enabling.
	 *
	 * @return string The verb.
	 */
	private function switchVerb(bool $enabled): string {
		if ($enabled === true) {
			return 'enable';
		}

		return 'disable';
	}//end switchVerb()

	/**
	 * A `success: false` answer with a status.
	 *
	 * @param string $message The failure message.
	 * @param int    $status  The HTTP status code.
	 *
	 * @return JSONResponse The failure response.
	 */
	private function switchFailure(string $message, int $status): JSONResponse {
		return new JSONResponse(['success' => false, 'message' => $message], $status);
	}//end switchFailure()
}//end trait
