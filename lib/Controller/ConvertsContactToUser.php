<?php

/**
 * Helpers of the contactpersoon-to-user convert flow.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/contactpersonen-api/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;

/**
 * Failure response, user linking and persistence steps of ContactpersonenController::convertToUser.
 *
 * Expects the using controller to hold `logger`, `objectService`, `contactPersonHandler` and
 * `normaliseContactDataForPersist()`.
 */
trait ConvertsContactToUser {

	/**
	 * Builds a `success: false` JSON response for the convert flow.
	 *
	 * @param string $message The failure message.
	 * @param int    $status  The HTTP status code.
	 *
	 * @return JSONResponse The failure response.
	 */
	private function convertFailure(string $message, int $status): JSONResponse {
		return new JSONResponse(
			[
				'success' => false,
				'message' => $message,
			],
			$status
		);
	}//end convertFailure()

	/**
	 * Makes sure the new user's groups follow the organisation type, links the user to the
	 * organisation entity and returns the contact data carrying the username, ready to persist.
	 *
	 * @param object $contactPersonObject The contactpersoon entity.
	 * @param IUser  $user                The freshly created user.
	 *
	 * @return array The normalised contact data including the username.
	 */
	private function linkConvertedUser(object $contactPersonObject, IUser $user): array {
		$organizationId = $this->ensureConvertedUserGroups(contactPersonObject: $contactPersonObject, user: $user);
		$this->contactPersonHandler->addUserToOrganizationEntity(
			contactPersonObject: $contactPersonObject,
			username: $user->getUID(),
			orgUuidOverride: $organizationId
		);

		$contactData             = $contactPersonObject->getObject();
		$contactData['username'] = $user->getUID();

		// No local `setObject()` on the entity: it is not on the published
		// ObjectEntityInterface (ADR-084) and the save sends the array itself.
		return $this->normaliseContactDataForPersist(contactData: $contactData);
	}//end linkConvertedUser()

	/**
	 * Assigns the new user's groups from the contact's organisation type, a safety check in case
	 * createUserAccount did not assign them properly.
	 *
	 * @param object $contactPersonObject The contactpersoon entity.
	 * @param IUser  $user                The freshly created user.
	 *
	 * @return mixed The organisation id the contact names, empty when it has none.
	 */
	private function ensureConvertedUserGroups(object $contactPersonObject, IUser $user): mixed {
		$contactData    = $contactPersonObject->getObject();
		$organizationId = ($contactData['organization'] ?? $contactData['organisation'] ?? '');
		if (empty($organizationId) === false) {
			$this->logger->info(
				'ContactpersonenController: Ensuring groups are assigned based on organization type',
				['contactpersoonId' => $contactPersonObject->getUuid(), 'username' => $user->getUID(), 'organizationId' => $organizationId]
			);
			$this->contactPersonHandler->updateUserGroupsFromContactData(user: $user, contactData: $contactData);
		}

		return $organizationId;
	}//end ensureConvertedUserGroups()

	/**
	 * Saves the contactpersoon with its username, without schema validation.
	 *
	 * Validation is skipped to avoid "Unresolved reference" errors when schema references cannot
	 * be resolved; the published ObjectService contract exposes that as a flag (ADR-022).
	 *
	 * @param object $contactPersonObject The contactpersoon entity.
	 * @param array  $contactData         The data to persist.
	 *
	 * @return void
	 *
	 * @throws \Exception When the save fails; ContactpersonenController::convertToUser catches it and answers a failure response.
	 */
	private function saveConvertedContact(object $contactPersonObject, array $contactData): void {
		$this->logConvertedSave(contactPersonObject: $contactPersonObject, contactData: $contactData);

		$options = new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $contactPersonObject->getRegister(), schema: $contactPersonObject->getSchema()),
			uuid: $contactPersonObject->getUuid(),
			policy: new SavePolicy(silent: true, validation: false)
		);
		$this->objectService->saveObject(object: $contactData, options: $options);

		$this->logger->info(
			'ContactpersonenController: Updated contactpersoon with username',
			['contactpersoonId' => $contactPersonObject->getUuid(), 'username' => ($contactData['username'] ?? '')]
		);
	}//end saveConvertedContact()

	/**
	 * Logs the contactpersoon that is about to be saved, with the type of its last name.
	 *
	 * @param object $contactPersonObject The contactpersoon entity.
	 * @param array  $contactData         The data to persist.
	 *
	 * @return void
	 */
	private function logConvertedSave(object $contactPersonObject, array $contactData): void {
		$lastNameType = 'not set';
		if (isset($contactData['achternaam']) === true) {
			$lastNameType = gettype($contactData['achternaam']);
		}

		$this->logger->info(
			'ContactpersonenController: About to save contactpersoon object',
			[
				'contactpersoonId' => $contactPersonObject->getUuid(),
				'achternaamValue' => ($contactData['achternaam'] ?? 'not set'),
				'achternaamType' => $lastNameType,
				'registerId' => $contactPersonObject->getRegister(),
				'schemaId' => $contactPersonObject->getSchema(),
			]
		);
	}//end logConvertedSave()
}
