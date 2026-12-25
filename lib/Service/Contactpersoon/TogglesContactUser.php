<?php

/**
 * Switches the Nextcloud account of a contactpersoon on or off.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Contactpersoon
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Contactpersoon;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Exception\ContactPersonWithoutAccountException;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * The one flow behind enabling and disabling a contactpersoon's user account:
 * find the contactpersoon, find its Nextcloud user, set the flag, log the result.
 * Used by the service that holds the logger, the container and the object service.
 */
trait TogglesContactUser {

	/**
	 * Find the username stored on a contactpersoon.
	 *
	 * @param string $contactPersonId The UUID of the contactpersoon.
	 *
	 * @return string The username.
	 *
	 * @throws \Exception If the contactpersoon or its username is missing.
	 */
	private function findContactpersoonUsername(string $contactPersonId): string {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			throw new Exception('ObjectService not available');
		}

		$contactObject = $objectService->find(
			id: $contactPersonId,
			options: new ObjectFindOptions(register: 'stackiq', schema: 'contactPerson'),
			_rbac: false,
			_multitenancy: false
		);
		if ($contactObject === null) {
			throw new DoesNotExistException('Contactpersoon not found');
		}

		$contactData = $contactObject->getObject();
		$username = ($contactData['username'] ?? null);

		if (empty($username) === true) {
			throw new ContactPersonWithoutAccountException(message: 'No username found for contactpersoon');
		}

		return $username;
	}//end findContactpersoonUsername()

	/**
	 * Enable or disable the user account of a contactpersoon.
	 *
	 * @param string $contactPersonId The UUID of the contactpersoon.
	 * @param bool   $enabled         True to enable the account, false to disable it.
	 *
	 * @return void
	 *
	 * @throws \Exception If the contactpersoon, its username or its user is missing.
	 */
	private function setContactpersoonUserEnabled(string $contactPersonId, bool $enabled): void {
		$words = [
			1 => ['Enabling', 'enable', 'enabled'],
			0 => ['Disabling', 'disable', 'disabled'],
		];
		[$gerund, $verb, $past] = $words[(int) $enabled];

		try {
			$this->logger->info('ContactpersoonService: '.$gerund.' user for contactpersoon', ['contactpersoonId' => $contactPersonId]);

			$username = $this->findContactpersoonUsername(contactPersonId: $contactPersonId);

			$user = $this->requireNextcloudUser(username: $username);
			$user->setEnabled($enabled);

			$this->logger->info(
				'ContactpersoonService: User '.$past.' successfully',
				[
					'contactpersoonId' => $contactPersonId,
					'username' => $username,
				]
			);
		} catch (Exception $e) {
			$this->logger->error(
				'ContactpersoonService: Failed to '.$verb.' user for contactpersoon',
				[
					'contactpersoonId' => $contactPersonId,
					'error' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);
			throw $e;
		}//end try

	}//end setContactpersoonUserEnabled()

	/**
	 * Load the Nextcloud user of a contactpersoon.
	 *
	 * @param string $username The Nextcloud username.
	 *
	 * @return \OCP\IUser
	 *
	 * @throws ContactPersonWithoutAccountException If the user does not exist.
	 */
	private function requireNextcloudUser(string $username): \OCP\IUser {
		$user = $this->container->get('OCP\IUserManager')->get($username);
		if ($user === null) {
			throw new ContactPersonWithoutAccountException(message: 'User not found in Nextcloud');
		}

		return $user;
	}//end requireNextcloudUser()
}//end trait
