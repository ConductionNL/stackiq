<?php

/**
 * Stamps the owner and organisation on a contactpersoon object.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;

/**
 * The two steps of giving a contactpersoon object to its user: the @self
 * metadata and entity fields, then the save through OpenRegister's published
 * contract. Used by the service that holds the logger, the container and the
 * object service.
 */
trait StampsContactOwner {

	/**
	 * Stamp the owner and organisation on the contactpersoon object and its @self metadata.
	 *
	 * @param object $contactObject The contactpersoon object to update.
	 * @param string $userUID       The user UID to set as owner.
	 *
	 * @return array The @self metadata that was written.
	 */
	private function stampOwnerMetadata(object $contactObject, string $userUID): array {
		$contactId = $contactObject->getUuid();
		// Get the current object data and normalize types.
		$currentObject = $contactObject->getObject();
		$currentObject = $this->normalizeContactDataTypes(data: $currentObject);

		// Get current @self metadata or create new.
		$selfMetadata = ($currentObject['@self'] ?? []);

		// Update the owner field to the user UID.
		$selfMetadata['owner'] = $userUID;

		$organizationUuid = ($currentObject['organisation'] ?? $currentObject['organization'] ?? '');
		$this->logOrganisationLink(contactId: $contactId, currentObject: $currentObject, organizationUuid: $organizationUuid);
		if (empty($organizationUuid) === false) {
			$selfMetadata['organisation'] = $organizationUuid;
		}

		// Update the object with the new @self metadata.
		$currentObject['@self'] = $selfMetadata;
		$contactObject->setObject($currentObject);

		// Also update the entity's owner and organisation fields directly.
		// These system fields control multi-tenancy filtering.
		$contactObject->setOwner($userUID);
		if (empty($organizationUuid) === false) {
			$contactObject->setOrganisation($organizationUuid);
		}

		return $selfMetadata;
	}//end stampOwnerMetadata()

	/**
	 * Log whether the contact person is linked to an organisation.
	 *
	 * @param mixed  $contactId        The contactpersoon UUID.
	 * @param array  $currentObject    The contactpersoon object data.
	 * @param string $organizationUuid The organisation UUID, empty when the contact has none.
	 *
	 * @return void
	 */
	private function logOrganisationLink(mixed $contactId, array $currentObject, mixed $organizationUuid): void {
		if (empty($organizationUuid) === true) {
			$this->logger->warning(
				'ContactpersoonService: No organization UUID found for contact person',
				['contactId' => $contactId, 'contactData' => $currentObject]
			);
			return;
		}

		$this->logger->info(
			'ContactpersoonService: Setting @self.organisation metadata',
			['contactId' => $contactId, 'organizationUuid' => $organizationUuid]
		);
	}//end logOrganisationLink()

	/**
	 * Save the owner and organisation through the published ObjectService contract.
	 *
	 * @param object $contactObject    The contactpersoon object, already stamped.
	 * @param string $userUID          The user UID acting as owner.
	 * @param string $organizationUuid The organisation UUID, empty when the contact has none.
	 *
	 * @return void
	 */
	private function saveOwnerThroughObjectService(object $contactObject, string $userUID, string $organizationUuid): void {
		// FIX #434, through the PUBLISHED contract. Same two flags as the other
		// site (_validation: false, silent: true), plus the two pieces of
		// entity METADATA this call exists to set, which the payload API
		// expresses differently:
		//
		//   organisation  travels in `@self`, which SaveObject reads and applies
		//                 via setOrganisation() — behind an access check, so an
		//                 organisation the caller may not use is refused rather
		//                 than written, which the direct mapper call bypassed
		//   owner         is NOT settable from the payload; SaveObject derives it
		//                 from the acting user, so it is passed as `currentUser`
		$objectService = $this->getObjectService();
		$userManager = $this->container->get('OCP\IUserManager');
		$actingUser = $userManager->get($userUID);
		if ($objectService !== null && $actingUser !== null) {
			$payload = $contactObject->getObject();
			$payload['@self'] = ['organisation' => $organizationUuid];

			$objectService->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(
							register: $contactObject->getRegister(),
							schema: $contactObject->getSchema()
						),
					uuid: $contactObject->getUuid(),
					policy: new SavePolicy(silent: true, validation: false),
					actor: new SaveActor(currentUser: $actingUser)
				)
			);
		}
	}//end saveOwnerThroughObjectService()
}//end trait
