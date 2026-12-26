<?php

/**
 * Writes the name fields of a contactpersoon to its Nextcloud user.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Contactpersoon
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Contactpersoon;

use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Syncs the name and function fields of an updated contactpersoon to the
 * Nextcloud user it names, when one of those fields changed.
 *
 * @spec openspec/specs/contactpersoon-sync/spec.md
 */
class ContactNameSync {

	/**
	 * The contactpersoon fields that are synced to its Nextcloud user.
	 */
	private const NAME_SYNC_FIELDS = [
		'voornaam',
		'tussenvoegsel',
		'achternaam',
		'role',
		'e-mailadres',
	];

	/**
	 * @param ContactPersonHandler $contactPersonHandler Stores the name fields on the user.
	 * @param LoggerInterface      $logger               The logger.
	 * @param ContainerInterface   $container            The container the user manager comes from.
	 */
	public function __construct(
		private readonly ContactPersonHandler $contactPersonHandler,
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
	) {

	}//end __construct()

	/**
	 * Syncs name/functie fields from contactpersoon to the corresponding Nextcloud user.
	 *
	 * @param object      $contactPersonObject    The updated contactpersoon object.
	 * @param object|null $oldContact            The previous contactpersoon object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contactpersoon-sync/spec.md
	 */
	public function sync(object $contactPersonObject, ?object $oldContact): void {
		$newData = $contactPersonObject->getObject();
		if ($this->hasNameChanges(newData: $newData, oldContact: $oldContact) === false) {
			return;
		}

		// Find the corresponding Nextcloud user.
		$user = $this->nameSyncUser(newData: $newData);
		if ($user === null) {
			return;
		}

		$this->logNameSync(contactPersonObject: $contactPersonObject, newData: $newData);
		$this->contactPersonHandler->storeContactNameFields(user: $user, contactData: $newData);

	}//end sync()

	/**
	 * The data of the previous contactpersoon object, or none.
	 *
	 * @param object|null $oldContact            The previous contactpersoon object.
	 *
	 * @return array The previous data.
	 */
	private function previousContactData(?object $oldContact): array {
		if ($oldContact === null) {
			return [];
		}

		return $oldContact->getObject();
	}//end previousContactData()

	/**
	 * Whether any name/functie field differs between the new and the previous data.
	 *
	 * @param array       $newData                The updated contactpersoon data.
	 * @param object|null $oldContact            The previous contactpersoon object.
	 *
	 * @return bool True when a name field changed.
	 */
	private function hasNameChanges(array $newData, ?object $oldContact): bool {
		$oldData = $this->previousContactData(oldContact: $oldContact);
		foreach (self::NAME_SYNC_FIELDS as $field) {
			if (($newData[$field] ?? '') !== ($oldData[$field] ?? '')) {
				return true;
			}
		}

		return false;
	}//end hasNameChanges()

	/**
	 * The Nextcloud user the contactpersoon names by its username, if it exists.
	 *
	 * @param array $newData The updated contactpersoon data.
	 *
	 * @return mixed The user, or null without a username or when no such user exists.
	 */
	private function nameSyncUser(array $newData): mixed {
		$username = ($newData['username'] ?? '');
		if (empty($username) === true) {
			return null;
		}

		$userManager = $this->container->get('OCP\IUserManager');
		$user = $userManager->get($username);
		if ($user === null) {
			$this->logger->debug('ContactpersoonService: No Nextcloud user found for name sync', ['username' => $username]);
		}

		return $user;
	}//end nameSyncUser()

	/**
	 * Log that the name fields of a contactpersoon are written to its user.
	 *
	 * @param object $contactPersonObject The updated contactpersoon object.
	 * @param array  $newData             The updated contactpersoon data.
	 *
	 * @return void
	 */
	private function logNameSync(object $contactPersonObject, array $newData): void {
		$this->logger->info(
			'ContactpersoonService: Syncing contactpersoon name fields to user',
			[
				'username' => ($newData['username'] ?? ''),
				'contactId' => $contactPersonObject->getId(),
				'changedData' => array_intersect_key(
					$newData,
					array_flip(self::NAME_SYNC_FIELDS)
				),
			]
		);
	}//end logNameSync()
}//end class
