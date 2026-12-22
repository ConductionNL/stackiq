<?php

/**
 * Contactpersoon Service
 *
 * This file contains the service class for handling contact person-specific operations
 * in the Stackiq application.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\Stackiq\Exception\ContactPersonWithoutAccountException;
use OCA\Stackiq\Kernel\Contracts\ContactpersoonServiceInterface;
use OCA\Stackiq\Service\Contactpersoon\ContactPersonUserDetails;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Stackiq\ContactPersonEmail;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCA\Stackiq\Service\Stackiq\GroupHandler;
use OCA\Stackiq\Service\Stackiq\HierarchyHandler;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for handling contact person-specific operations
 *
 * This service provides functionality for contact person processing,
 * user account creation, and group management.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version  GIT: <git_id>
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.LongVariable)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * @SuppressWarnings(PHPMD.MissingImport)
 * @SuppressWarnings(PHPMD.UnusedLocalVariable)
 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
 * @SuppressWarnings(PHPMD.Superglobals)
 * @SuppressWarnings(PHPMD.CamelCaseVariableName)
 * @SuppressWarnings(PHPMD.CamelCaseParameterName)
 */
class ContactpersoonService implements ContactpersoonServiceInterface {
	/**
	 * ContactpersoonService constructor.
	 *
	 * @param ContactPersonHandler $contactPersonHandler Contact person handler.
	 * @param GroupHandler $groupHandler Group handler.
	 * @param HierarchyHandler $hierarchyHandler Hierarchy handler.
	 * @param LoggerInterface $logger Logger interface.
	 * @param ContainerInterface $container Container interface.
	 * @param IAppManager $appManager App manager.
	 * @param IAppConfig $config Configuration service.
	 * @param RegisterConfigReaderInterface $settingsService Settings service.
	 * @param ContactPersonEmail|null $contactPersonEmail Resolves the email address from the linked Nextcloud contact.
	 */
	public function __construct(
		private readonly ContactPersonHandler $contactPersonHandler,
		private readonly GroupHandler $groupHandler,
		private readonly HierarchyHandler $hierarchyHandler,
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly IAppConfig $config,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly ?ContactPersonEmail $contactPersonEmail = null,
	) {

	}//end __construct()

	/**
	 * The email address a contact person's account is made for.
	 *
	 * The linked Nextcloud contact's address when an email resolver is wired,
	 * otherwise the address on the record.
	 *
	 * @param array<string, mixed> $contactData The contact person's properties.
	 *
	 * @return string The email address, or '' when there is none.
	 *
	 * @spec openspec/specs/contactpersoon-sync/spec.md
	 */
	private function contactPersonEmailOf(array $contactData): string {
		if ($this->contactPersonEmail !== null) {
			return $this->contactPersonEmail->forContact(contactData: $contactData);
		}

		return (string)($contactData['email'] ?? $contactData['e-mailadres'] ?? '');
	}//end contactPersonEmailOf()

	/**
	 * Tracks contact UUIDs currently being processed to prevent event recursion.
	 *
	 * When saveObject() is called to update the username, it triggers ObjectUpdatedEvent
	 * which re-enters this method — this guard breaks that loop.
	 *
	 * @var array
	 */
	private static array $processingContacts = [];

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
	 * Processes a contactpersoon object to create a user account.
	 *
	 * If the contactpersoon object doesn't have a user or the user is missing,
	 * this method will create a user account with appropriate status.
	 *
	 * @param object $contactPersonObject The contactpersoon object to process.
	 * @param bool $isUpdate Whether this is an update operation.
	 *
	 * @return bool True if processing was successful.
	 *
	 * @throws \Exception If processing fails.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $isUpdate is a simple create-vs-update toggle
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	#[Override]
	public function processContactpersoon(object $contactPersonObject, bool $isUpdate = false): bool {
		$startTime = microtime(true);
		$contactId = $contactPersonObject->getId();

		try {
			$contactData = $contactPersonObject->getObject();

			// Recursion guard: saveObject triggers ObjectUpdatedEvent which re-enters here.
			if (isset(self::$processingContacts[$contactId]) === true) {
				return true;
			}

			self::$processingContacts[$contactId] = true;

			$emailValue = $this->contactPersonEmailOf(contactData: $contactData);
			$hasEmail = empty($emailValue) === false;
			$hasOrganisation = empty($contactData['organisation']) === false;
			$this->logger->info(
				'ContactpersoonService: Starting contactpersoon processing',
				[
					'contactId' => $contactId,
					'isUpdate' => $isUpdate,
					'hasEmail' => $hasEmail,
					'hasOrganisation' => $hasOrganisation,
				]
			);

			// Check if contactpersoon has required data.
			// The linked Nextcloud contact holds the address; older records carry
			// it themselves as 'email' or 'e-mailadres'.
			$email = $emailValue;
			if ($this->isContactPersonEmailUsable(email: $email, contactId: (string)$contactId) === false) {
				return false;
			}

			// Use email as username.
			$username = $email;

			// Check if user already exists.
			$userManager = $this->container->get('OCP\IUserManager');
			$user = $userManager->get($username);

			if ($user === null) {
				// Check if organization is active before creating user account.
				$organizationUuid = ($contactData['organisation'] ?? $contactData['organization'] ?? '');

				if (empty($organizationUuid) === false) {
					return $this->createUserForOrganisation(
						contactPersonObject: $contactPersonObject,
						contactData: $contactData,
						username: $username,
						organizationUuid: $organizationUuid
					);
				}

				$this->logger->info(
					'ContactpersoonService: User account already exists',
					[
						'contactId' => $contactId,
						'username' => $username,
					]
				);
			}//end if

			// Update user groups based on contactpersoon data.
			$this->updateUserGroups(
				contactPersonObject: $contactPersonObject,
				username: $username
			);

			// Ensure organization has at least one beheerder.
			$this->ensureOrganizationBeheerder(
				contactPersonObject: $contactPersonObject,
				username: $username
			);

			// Update the contactpersoon object with username if not set.
			if (empty($contactData['username']) === true) {
				$this->updateContactPersonUsername(
					contactPersonObject: $contactPersonObject,
					username: $username
				);
			}

			$processingTime = round(((microtime(true) - $startTime) * 1000.0), 2);
			$this->logger->info(
				'ContactpersoonService: Successfully processed contactpersoon',
				[
					'contactId' => $contactId,
					'username' => $username,
					'processingTime' => (string) $processingTime . 'ms',
				]
			);

			return true;
		} catch (\Exception $e) {
			$this->logger->error(
				'ContactpersoonService: Failed to process contactpersoon object',
				[
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
					'trace' => $e->getTraceAsString(),
					'objectId' => ($contactPersonObject->getId() ?? 'unknown'),
					'processingTime' => (string) round(((microtime(true) - $startTime) * 1000.0), 2) . 'ms',
				]
			);
			throw $e;
		} finally {
			unset(self::$processingContacts[$contactId]);
		}//end try

	}//end processContactpersoon()

	/**
	 * Create the user of a contact person whose organisation is active, and link it to that organisation.
	 *
	 * Always answers false: the caller treats the contact as handled once a user is created or refused.
	 *
	 * @param object $contactPersonObject The contact person object.
	 * @param array<string, mixed> $contactData The contact person data.
	 * @param string $username The username.
	 * @param mixed $organizationUuid The organisation uuid.
	 *
	 * @return bool False.
	 */
	private function createUserForOrganisation(
		object $contactPersonObject,
		array $contactData,
		string $username,
		mixed $organizationUuid,
	): bool {
		$contactId = $contactPersonObject->getId();
		$organisationEntity = $this->findOrganisationEntity(contactId: $contactId, organizationUuid: $organizationUuid);

		try {
			if ($organisationEntity !== null && $organisationEntity->getActive() === true) {
				$this->createAccountForActiveOrganisation(
					contactPersonObject: $contactPersonObject,
					contactData: $contactData,
					username: $username,
					organizationUuid: $organizationUuid
				);
			}

			if ($organisationEntity === null || $organisationEntity->getActive() !== true) {
				$orgActive = false;
				if ($organisationEntity !== null) {
					$orgActive = $organisationEntity->getActive() === true;
				}

				$this->logger->info(
					// phpcs:ignore Generic.Files.LineLength.TooLong
					'ContactpersoonService: Skipping user creation - organization not active or entity not found',
					[
						'contactId' => $contactId,
						'organizationUuid' => $organizationUuid,
						'organizationFound' => $organisationEntity !== null,
						'organizationActive' => $orgActive,
					]
				);
				return false;
			}
		} catch (\Exception $e) {
			$this->logger->error(
				'ContactpersoonService: User creation failed',
				[
					'contactId' => $contactId,
					'organizationUuid' => $organizationUuid,
					'error' => $e->getMessage(),
				]
			);
			return false;
		}//end try

		$this->logger->warning(
			'ContactpersoonService: Contactpersoon has no organization reference, skipping user creation',
			['contactId' => $contactId]
		);
		return false;
	}//end createUserForOrganisation()

	/**
	 * Look up the organisation entity; when it is missing, try to create it from its organisation object.
	 *
	 * @param mixed $contactId The contact person id.
	 * @param mixed $organizationUuid The organisation uuid.
	 *
	 * @return object|null The entity, or null.
	 */
	private function findOrganisationEntity(mixed $contactId, mixed $organizationUuid): ?object {
		try {
			$organisationMapper = $this->container->get('OCA\OpenRegister\Db\OrganisationMapper');
			return $organisationMapper->findByUuid($organizationUuid);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			$this->logger->info(
				'ContactpersoonService: Organisation entity missing, attempting backup creation',
				[
					'contactId' => $contactId,
					'organizationUuid' => $organizationUuid,
				]
			);
			return $this->createBackupOrganisationEntity(contactId: $contactId, organizationUuid: $organizationUuid);
		}
	}//end findOrganisationEntity()

	/**
	 * Create the organisation entity from its organisation object when that object is active; failures are logged.
	 *
	 * @param mixed $contactId The contact person id.
	 * @param mixed $organizationUuid The organisation uuid.
	 *
	 * @return object|null The created entity, or null.
	 */
	private function createBackupOrganisationEntity(mixed $contactId, mixed $organizationUuid): ?object {
		$organisationEntity = null;
		try {
			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$settingsService = $this->container->get(RegisterConfigReaderInterface::class);
			$voorzieningenConfig = $settingsService->getVoorzieningenConfig();
			$orgObject = $objectService->find(
				id: $organizationUuid,
				options: new ObjectFindOptions(
					register: $voorzieningenConfig['register'] ?? '',
					schema: $voorzieningenConfig['organisatie_schema'] ?? ''
				),
				_rbac: false,
				_multitenancy: false
			);
			if ($orgObject !== null) {
				$orgStatus = strtolower(($orgObject->getObject()['status'] ?? ''));
				if (in_array(needle: $orgStatus, haystack: ['actief', 'active']) === true) {
					$organizationSyncService = $this->container->get('OCA\Stackiq\Service\OrganizationSyncService');
					$backupStats = [
						'entitiesCreated' => 0,
						'entitiesUpdated' => 0,
					];
					$organisationEntity = $organizationSyncService->ensureOrganisationEntityPublic(
						organisationObject: $orgObject,
						stats: $backupStats
					);
					$this->logger->info(
						'ContactpersoonService: Backup entity created',
						[
							'contactId' => $contactId,
							'organizationUuid' => $organizationUuid,
							'entityCreated' => $organisationEntity !== null,
						]
					);
				}
			}
		} catch (\Exception $backupEx) {
			$this->logger->error(
				'ContactpersoonService: Backup entity creation failed',
				[
					'contactId' => $contactId,
					'organizationUuid' => $organizationUuid,
					'error' => $backupEx->getMessage(),
				]
			);
		}//end try

		return $organisationEntity;
	}//end createBackupOrganisationEntity()

	/**
	 * Create the user account of a contact person of an active organisation, link it to the organisation and make the user the contact's owner.
	 *
	 * @param object $contactPersonObject The contact person object.
	 * @param array<string, mixed> $contactData The contact person data.
	 * @param string $username The username.
	 * @param mixed $organizationUuid The organisation uuid.
	 *
	 * @return void
	 *
	 * @throws \Exception When no user account could be created.
	 */
	private function createAccountForActiveOrganisation(
		object $contactPersonObject,
		array $contactData,
		string $username,
		mixed $organizationUuid,
	): void {
		$contactId = $contactPersonObject->getId();
		$isFirstContact = $this->contactPersonHandler->isFirstContactForOrganization(
			contactObject: $contactPersonObject,
			objectData: $contactData
		);

		$this->logger->info(
			'ContactpersoonService: Creating user account for contactpersoon (org is active)',
			[
				'contactId' => $contactId,
				'username' => $username,
				'organizationUuid' => $organizationUuid,
				'isFirstContact' => $isFirstContact,
			]
		);

		$success = $this->contactPersonHandler->createUserAccount(
			contactPersonObject: $contactPersonObject,
			isFirstContact: $isFirstContact
		);
		if ($success === null) {
			throw new \Exception('Failed to create user account');
		}

		$this->contactPersonHandler->addUserToOrganizationEntity(
			contactPersonObject: $contactPersonObject,
			username: $username,
			orgUuidOverride: $organizationUuid
		);

		$this->updateContactPersonObjectOwner(contactObject: $contactPersonObject, userUID: $username);

		$this->logger->info(
			'ContactpersoonService: Successfully created user account',
			[
				'contactId' => $contactId,
				'username' => $username,
			]
		);
	}//end createAccountForActiveOrganisation()

	/**
	 * Updates user groups based on contactpersoon data
	 *
	 * @param object $contactPersonObject The contactpersoon object
	 * @param string $username The username to update groups for
	 *
	 * @return void
	 * @spec   openspec/specs/contactpersoon-sync/spec.md
	 */
	public function updateUserGroups(object $contactPersonObject, string $username): void {
		// Use the new organization type-based logic instead of old role-based logic.
		$userManager = $this->container->get('OCP\IUserManager');
		$user = $userManager->get($username);
		if ($user === null) {
			$this->logger->warning('User not found for group update', ['username' => $username]);
			return;
		}

		$contactData = $contactPersonObject->getObject();
		$this->contactPersonHandler->updateUserGroupsFromContactData(
			user: $user,
			contactData: $contactData
		);

	}//end updateUserGroups()

	/**
	 * Ensures organization has at least one beheerder and manages user hierarchy
	 *
	 * @param object $contactPersonObject The contactpersoon object
	 * @param string $username The username being processed
	 *
	 * @return void
	 * @spec   openspec/specs/contactpersoon-sync/spec.md
	 */
	public function ensureOrganizationBeheerder(object $contactPersonObject, string $username): void {
		$this->hierarchyHandler->ensureOrganizationBeheerder(
			contactgegevensObject: $contactPersonObject,
			username: $username
		);

	}//end ensureOrganizationBeheerder()

	/**
	 * Gets a user's manager
	 *
	 * @param string $username The username
	 *
	 * @return string|null The manager's username or null if not set
	 */
	public function getUserManager(string $username): ?string {
		return $this->contactPersonHandler->getUserManager($username);
	}//end getUserManager()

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

	/**
	 * Updates contactpersoon object with username.
	 *
	 * The contactPerson schema lets only an admin write `username` through the
	 * object API, because role-group sync and the access review find a person's
	 * account by it. This sync writes it for whoever's session triggered the
	 * event, so it saves as the system (`_rbac: false`, `_multitenancy: false`),
	 * after the account itself has been created or found.
	 *
	 * @param object $contactPersonObject The contactpersoon object.
	 * @param string $username The username to set.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
	 */
	private function updateContactPersonUsername(object $contactPersonObject, string $username): void {
		try {
			$contactData = $contactPersonObject->getObject();
			$contactData['username'] = $username;
			$contactPersonObject->setObject($contactData);

			// FIX #434, through the PUBLISHED contract instead of OpenRegister's Db
			// layer. Both reasons the original gave are flags on saveObject():
			//
			//   _validation: false  the organisatie field holds a UUID string where
			//                       the schema expects an object
			//   silent: true        no ObjectUpdatedEvent, so the cascade cannot
			//                       interfere with an in-flight org activation
			//
			// saveObject() is not a lesser route: OpenRegister's SaveObject calls
			// objectEntityMapper->update(entity:, register:, schema:) itself, which
			// IS the magic-mapper path this used to reach for directly.
			$objectService = $this->getObjectService();
			if ($objectService !== null) {
				$objectService->saveObject(
					object: $contactData,
					options: new ObjectSaveOptions(
						target: new ObjectFindTarget(
								register: $contactPersonObject->getRegister(),
								schema: $contactPersonObject->getSchema()
							),
						uuid: $contactPersonObject->getUuid(),
						policy: new SavePolicy(silent: true, validation: false)
					),
					_rbac: false,
					_multitenancy: false
				);
			}

			$this->logger->info(
				'ContactpersoonService: Updated contactpersoon with username',
				[
					'contactId' => $contactPersonObject->getId(),
					'username' => $username,
				]
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'ContactpersoonService: Failed to update contactpersoon username',
				[
					'contactId' => $contactPersonObject->getId(),
					'username' => $username,
					'error' => $e->getMessage(),
				]
			);
		}//end try

	}//end updateContactpersoonUsername()

	/**
	 * Handles contactpersoon updates, particularly role changes
	 *
	 * @param object $contactPersonObject The updated contactpersoon object
	 * @param object|null $oldContactPersonObject The previous contactpersoon object
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function handleContactpersoonUpdate(object $contactPersonObject, ?object $oldContactPersonObject = null): void {
		try {
			$contactData = $contactPersonObject->getObject();
			$contactId = $contactPersonObject->getId();

			$this->logger->info(
				'ContactpersoonService: Handling contactpersoon update',
				[
					'contactId' => $contactId,
					'hasOldObject' => $oldContactPersonObject !== null,
				]
			);

			// Process the contactpersoon (this will handle user creation/updates).
			$this->processContactpersoon(
				contactPersonObject: $contactPersonObject,
				isUpdate: true
			);

			// If we have old object, check for role changes.
			if ($oldContactPersonObject !== null) {
				$this->handleRoleChanges(
					newContactPersonObject: $contactPersonObject,
					oldContactPersonObject: $oldContactPersonObject
				);
			}

			// Sync name/functie fields back to the Nextcloud user when changed.
			$this->syncNameFieldsToUser(
				contactPersonObject: $contactPersonObject,
				oldContactPersonObject: $oldContactPersonObject
			);

			$this->logger->info(
				'ContactpersoonService: Successfully handled contactpersoon update',
				['contactId' => $contactId]
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'ContactpersoonService: Failed to handle contactpersoon update',
				[
					'contactId' => $contactPersonObject->getId(),
					'error' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);
		}//end try

	}//end handleContactpersoonUpdate()

	/**
	 * Syncs name/functie fields from contactpersoon to the corresponding Nextcloud user.
	 *
	 * @param object $contactPersonObject The updated contactpersoon object.
	 * @param object|null $oldContactPersonObject The previous contactpersoon object.
	 *
	 * @return void
	 */
	private function syncNameFieldsToUser(object $contactPersonObject, ?object $oldContactPersonObject): void {
		$newData = $contactPersonObject->getObject();
		if ($this->hasNameChanges(newData: $newData, oldContactPersonObject: $oldContactPersonObject) === false) {
			return;
		}

		// Find the corresponding Nextcloud user.
		$user = $this->nameSyncUser(newData: $newData);
		if ($user === null) {
			return;
		}

		$this->logNameSync(contactPersonObject: $contactPersonObject, newData: $newData);
		$this->contactPersonHandler->storeContactNameFields(
			user: $user,
			contactData: $newData
		);

	}//end syncNameFieldsToUser()

	/**
	 * The data of the previous contactpersoon object, or none.
	 *
	 * @param object|null $oldContactPersonObject The previous contactpersoon object.
	 *
	 * @return array The previous data.
	 */
	private function previousContactData(?object $oldContactPersonObject): array {
		if ($oldContactPersonObject === null) {
			return [];
		}

		return $oldContactPersonObject->getObject();
	}//end previousContactData()

	/**
	 * Whether any name/functie field differs between the new and the previous data.
	 *
	 * @param array $newData The updated contactpersoon data.
	 * @param object|null $oldContactPersonObject The previous contactpersoon object.
	 *
	 * @return bool True when a name field changed.
	 */
	private function hasNameChanges(array $newData, ?object $oldContactPersonObject): bool {
		$oldData = $this->previousContactData(oldContactPersonObject: $oldContactPersonObject);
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
			$this->logger->debug(
				'ContactpersoonService: No Nextcloud user found for name sync',
				['username' => $username]
			);
		}

		return $user;
	}//end nameSyncUser()

	/**
	 * Log that the name fields of a contactpersoon are written to its user.
	 *
	 * @param object $contactPersonObject The updated contactpersoon object.
	 * @param array $newData The updated contactpersoon data.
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

	/**
	 * Handles role changes between old and new contactpersoon objects
	 *
	 * @param object $newContactPersonObject The new contactpersoon object
	 * @param object $oldContactPersonObject The old contactpersoon object
	 *
	 * @return void
	 */
	private function handleRoleChanges(object $newContactPersonObject, object $oldContactPersonObject): void {
		$newData = $newContactPersonObject->getObject();
		$oldData = $oldContactPersonObject->getObject();

		$newRoles = ($newData['roles'] ?? []);
		$oldRoles = ($oldData['roles'] ?? []);

		// Check if roles have changed.
		if ($newRoles !== $oldRoles) {
			$username = ($newData['email'] ?? $newData['e-mailadres'] ?? $newData['username'] ?? '');
			if (empty($username) === false) {
				$this->logger->info(
					'ContactpersoonService: Roles changed, updating user groups',
					[
						'contactId' => $newContactPersonObject->getId(),
						'username' => $username,
						'oldRoles' => $oldRoles,
						'newRoles' => $newRoles,
					]
				);

				// Update user groups based on new roles.
				$this->updateUserGroups(
					contactPersonObject: $newContactPersonObject,
					username: $username
				);
			}
		}

	}//end handleRoleChanges()

	/**
	 * Gets the ObjectService instance
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface|null
	 */
	private function getObjectService(): ?\OCA\OpenRegister\Contract\ObjectServiceInterface {
		if ($this->appManager->isEnabledForUser('openregister') === false) {
			return null;
		}

		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Exception $e) {
			$this->logger->error('ContactpersoonService: Failed to get ObjectService: ' . $e->getMessage());
			return null;
		}

	}//end getObjectService()

	/**
	 * Handles contact person deletion
	 *
	 * @param object $contactObject The contact object being deleted
	 *
	 * @return void
	 * @spec   openspec/specs/contactpersoon-sync/spec.md
	 */
	#[Override]
	public function handleContactDeletion(object $contactObject): void {
		try {
			$contactData = $contactObject->getObject();
			$username = ($contactData['email'] ?? $contactData['e-mailadres'] ?? $contactData['username'] ?? '');

			if (empty($username) === true) {
				$this->logger->warning(
					'ContactpersoonService: Contact deletion - no username found',
					[
						'contactId' => $contactObject->getId(),
					]
				);
				return;
			}

			$this->logger->info(
				'ContactpersoonService: Handling contact deletion',
				[
					'contactId' => $contactObject->getId(),
					'username' => $username,
				]
			);

			// Get user manager to disable the user.
			$userManager = $this->container->get('OCP\IUserManager');
			$user = $userManager->get($username);

			if ($user === null) {
				$this->logger->warning(
					'ContactpersoonService: User not found for deleted contact',
					[
						'contactId' => $contactObject->getId(),
						'username' => $username,
					]
				);
			}

			if ($user !== null) {
				// Disable the user instead of deleting.
				$user->setEnabled(false);

				$this->logger->info(
					'ContactpersoonService: Disabled user for deleted contact',
					[
						'contactId' => $contactObject->getId(),
						'username' => $username,
					]
				);
			}
		} catch (\Exception $e) {
			$this->logger->error(
				'ContactpersoonService: Failed to handle contact deletion',
				[
					'contactId' => $contactObject->getId(),
					'error' => $e->getMessage(),
				]
			);
		}//end try

	}//end handleContactDeletion()

	/**
	 * Gets all contact persons for an organization
	 *
	 * @param string $organizationUuid The organization UUID
	 *
	 * @return array Array of contact person objects
	 * @spec   openspec/specs/contactpersoon-sync/spec.md
	 */
	public function getContactPersonsForOrganization(string $organizationUuid): array {
		try {
			$objectService = $this->getObjectService();
			if ($objectService === null) {
				return [];
			}

			$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
			$contactSchema = ($voorzieningenConfig['contactpersoon_schema'] ?? null);
			$register = ($voorzieningenConfig['register'] ?? null);

			// Skip if no proper configuration is available.
			if ($contactSchema === null || $register === null) {
				$this->logger->warning(
					'ContactpersoonService: Missing Voorzieningen configuration',
					[
						'contactSchema' => $contactSchema,
						'register' => $register,
					]
				);
				return [];
			}

			// Build query for searchObjects method.
			$query = [
				'@self' => [
					'register' => (int)$register,
					'schema' => (int)$contactSchema,
				],
				'organisation' => $organizationUuid,
				'_limit' => 500,
			];

			return $objectService->searchObjects($query);
		} catch (\Exception $e) {
			$this->logger->error(
				'ContactpersoonService: Failed to get contact persons for organization',
				[
					'organizationUuid' => $organizationUuid,
					'error' => $e->getMessage(),
				]
			);
			return [];
		}//end try

	}//end getContactPersonsForOrganization()

	/**
	 * Gets all contact persons for an organization with user details spliced in
	 *
	 * This method retrieves contact person objects linked to a specific organization
	 * and enhances each contact person with their corresponding user details from Nextcloud.
	 *
	 * @param string $organizationUuid The organization UUID to get contact persons for
	 *
	 * @return array Array of contact person objects with user details spliced in
	 *
	 * @throws \Exception If contact person retrieval fails
	 * @spec   openspec/specs/contactpersoon-sync/spec.md
	 */
	#[Override]
	public function getContactPersonsWithUserDetailsForOrganization(string $organizationUuid): array {
		try {
			return $this->enhanceOrganisationContactPersons(organizationUuid: $organizationUuid);
		} catch (\Exception $e) {
			$this->logger->error(
				'ContactpersoonService: Failed to get contact persons with user details for organization',
				[
					'organizationUuid' => $organizationUuid,
					'error' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);
			throw $e;
		}//end try

	}//end getContactPersonsWithUserDetailsForOrganization()

	/**
	 * Read the contact persons of an organisation and splice in their user details.
	 *
	 * @param string $organizationUuid The organization UUID to get contact persons for
	 *
	 * @return array Array of contact person objects with user details spliced in
	 */
	private function enhanceOrganisationContactPersons(string $organizationUuid): array {
		$this->logger->info(
			'ContactpersoonService: Getting contact persons with user details for organization',
			['organizationUuid' => $organizationUuid]
		);

		// Get contact persons for the organization.
		$contactPersons = $this->getContactPersonsForOrganization(organizationUuid: $organizationUuid);
		if ($this->hasContactPersonsToEnhance(organizationUuid: $organizationUuid, contactPersons: $contactPersons) === false) {
			return [];
		}

		// Get user manager to fetch user details.
		$userDetails = new ContactPersonUserDetails(logger: $this->logger, userManager: $this->container->get('OCP\IUserManager'));
		$enhancedContactPersons = $userDetails->enhanceAll(contactPersons: $contactPersons, organizationUuid: $organizationUuid);

		$this->logEnhancedContactPersons(organizationUuid: $organizationUuid, enhancedContactPersons: $enhancedContactPersons);
		return $enhancedContactPersons;
	}//end enhanceOrganisationContactPersons()

	/**
	 * Log whether an organisation has contact persons to enhance.
	 *
	 * @param string $organizationUuid The organization UUID
	 * @param array $contactPersons The contact persons of the organisation
	 *
	 * @return bool True when there is at least one contact person
	 */
	private function hasContactPersonsToEnhance(string $organizationUuid, array $contactPersons): bool {
		if (empty($contactPersons) === true) {
			$this->logger->info(
				'ContactpersoonService: No contact persons found for organization',
				['organizationUuid' => $organizationUuid]
			);
			return false;
		}

		$this->logContactPersonsFound(organizationUuid: $organizationUuid, contactPersons: $contactPersons);
		return true;
	}//end hasContactPersonsToEnhance()

	/**
	 * Log how many contact persons an organisation has before their user details are read.
	 *
	 * @param string $organizationUuid The organization UUID
	 * @param array $contactPersons The contact persons of the organisation
	 *
	 * @return void
	 */
	private function logContactPersonsFound(string $organizationUuid, array $contactPersons): void {
		$this->logger->info(
			'ContactpersoonService: Found contact persons, fetching user details',
			[
				'organizationUuid' => $organizationUuid,
				'contactPersonCount' => count($contactPersons),
			]
		);
	}//end logContactPersonsFound()

	/**
	 * Log how many contact persons of an organisation carry user details.
	 *
	 * @param string $organizationUuid The organization UUID
	 * @param array $enhancedContactPersons The contact persons after the enhancement
	 *
	 * @return void
	 */
	private function logEnhancedContactPersons(string $organizationUuid, array $enhancedContactPersons): void {
		$this->logger->info(
			'ContactpersoonService: Successfully enhanced contact persons with user details',
			[
				'organizationUuid' => $organizationUuid,
				'totalContactPersons' => count($enhancedContactPersons),
				'contactPersonsWithUserDetails' => $this->countWithUserDetails(contactPersons: $enhancedContactPersons),
			]
		);
	}//end logEnhancedContactPersons()

	/**
	 * Count the contact persons whose data carries user details.
	 *
	 * @param array $contactPersons The contact person objects
	 *
	 * @return int The number with user details
	 */
	private function countWithUserDetails(array $contactPersons): int {
		return count(
			array_filter(
				$contactPersons,
				static function ($cp) {
					$data = $cp->getObject();
					return $data['userDetails'] !== null;
				}
			)
		);
	}//end countWithUserDetails()

	/**
	 * Gets bulk user information for multiple contact persons
	 *
	 * This method retrieves user information for multiple contact persons in a single operation,
	 * which is more efficient than individual calls.
	 *
	 * @param array $contactPersonIds Array of contact person IDs/UUIDs
	 *
	 * @return array Array of user information keyed by contact person ID
	 *
	 * @throws \Exception If bulk user info retrieval fails
	 * @spec   openspec/specs/contactpersoon-sync/spec.md
	 */
	#[Override]
	public function getBulkUserInfo(array $contactPersonIds): array {
		try {
			$this->logger->info('ContactpersoonService: Getting bulk user info', ['contactpersoonCount' => count($contactPersonIds)]);

			$context      = $this->bulkUserInfoContext();
			$bulkUserInfo = [];
			foreach ($contactPersonIds as $contactPersonId) {
				$info = $this->userInfoForBulk(contactPersonId: $contactPersonId, context: $context);
				if ($info !== null) {
					$bulkUserInfo[$contactPersonId] = $info;
				}
			}

			$this->logger->info(
				'ContactpersoonService: Successfully retrieved bulk user info',
				[
					'totalContactpersonen' => count($contactPersonIds),
					'successfulRetrievals' => count(array_filter($bulkUserInfo, static fn ($info) => isset($info['error']) === false)),
				]
			);

			return $bulkUserInfo;
		} catch (\Exception $e) {
			$this->logger->error(
				'ContactpersoonService: Failed to get bulk user info',
				['contactpersoonIds' => $contactPersonIds, 'error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]
			);
			throw $e;
		}//end try
	}//end getBulkUserInfo()

	/**
	 * The user manager and the contact person register and schema a bulk lookup works with.
	 *
	 * @return array The context: userManager, register and schema.
	 */
	private function bulkUserInfoContext(): array {
		$userManager = $this->container->get('OCP\IUserManager');
		try {
			$config = $this->settingsService->getVoorzieningenConfig();
			return [
				'userManager' => $userManager,
				'register' => (int) ($config['register'] ?? 2),
				'schema' => (int) ($config['contactpersoon_schema'] ?? 25),
			];
		} catch (\Exception $e) {
			$this->logger->warning('Could not get contact person schema config, using defaults', ['error' => $e->getMessage()]);
			return ['userManager' => $userManager, 'register' => 2, 'schema' => 25];
		}
	}//end bulkUserInfoContext()

	/**
	 * The user info of one contact person inside a bulk lookup.
	 *
	 * @param string $contactPersonId The contact person id.
	 * @param array  $context         The context from bulkUserInfoContext().
	 *
	 * @return array|null The info, or null when the object service is unavailable.
	 */
	private function userInfoForBulk(string $contactPersonId, array $context): ?array {
		try {
			$objectService = $this->getObjectService();
			if ($objectService === null) {
				$this->logger->warning(
					'ContactpersoonService: ObjectService not available for bulk user info',
					['contactpersoonId' => $contactPersonId]
				);
				return null;
			}

			return $this->userInfoOfContact(contactPersonId: $contactPersonId, context: ['objectService' => $objectService] + $context);
		} catch (\Exception $e) {
			$this->logger->error(
				'ContactpersoonService: Failed to get user info for contactpersoon in bulk operation',
				['contactpersoonId' => $contactPersonId, 'error' => $e->getMessage()]
			);
			return ['hasUser' => false, 'username' => null, 'groups' => [], 'error' => $e->getMessage()];
		}
	}//end userInfoForBulk()

	/**
	 * Reads one contact person and the Nextcloud user it points at.
	 *
	 * A MISS RAISES, it does not return null: `findSilent()` is declared
	 * `ObjectEntityInterface` (non-nullable) on the published contract and OpenRegister
	 * lets the mapper's DoesNotExistException out, so a missing contactpersoon is
	 * answered here as a "not found" entry rather than reaching the generic error arm.
	 *
	 * @param string $contactPersonId The contact person id.
	 * @param array  $context         The object service plus the bulk context.
	 *
	 * @return array The user info.
	 */
	private function userInfoOfContact(string $contactPersonId, array $context): array {
		try {
			$contactObject = $context['objectService']->findSilent(
				id: $contactPersonId,
				options: new ObjectFindOptions(register: $context['register'], schema: $context['schema'])
			);
		} catch (DoesNotExistException $e) {
			$this->logger->warning(
				'ContactpersoonService: Contactpersoon not found for bulk user info',
				['contactpersoonId' => $contactPersonId]
			);
			return ['hasUser' => false, 'username' => null, 'groups' => []];
		}

		$username = $contactObject->getObject()['username'] ?? null;
		$userInfo = ['hasUser' => empty($username) === false, 'username' => $username, 'groups' => []];
		if (empty($username) === true) {
			return $userInfo;
		}

		return $this->withUserDetails(userInfo: $userInfo, user: $context['userManager']->get($username));
	}//end userInfoOfContact()

	/**
	 * Adds the groups and account details of a Nextcloud user to a user info entry.
	 *
	 * @param array       $userInfo The entry so far.
	 * @param object|null $user     The Nextcloud user, null when it does not exist.
	 *
	 * @return array The entry with the user details.
	 */
	private function withUserDetails(array $userInfo, ?object $user): array {
		if ($user === null) {
			$this->logger->warning(
				'ContactpersoonService: User not found for bulk user info',
				['username' => $userInfo['username']]
			);
			return $userInfo;
		}

		$userGroups = $this->container->get('OCP\IGroupManager')->getUserGroups($user);
		$userInfo['groups']      = array_keys($userGroups);
		$userInfo['enabled']     = $user->isEnabled();
		$userInfo['displayName'] = $user->getDisplayName();
		$userInfo['lastLogin']   = $user->getLastLogin();
		return $userInfo;
	}//end withUserDetails()

	/**
	 * Updates the contactpersoon object's @self metadata to set owner to the user UID.
	 *
	 * @param object $contactObject The contactpersoon object to update.
	 * @param string $userUID The user UID to set as owner.
	 *
	 * @return void
	 */
	private function updateContactPersonObjectOwner(object $contactObject, string $userUID): void {
		try {
			$contactId = $contactObject->getUuid();

			// Get configuration for register and schema.
			$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
			$register = ($voorzieningenConfig['register'] ?? '');
			$contactSchema = ($voorzieningenConfig['contactpersoon_schema'] ?? '');

			if (empty($register) === true || empty($contactSchema) === true) {
				$this->logger->warning(
					'ContactpersoonService: Cannot update object owner - missing configuration',
					[
						'contactId' => $contactId,
						'register' => $register,
						'contactSchema' => $contactSchema,
					]
				);
				return;
			}

			$this->logger->info(
				'ContactpersoonService: Updating contactpersoon object owner',
				[
					'contactId' => $contactId,
					'userUID' => $userUID,
					'register' => $register,
					'schema' => $contactSchema,
				]
			);

			// Get the current object data and normalize types.
			$currentObject = $contactObject->getObject();
			$currentObject = $this->normalizeContactDataTypes(data: $currentObject);

			// Get current @self metadata or create new.
			$selfMetadata = ($currentObject['@self'] ?? []);

			// Update the owner field to the user UID.
			$selfMetadata['owner'] = $userUID;

			// Set the organisation field in @self metadata to the organization UUID.
			// This ensures the contact person is properly linked to their organization.
			$organizationUuid = ($currentObject['organisation'] ?? $currentObject['organization'] ?? '');
			if (empty($organizationUuid) === true) {
				$this->logger->warning(
					'ContactpersoonService: No organization UUID found for contact person',
					[
						'contactId' => $contactId,
						'contactData' => $currentObject,
					]
				);
			}

			if (empty($organizationUuid) === false) {
				$selfMetadata['organisation'] = $organizationUuid;
				$this->logger->info(
					'ContactpersoonService: Setting @self.organisation metadata',
					[
						'contactId' => $contactId,
						'organizationUuid' => $organizationUuid,
					]
				);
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

			$this->logger->info(
				'ContactpersoonService: Successfully updated contactpersoon object owner and organisation',
				[
					'contactId' => $contactId,
					'userUID' => $userUID,
					'ownerSet' => $selfMetadata['owner'],
					'organisationSet' => ($selfMetadata['organisation'] ?? 'not set'),
				]
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'ContactpersoonService: Failed to update contactpersoon object owner',
				[
					'contactId' => $contactObject->getUuid(),
					'userUID' => $userUID,
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
		}//end try

	}//end updateContactpersoonObjectOwner()

	/**
	 * Enable user account for a contactpersoon.
	 *
	 * @param string $contactPersonId The UUID of the contactpersoon.
	 *
	 * @return void
	 *
	 * @throws \Exception If enabling fails.
	 * @spec   openspec/specs/contactpersoon-sync/spec.md
	 */
	#[Override]
	public function enableUserForContactpersoon(string $contactPersonId): void {
		try {
			$this->logger->info(
				'ContactpersoonService: Enabling user for contactpersoon',
				['contactpersoonId' => $contactPersonId]
			);

			$objectService = $this->getObjectService();
			if ($objectService === null) {
				throw new \Exception('ObjectService not available');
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

			$userManager = $this->container->get('OCP\IUserManager');
			$user = $userManager->get($username);

			if ($user === null) {
				throw new ContactPersonWithoutAccountException(message: 'User not found in Nextcloud');
			}

			// Enable the user.
			$user->setEnabled(true);

			$this->logger->info(
				'ContactpersoonService: User enabled successfully',
				[
					'contactpersoonId' => $contactPersonId,
					'username' => $username,
				]
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'ContactpersoonService: Failed to enable user for contactpersoon',
				[
					'contactpersoonId' => $contactPersonId,
					'error' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);
			throw $e;
		}//end try

	}//end enableUserForContactpersoon()

	/**
	 * Disable user account for a contactpersoon.
	 *
	 * @param string $contactPersonId The UUID of the contactpersoon.
	 *
	 * @return void
	 *
	 * @throws \Exception If disabling fails.
	 * @spec   openspec/specs/contactpersoon-sync/spec.md
	 */
	#[Override]
	public function disableUserForContactpersoon(string $contactPersonId): void {
		try {
			$this->logger->info(
				'ContactpersoonService: Disabling user for contactpersoon',
				['contactpersoonId' => $contactPersonId]
			);

			$objectService = $this->getObjectService();
			if ($objectService === null) {
				throw new \Exception('ObjectService not available');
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

			$userManager = $this->container->get('OCP\IUserManager');
			$user = $userManager->get($username);

			if ($user === null) {
				throw new ContactPersonWithoutAccountException(message: 'User not found in Nextcloud');
			}

			// Disable the user.
			$user->setEnabled(false);

			$this->logger->info(
				'ContactpersoonService: User disabled successfully',
				[
					'contactpersoonId' => $contactPersonId,
					'username' => $username,
				]
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'ContactpersoonService: Failed to disable user for contactpersoon',
				[
					'contactpersoonId' => $contactPersonId,
					'error' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);
			throw $e;
		}//end try

	}//end disableUserForContactpersoon()

	/**
	 * Returns true when the contactpersoon email is non-empty AND passes
	 * `filter_var(FILTER_VALIDATE_EMAIL)`. Emits a warning log + returns false
	 * otherwise so the caller can early-return.
	 *
	 * Extracted from {@see processContactpersoon()} as part of task 7.2.
	 *
	 * @param string $email The candidate email address.
	 * @param string $contactId The contact id (for the log context).
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-7
	 */
	private function isContactPersonEmailUsable(string $email, string $contactId): bool {
		if (empty($email) === true) {
			$this->logger->warning(
				'ContactpersoonService: Contactpersoon has no email, skipping processing',
				['contactId' => $contactId]
			);
			return false;
		}

		if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			$this->logger->warning(
				'ContactpersoonService: Contactpersoon has invalid email, skipping user creation',
				[
					'contactId' => $contactId,
					'email' => $email,
				]
			);
			return false;
		}

		return true;
	}//end isContactpersoonEmailUsable()
}//end class
