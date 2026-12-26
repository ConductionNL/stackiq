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
		$currentObject    = $this->normalizeContactDataTypes(data: $contactObject->getObject());
		$organizationUuid = $this->organisationOf(data: $currentObject);
		$this->logOrganisationLink(contactId: $contactObject->getUuid(), currentObject: $currentObject);

		$selfMetadata          = ($currentObject['@self'] ?? []);
		$selfMetadata['owner'] = $userUID;
		if (empty($organizationUuid) === false) {
			$selfMetadata['organisation'] = $organizationUuid;
			// The entity's organisation field controls multi-tenancy filtering.
			$contactObject->setOrganisation($organizationUuid);
		}

		$currentObject['@self'] = $selfMetadata;
		$contactObject->setObject($currentObject);
		$contactObject->setOwner($userUID);
		return $selfMetadata;
	}//end stampOwnerMetadata()

	/**
	 * The organisation UUID a contactpersoon names, empty when it has none.
	 *
	 * @param array $data The contactpersoon object data.
	 *
	 * @return mixed The organisation UUID.
	 */
	private function organisationOf(array $data): mixed {
		return ($data['organisation'] ?? $data['organization'] ?? '');
	}//end organisationOf()

	/**
	 * Log whether the contact person is linked to an organisation.
	 *
	 * @param mixed $contactId     The contactpersoon UUID.
	 * @param array $currentObject The contactpersoon object data.
	 *
	 * @return void
	 */
	private function logOrganisationLink(mixed $contactId, array $currentObject): void {
		$organizationUuid = $this->organisationOf(data: $currentObject);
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
	 * The organisation is the one stampOwnerMetadata() wrote into @self, empty when
	 * the contact has none.
	 *
	 * @param object $contactObject The contactpersoon object, already stamped.
	 * @param string $userUID       The user UID acting as owner.
	 *
	 * @return void
	 */
	private function saveOwnerThroughObjectService(object $contactObject, string $userUID): void {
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
		$actingUser    = $this->container->get('OCP\IUserManager')->get($userUID);
		if ($objectService === null || $actingUser === null) {
			return;
		}

		$payload          = $contactObject->getObject();
		$payload['@self'] = ['organisation' => ($payload['@self']['organisation'] ?? '')];
		$objectService->saveObject(object: $payload, options: $this->ownerSaveOptions(contactObject: $contactObject, actingUser: $actingUser));
	}//end saveOwnerThroughObjectService()

	/**
	 * The save options for writing a stamped contactpersoon as its acting user: silent, unvalidated.
	 *
	 * @param object     $contactObject The contactpersoon object.
	 * @param \OCP\IUser $actingUser    The user the save acts as.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function ownerSaveOptions(object $contactObject, \OCP\IUser $actingUser): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $contactObject->getRegister(), schema: $contactObject->getSchema()),
			uuid: $contactObject->getUuid(),
			policy: new SavePolicy(silent: true, validation: false),
			actor: new SaveActor(currentUser: $actingUser)
		);
	}//end ownerSaveOptions()

	/**
	 * Normalize contact data types to match schema expectations.
	 * This ensures numeric strings are properly typed as strings.
	 *
	 * @param array $data The contact data to normalize
	 *
	 * @return array The normalized contact data
	 */
	private function normalizeContactDataTypes(array $data): array {
		// Fields that should always be strings according to the contactpersoon schema.
		$stringFields = ['voornaam', 'tussenvoegsel', 'achternaam', 'role', 'telefoonnummer', 'username'];

		foreach ($stringFields as $field) {
			if (isset($data[$field]) === true && (is_int($data[$field]) === true || is_float($data[$field]) === true)) {
				$data[$field] = (string)$data[$field];
			}
		}

		return $data;
	}//end normalizeContactDataTypes()
}//end trait
