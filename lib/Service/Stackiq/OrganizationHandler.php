<?php

/**
 * Organization Handler for Software Catalog.
 *
 * This handler manages organization-specific operations including group creation,
 * organization processing, and hierarchy management.
 *
 * @category  Handler
 * @package   OCA\Stackiq\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Stackiq;

use OCA\Stackiq\Service\ObjectSaver;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Handler for organization-related operations.
 *
 * @category  Handler
 * @package   OCA\Stackiq\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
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
 * @SuppressWarnings(PHPMD.TooManyMethods) The contactgegevens split (#3006) turned long methods into small private helpers.
 */
class OrganizationHandler {
	/**
	 * Groups a deleted organisation never takes with it, whatever its `group`
	 * property names: Nextcloud's administrators and the roles this app grants
	 * (maintainer, functional administrator). An organisation's `group` keeps
	 * any value it was saved with, so without this list deleting an
	 * organisation that names one of them would remove that role from everyone.
	 */
	private const PROTECTED_GROUPS = ['admin', 'maintainer', 'functioneel-beheerder'];

	/**
	 * OrganizationHandler constructor.
	 *
	 * @param IGroupManager $_groupManager Group manager interface
	 * @param IUserManager $_userManager User manager interface
	 * @param ContainerInterface $_container Container interface
	 * @param IAppManager $_appManager App manager interface
	 * @param LoggerInterface $_logger Logger interface
	 */
	public function __construct(
		private readonly IGroupManager $_groupManager,
		private readonly IUserManager $_userManager,
		private readonly ContainerInterface $_container,
		private readonly IAppManager $_appManager,
		private readonly LoggerInterface $_logger,
	) {
	}//end __construct()

	/**
	 * Gets the OpenRegister ObjectService if available.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface|null ObjectService instance or null
	 *
	 * @throws \RuntimeException If service is not available
	 */
	private function getObjectService(): ?\OCA\OpenRegister\Contract\ObjectServiceInterface {
		if (in_array(needle: 'openregister', haystack: $this->_appManager->getInstalledApps()) === true) {
			return $this->_container->get('OCA\OpenRegister\Service\ObjectService');
		}

		throw new \RuntimeException('OpenRegister service is not available.');
	}//end getObjectService()

	/**
	 * Processes organization groups and ensures proper group assignment.
	 *
	 * @param object $organizationObject The organization object to process
	 *
	 * @return bool True if processing was successful
	 *
	 * @throws \Exception If processing fails
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function processOrganization(object $organizationObject): bool {
		try {
			$this->_logger->info('Processing organization object', ['objectId' => $organizationObject->getId()]);

			$objectData = $organizationObject->getObject();

			if ($this->isActiveOrganization(organizationObject: $organizationObject, objectData: $objectData) === false) {
				// Not an error, just not ready for processing.
				return true;
			}

			$this->ensureAndLogOrganizationGroup(organizationObject: $organizationObject, objectData: $objectData);

			return true;
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to process organization object: ' . $e->getMessage(),
				[
					'exception' => $e,
					'objectId' => $organizationObject->getId() ?? 'unknown',
				]
			);
			throw $e;
		}//end try
	}//end processOrganization()

	/**
	 * Whether the organization is active (beoordeling "actief"); logs when it is not.
	 *
	 * @param object $organizationObject The organization object
	 * @param array  $objectData         The organization data
	 *
	 * @return bool True when the organization is active
	 */
	private function isActiveOrganization(object $organizationObject, array $objectData): bool {
		$assessment = strtolower($objectData['beoordeling'] ?? '');
		if ($assessment === 'actief') {
			return true;
		}

		$this->_logger->info(
			'Organization not active, skipping processing',
			[
				'organizationId' => $organizationObject->getId(),
				'beoordeling' => $assessment,
			]
		);
		return false;
	}//end isActiveOrganization()

	/**
	 * Ensure the organization has its group and log the outcome.
	 *
	 * @param object $organizationObject The organization object
	 * @param array  $objectData         The organization data
	 *
	 * @return void
	 */
	private function ensureAndLogOrganizationGroup(object $organizationObject, array $objectData): void {
		$groupId = $this->ensureOrganizationGroup(organizationObject: $organizationObject, objectData: $objectData);
		if ($groupId === null) {
			return;
		}

		$this->_logger->info(
			'Successfully processed organization group',
			[
				'organizationId' => $organizationObject->getId(),
				'groupId' => $groupId,
			]
		);
	}//end ensureAndLogOrganizationGroup()

	/**
	 * Ensures an organization has a unique group and returns the group ID.
	 *
	 * @param object $organizationObject The organization object
	 * @param array $objectData The organization data
	 *
	 * @return string|null The group ID or null if failed
	 * @spec   openspec/specs/sc-handlers/spec.md
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function ensureOrganizationGroup(object $organizationObject, array &$objectData): ?string {
		$groupProperty = $objectData['group'] ?? '';

		if (empty($groupProperty) === true) {
			// Create group with organization name.
			$organizationName = $objectData['name'] ?? 'Organization';
			$groupName = $this->sanitizeGroupName(name: $organizationName);

			// Ensure group name is unique.
			$groupName = $this->ensureUniqueGroupName(baseName: $groupName);

			$group = $this->createGroupIfNotExists(groupName: $groupName);

			if ($group !== null) {
				// Set the group ID in the organization object.
				$objectData['group'] = $group->getGID();
				$organizationObject->setObject($objectData);

				$this->saveOrganizationWithGroup(organizationObject: $organizationObject, objectData: $objectData);

				$this->_logger->info(
					'Created and assigned unique group to organization',
					[
						'organizationId' => $organizationObject->getId(),
						'groupName' => $groupName,
						'groupId' => $group->getGID(),
					]
				);

				return $group->getGID();
			}//end if
		}//end if

		if (empty($groupProperty) === false) {
			return $groupProperty;
		}

		return null;
	}//end ensureOrganizationGroup()

	/**
	 * Save an organisation whose group was just assigned, under its register and schema.
	 *
	 * @param object               $organizationObject The organisation entity.
	 * @param array<string, mixed> $objectData         The organisation data, group included.
	 *
	 * @return void
	 */
	private function saveOrganizationWithGroup(object $organizationObject, array $objectData): void {
		$objectService = $this->getObjectService();
		[$register, $schema] = $this->organizationCoordinates(organizationObject: $organizationObject);

		(new ObjectSaver())->save(
			objectService: $objectService,
			object: $objectData,
			register: $register,
			schema: $schema,
			uuid: $organizationObject->getUuid()
		);
	}//end saveOrganizationWithGroup()

	/**
	 * The register and schema an organisation is saved under: the configured ones, else its own.
	 *
	 * @param object $organizationObject The organisation entity.
	 *
	 * @return array{0: mixed, 1: mixed} The register and the schema.
	 */
	private function organizationCoordinates(object $organizationObject): array {
		$settingsService      = $this->_container->get(RegisterConfigReaderInterface::class);
		$registerId           = $settingsService->getRegisterIdForObjectType('organization');
		$organizationSchemaId = $settingsService->getSchemaIdForObjectType('organization');

		if ($registerId !== null && $organizationSchemaId !== null) {
			return [(int) $registerId, (int) $organizationSchemaId];
		}

		$this->_logger->warning(
			'Missing register or schema ID for organization, using fallback save method',
			['registerId' => $registerId, 'organizationSchemaId' => $organizationSchemaId]
		);
		// Fall back to the entity's OWN coordinates. Handing the entity
		// itself relied on an OpenRegister-only widening of the first
		// parameter (`array|ObjectEntity`) that ADR-084's published
		// contract does not carry, and supplying no register/schema at
		// all left the write to whatever the service happened to be
		// scoped to at that moment.
		return [$organizationObject->getRegister(), $organizationObject->getSchema()];
	}//end organizationCoordinates()

	/**
	 * Ensures a group name is unique by appending a counter if necessary.
	 *
	 * @param string $baseName The base group name
	 *
	 * @return string A unique group name
	 */
	private function ensureUniqueGroupName(string $baseName): string {
		$groupName = $baseName;
		$counter = 1;

		while ($this->_groupManager->get($groupName) !== null) {
			$groupName = $baseName . '_' . $counter;
			$counter++;
		}

		return $groupName;
	}//end ensureUniqueGroupName()

	/**
	 * Creates a group if it doesn't exist.
	 *
	 * @param string $groupName The group name to create
	 *
	 * @return IGroup|null The created or existing group
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function createGroupIfNotExists(string $groupName): ?IGroup {
		$group = $this->_groupManager->get($groupName);
		if ($group !== null) {
			return $group;
		}

		return $this->createGroup(groupName: $groupName);
	}//end createGroupIfNotExists()

	/**
	 * Create a group, logging and answering null when Nextcloud refuses.
	 *
	 * @param string $groupName The group to create
	 *
	 * @return IGroup|null The created group, or null when creation failed
	 */
	private function createGroup(string $groupName): ?IGroup {
		try {
			$group = $this->_groupManager->createGroup($groupName);
			$this->_logger->info('Created new group', ['groupName' => $groupName]);
			return $group;
		} catch (\Exception $e) {
			$this->_logger->error('Failed to create group: ' . $e->getMessage(), ['groupName' => $groupName, 'exception' => $e]);
			return null;
		}
	}//end createGroup()

	/**
	 * Sanitizes a group name for safe usage.
	 *
	 * @param string $name The name to sanitize
	 *
	 * @return string The sanitized group name
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function sanitizeGroupName(string $name): string {
		// Convert to lowercase and replace special characters.
		$sanitized = strtolower(trim($name));
		$sanitized = preg_replace('/[^a-z0-9._-]/', '_', $sanitized);
		$sanitized = preg_replace('/_{2,}/', '_', $sanitized);
		$sanitized = trim($sanitized, '_');

		// Ensure it's not empty.
		if (empty($sanitized) === true) {
			$sanitized = 'organization_' . time();
		}

		return $sanitized;
	}//end sanitizeGroupName()

	/**
	 * Processes contactpersonen from organization data into Contactgegevens objects.
	 *
	 * @param object $organizationObject The organization object
	 *
	 * @return array Array of created or updated contactgegevens objects
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function processContactpersonen(object $organizationObject): array {
		try {
			$objectData = $organizationObject->getObject();
			$contactpersonen = $objectData['contactpersonen'] ?? [];
			// Get the actual UUID from object data instead of database ID.
			$organizationUuid = $objectData['id'] ?? $organizationObject->getId();
			$processedContacts = [];

			if (is_array($contactpersonen) === false || empty($contactpersonen) === true) {
				$this->_logger->info('No contactpersonen found in organization', ['organizationId' => $organizationUuid]);
				return $processedContacts;
			}

			return $this->upsertEachContact(contactpersonen: $contactpersonen, organizationUuid: $organizationUuid);
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to process contactpersonen: ' . $e->getMessage(),
				[
					'organizationId' => $organizationObject->getId(),
					'exception' => $e,
				]
			);
			return [];
		}//end try
	}//end processContactpersonen()

	/**
	 * Upsert the contactgegevens of every listed contact person, skipping (and logging) a failing one.
	 *
	 * @param array<int|string,mixed> $contactpersonen The contact persons listed on the organisation.
	 * @param string|int              $organizationUuid The organisation UUID.
	 *
	 * @return array The created or updated contactgegevens objects.
	 */
	private function upsertEachContact(array $contactpersonen, string|int $organizationUuid): array {
		$processedContacts = [];
		$objectService     = $this->getObjectService();

		foreach ($contactpersonen as $index => $contactPerson) {
			$contact = ['contactPerson' => $contactPerson, 'index' => $index, 'organizationUuid' => $organizationUuid];
			try {
				$processedContacts[] = $this->upsertContactgegevens(contact: $contact, objectService: $objectService);
			} catch (\Exception $e) {
				$this->logContactFailure(exception: $e, contact: $contact);
			}
		}

		return $processedContacts;
	}//end upsertEachContact()

	/**
	 * Log that one contact person of an organisation could not be processed.
	 *
	 * @param \Exception          $exception What went wrong.
	 * @param array<string,mixed> $contact   Keyed by contactPerson, index and organizationUuid.
	 *
	 * @return void
	 */
	private function logContactFailure(\Exception $exception, array $contact): void {
		$this->_logger->error(
			'Failed to process contactPerson: ' . $exception->getMessage(),
			[
				'organizationId' => $contact['organizationUuid'],
				'contactpersoonIndex' => $contact['index'],
				'contactPerson' => $contact['contactPerson'],
				'exception' => $exception,
			]
		);

	}//end logContactFailure()

	/**
	 * Create or update the contactgegevens record of one contact person of an organisation.
	 *
	 * @param array<string,mixed> $contact       Keyed by contactPerson (as listed on the organisation), index (its
	 *                                           position in the list) and organizationUuid.
	 * @param object              $objectService OpenRegister's object service.
	 *
	 * @return object The saved contactgegevens object.
	 *
	 * @throws \Exception When the register is not configured or the save fails.
	 */
	private function upsertContactgegevens(array $contact, object $objectService): object {
		[$registerId, $schemaId] = $this->contactgegevensTarget();
		$contact                += [
			'email'                   => $this->contactEmail(contactPerson: $contact['contactPerson']),
			'objectService'           => $objectService,
			'registerId'              => $registerId,
			'contactgegevensSchemaId' => $schemaId,
		];

		// Check if contactgegevens object already exists for this email + organization.
		$contact['existing'] = $this->findExistingContactgegevens(parts: $contact);

		$this->logUpsert(contact: $contact);

		return $this->saveContactgegevens(parts: $contact);
	}//end upsertContactgegevens()

	/**
	 * Save the contactgegevens payload of one contact person and log the outcome.
	 *
	 * @param array $parts Keyed by contactPerson, index, organizationUuid, email, existing, objectService, registerId,
	 *                     contactgegevensSchemaId.
	 *
	 * @return object The saved contactgegevens object.
	 */
	private function saveContactgegevens(array $parts): object {
		$contactgegevensObject = (new ObjectSaver())->save(
			objectService: $parts['objectService'],
			object: $this->contactgegevensPayload(contact: $parts),
			register: $parts['registerId'],
			schema: $parts['contactgegevensSchemaId'],
			uuid: $parts['existing']?->getUuid()
		);

		// SaveObject() returns a non-nullable entity and throws on failure; no null guard needed.
		$this->logUpserted(parts: $parts, saved: $contactgegevensObject);

		return $contactgegevensObject;
	}//end saveContactgegevens()

	/**
	 * Resolve the register and schema that hold the contactgegevens.
	 *
	 * @return array{0: mixed, 1: mixed} The register ID and the contactgegevens schema ID.
	 *
	 * @throws \Exception When the register is not configured.
	 */
	private function contactgegevensTarget(): array {
		$settingsService = $this->_container->get(RegisterConfigReaderInterface::class);
		$schemaId        = $settingsService->getSchemaIdForObjectType('contactgegevens');
		$registerId      = $settingsService->getVoorzieningenRegisterId();

		if ($registerId === null) {
			throw new \Exception('Voorzieningen register ID not configured');
		}

		return [$registerId, $schemaId];
	}//end contactgegevensTarget()

	/**
	 * Log that a contactgegevens record is about to be created or updated.
	 *
	 * @param array<string,mixed> $contact Keyed as saveContactgegevens: contactgegevensSchemaId, organizationUuid, index,
	 *                                     email and the stored `existing` record, if any.
	 *
	 * @return void
	 */
	private function logUpsert(array $contact): void {
		$existing   = $contact['existing'];
		$message    = 'Updating existing contactgegevens object';
		$existingId = $existing?->getId();
		if ($existing === null) {
			$message = 'Creating new contactgegevens object';
		}

		$context = [
			'contactgegevensSchemaId' => $contact['contactgegevensSchemaId'],
			'organizationUuid' => $contact['organizationUuid'],
			'contactpersoonIndex' => $contact['index'],
			'email' => $contact['email'],
		];
		$this->_logger->info($message, ($context + ['existingId' => $existingId]));

	}//end logUpsert()

	/**
	 * Log that a contactgegevens record was created or updated.
	 *
	 * @param array  $parts Keyed as saveContactgegevens: organizationUuid, index, email and the stored `existing` record, if any.
	 * @param object $saved The saved record.
	 *
	 * @return void
	 */
	private function logUpserted(array $parts, object $saved): void {
		$message = 'Updated existing contactgegevens from contactpersoon';
		$action  = 'update';
		if ($parts['existing'] === null) {
			$message = 'Created new contactgegevens from contactpersoon';
			$action  = 'create';
		}

		$context = [
			'organizationId' => $parts['organizationUuid'],
			'contactpersoonIndex' => $parts['index'],
			'email' => $parts['email'],
		];
		// UUID, not getId(): getId() is not on ObjectEntityInterface (ADR-084).
		$this->_logger->info($message, ($context + ['contactgegevensId' => $saved->getUuid(), 'action' => $action]));

	}//end logUpserted()

	/**
	 * The contactgegevens payload for one contact person of an organisation.
	 *
	 * An existing record keeps its username, which is set when the user is created.
	 *
	 * @param array<string,mixed> $contact Keyed by contactPerson (as listed on the organisation), index (its position in
	 *                                     the list, the first one is the first contact), organizationUuid and the stored
	 *                                     `existing` contactgegevens record, if any.
	 *
	 * @return array<string,mixed> The payload.
	 */
	private function contactgegevensPayload(array $contact): array {
		$contactRole = ($contact['contactPerson']['role'] ?? '');

		return $this->contactPersonFields(contactPerson: $contact['contactPerson']) + [
			'role' => $contactRole,
			// Link to organization.
			'organisation' => $contact['organizationUuid'],
			'roles' => $this->mapRoleToRoles(role: $contactRole, isFirstContact: ($contact['index'] === 0)),
			// Set when the user is created.
			'username' => ($contact['existing']?->getObject()['username'] ?? ''),
		];

	}//end contactgegevensPayload()

	/**
	 * The name and contact fields of a contact person, as the contactgegevens schema holds them.
	 *
	 * @param array<string,mixed> $contactPerson The contact person as listed on the organisation.
	 *
	 * @return array<string,mixed> The fields.
	 */
	private function contactPersonFields(array $contactPerson): array {
		return [
			// Required by OpenRegister.
			'title' => $this->buildContactPersonTitle(contactPerson: $contactPerson),
			'voornaam' => ($contactPerson['voornaam'] ?? ''),
			'tussenvoegsel' => ($contactPerson['tussenvoegsel'] ?? ''),
			'achternaam' => ($contactPerson['achternaam'] ?? ''),
			'telefoon' => ($contactPerson['telefoon'] ?? ''),
			'email' => $this->contactEmail(contactPerson: $contactPerson),
		];

	}//end contactPersonFields()

	/**
	 * The email address of a contact person, from `email` or else `e-mailadres`.
	 *
	 * @param array<string,mixed> $contactPerson The contact person as listed on the organisation.
	 *
	 * @return string The address, empty when there is none.
	 */
	private function contactEmail(array $contactPerson): string {
		return ($contactPerson['email'] ?? $contactPerson['e-mailadres'] ?? '');

	}//end contactEmail()

	/**
	 * Finds existing contactgegevens object for a given email and organization.
	 *
	 * @param array $parts Keyed by email, organizationUuid, objectService, registerId, contactgegevensSchemaId: The email address to
	 *                     search for; The organization UUID; The object service; The register ID; The contactgegevens schema ID.
	 *
	 * @return object|null The existing contactgegevens object or null if not found
	 */
	private function findExistingContactgegevens(array $parts): ?object {
		try {
			if (empty($parts['email']) === true || empty($parts['organizationUuid']) === true) {
				return null;
			}

			$existingObjects = $this->searchContactgegevens(parts: $parts);

			if (empty($existingObjects) === false) {
				$this->_logger->info(
					'Found existing contactgegevens object',
					[
						'email' => $parts['email'],
						'organizationUuid' => $parts['organizationUuid'],
						'existingId' => $existingObjects[0]->getUuid(),
						'totalFound' => count($existingObjects),
					]
				);
				// Return the first match.
				return $existingObjects[0];
			}

			return null;
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to find existing contactgegevens: ' . $e->getMessage(),
				[
					'email' => $parts['email'],
					'organizationUuid' => $parts['organizationUuid'],
					'exception' => $e,
				]
			);
			return null;
		}//end try
	}//end findExistingContactgegevens()

	/**
	 * Search the contactgegevens of one email address within one organisation.
	 *
	 * @param array $parts The same keyed parts as findExistingContactgegevens.
	 *
	 * @return array The matching objects.
	 */
	private function searchContactgegevens(array $parts): array {
		return $parts['objectService']->findAll(
			config: [
				'filters' => [
					'email' => $parts['email'],
					'organisation' => $parts['organizationUuid'],
				],
				'_register' => $parts['registerId'],
				'_schema' => $parts['contactgegevensSchemaId'],
			]
		);
	}//end searchContactgegevens()

	/**
	 * Gets all available roles in the system.
	 *
	 * @return array Array of all available roles
	 */
	private function getAllAvailableRoles(): array {
		return [
			'Functioneel-beheerder',
			'Aanbod-beheerder',
			'Gebruik-beheerder',
			'Gebruik-raadpleger',
			'VNG-raadpleger',
			// Add beheerder role for group assignment.
			'maintainer',
		];
	}//end getAllAvailableRoles()

	/**
	 * Maps functie (job function) to appropriate roles.
	 *
	 * @param string $role The job function
	 * @param bool $isFirstContact Whether this is the first contact in the organization
	 *
	 * @return array Array of roles
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $isFirstContact is a simple role-assignment toggle
	 */
	private function mapRoleToRoles(string $role, bool $isFirstContact = false): array {
		// If this is the first contact, give them all available roles.
		if ($isFirstContact === true) {
			$this->_logger->info('Assigning all roles to first contact', ['role' => $role]);
			return $this->getAllAvailableRoles();
		}

		$role = strtolower(trim($role));

		// Default role mappings based on common job functions.
		$roleMapping = [
			'ceo' => ['Functioneel-beheerder', 'Aanbod-beheerder'],
			'manager' => ['Functioneel-beheerder', 'Gebruik-beheerder'],
			'maintainer' => ['Gebruik-beheerder', 'maintainer'],
			'administrator' => ['Functioneel-beheerder'],
			'inkoper' => ['Gebruik-beheerder'],
			'procurement' => ['Gebruik-beheerder'],
			'raadpleger' => ['Gebruik-raadpleger'],
			'viewer' => ['Gebruik-raadpleger'],
			'vng' => ['VNG-raadpleger'],
		];

		// Check for specific matches.
		foreach ($roleMapping as $key => $roles) {
			if (strpos(haystack: $role, needle: $key) !== false) {
				return $roles;
			}
		}

		// Default role for unknown functions.
		return ['Gebruik-raadpleger'];
	}//end mapFunctieToRoles()

	/**
	 * Handles new organization creation with contactpersonen processing.
	 *
	 * @param object $organizationObject The organization object
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function handleNewOrganization(object $organizationObject): void {
		try {
			$this->_logger->info('Handling new organization', ['objectId' => $organizationObject->getId()]);

			// First process the organization to ensure it has proper group structure.
			$processed = $this->processOrganization(organizationObject: $organizationObject);

			if ($processed === true) {
				// Then process contactpersonen if organization is active.
				$objectData = $organizationObject->getObject();
				$assessment = strtolower($objectData['beoordeling'] ?? '');

				if ($assessment === 'actief') {
					$processedContacts = $this->processContactpersonen(organizationObject: $organizationObject);

					$this->_logger->info(
						'Processed organization and contactgegevens',
						[
							'organizationId' => $organizationObject->getId(),
							'contactgegevensCount' => count($processedContacts),
						]
					);
				}
			}
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to handle new organization: ' . $e->getMessage(),
				[
					'objectId' => $organizationObject->getId(),
					'exception' => $e,
				]
			);
		}//end try
	}//end handleNewOrganization()

	/**
	 * Cleans up after a deleted organisation: its Nextcloud group is removed.
	 *
	 * Only the group the organisation names in its `group` property is touched.
	 * Removing a group drops the memberships, never the users; an organisation
	 * without a group, or whose group is already gone, needs no clean-up.
	 *
	 * @param object $organizationObject The deleted organisation object.
	 *
	 * @return bool True when a group was removed.
	 *
	 * @spec openspec/specs/softwarecatalogue-orchestration/spec.md#requirement-the-system-shall-react-to-organisation-createupdatedelete-events-and-sync-to-openregister-req-002
	 */
	public function handleOrganizationDeletion(object $organizationObject): bool {
		$objectData = $organizationObject->getObject();
		$groupId    = trim((string)($objectData['group'] ?? ''));
		if ($groupId === '') {
			return false;
		}

		if (in_array(strtolower($groupId), self::PROTECTED_GROUPS, true) === true) {
			$this->_logger->warning(
				'Kept the group of a deleted organisation: it is a protected group',
				['objectId' => $organizationObject->getId(), 'groupId' => $groupId]
			);
			return false;
		}

		$group = $this->_groupManager->get($groupId);
		if ($group === null) {
			return false;
		}

		// A group another organisation still names is shared: keep it. A failing lookup keeps it too.
		if ($this->isGroupNamedByAnotherOrganisation(groupId: $groupId, organizationObject: $organizationObject) !== false) {
			$this->_logger->info(
				'Kept the group of a deleted organisation: it is still in use',
				['objectId' => $organizationObject->getId(), 'groupId' => $groupId]
			);
			return false;
		}

		try {
			$removed = $group->delete();
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to remove the group of a deleted organisation: ' . $e->getMessage(),
				['objectId' => $organizationObject->getId(), 'groupId' => $groupId, 'exception' => $e]
			);
			return false;
		}

		$this->_logger->info('Removed the group of a deleted organisation', ['objectId' => $organizationObject->getId(), 'groupId' => $groupId]);

		return $removed === true;
	}//end handleOrganizationDeletion()

	/**
	 * Whether another organisation object still names the group.
	 *
	 * @param string $groupId            The group id.
	 * @param object $organizationObject The organisation being deleted.
	 *
	 * @return bool|null True when in use, false when free, null when it cannot be told.
	 */
	private function isGroupNamedByAnotherOrganisation(string $groupId, object $organizationObject): ?bool {
		try {
			$settings = $this->_container->get(RegisterConfigReaderInterface::class);
			$register = $settings->getRegisterIdForObjectType('organization');
			$schema   = $settings->getSchemaIdForObjectType('organization');
			if ($register === null || $schema === null) {
				return null;
			}

			$found = $this->getObjectService()->findAll(
				config: [
					'filters'   => ['group' => $groupId],
					'_register' => (int)$register,
					'_schema'   => (int)$schema,
				]
			);
			foreach ($found as $other) {
				if ($other->getUuid() !== $organizationObject->getUuid()) {
					return true;
				}
			}

			return false;
		} catch (\Throwable $e) {
			$this->_logger->warning('Could not check whether a group is shared: ' . $e->getMessage(), ['groupId' => $groupId]);
			return null;
		}
	}//end isGroupNamedByAnotherOrganisation()

	/**
	 * Gets all beheerders for an organization.
	 *
	 * @param string $organizationUuid The organization UUID
	 *
	 * @return array Array of usernames who are beheerders in this organization
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function getOrganizationBeheerders(string $organizationUuid): array {
		try {
			return $this->listOrganizationBeheerders(organizationUuid: $organizationUuid);
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to get organization beheerders: ' . $e->getMessage(),
				[
					'organization' => $organizationUuid,
					'exception' => $e,
				]
			);
			return [];
		}//end try
	}//end getOrganizationBeheerders()

	/**
	 * Lists the maintainers who belong to an organization, oldest login first.
	 *
	 * @param string $organizationUuid The organization UUID
	 *
	 * @return array Array of usernames who are beheerders in this organization
	 */
	private function listOrganizationBeheerders(string $organizationUuid): array {
		$maintainerGroup = $this->_groupManager->get('maintainer');

		if ($maintainerGroup === null) {
			return [];
		}

		// Get all users in beheerder group.
		$beheerders = $this->beheerdersAmong(users: $maintainerGroup->getUsers(), organizationUuid: $organizationUuid);

		$this->_logger->info('Found organization beheerders', ['organization' => $organizationUuid, 'beheerders' => $beheerders]);

		return $beheerders;
	}//end listOrganizationBeheerders()

	/**
	 * Picks the users who belong to an organization, sorted by last login (oldest first).
	 *
	 * @param array  $users            The maintainer users
	 * @param string $organizationUuid The organization UUID
	 *
	 * @return array The usernames of the users who belong to the organization
	 */
	private function beheerdersAmong(array $users, string $organizationUuid): array {
		$beheerders = [];

		// Filter users who belong to this organization.
		foreach ($users as $user) {
			if ($this->userBelongsToOrganization(user: $user, organizationUuid: $organizationUuid) === true) {
				$beheerders[] = $user->getUID();
			}
		}

		// Sort by user creation date (oldest first).
		usort(
			$beheerders,
			function ($a, $b) {
				return $this->lastLoginOf(uid: $a) <=> $this->lastLoginOf(uid: $b);
			}
		);

		return $beheerders;
	}//end beheerdersAmong()

	/**
	 * The last login timestamp of a user, 0 when the user or the login is not available.
	 *
	 * @param string $uid The username
	 *
	 * @return int
	 */
	private function lastLoginOf(string $uid): int {
		$user = $this->_userManager->get($uid);
		if ($user === null) {
			return 0;
		}

		return (int)$user->getLastLogin();
	}//end lastLoginOf()

	/**
	 * Checks if a user belongs to an organization.
	 *
	 * @param IUser $user The user to check
	 * @param string $organizationUuid The organization UUID
	 *
	 * @return bool True if user belongs to organization
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function userBelongsToOrganization(IUser $user, string $organizationUuid): bool {
		try {
			return $this->isInOrganizationGroup(user: $user, organizationUuid: $organizationUuid) === true
				|| $this->hasGroupNamingOrganization(user: $user, organizationUuid: $organizationUuid) === true;
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to check user organization membership: ' . $e->getMessage(),
				[
					'username' => $user->getUID(),
					'organization' => $organizationUuid,
				]
			);
			return false;
		}//end try
	}//end userBelongsToOrganization()

	/**
	 * Checks if a user is in the organization-specific group.
	 *
	 * @param IUser  $user             The user to check
	 * @param string $organizationUuid The organization UUID
	 *
	 * @return bool True if the group exists and the user is in it
	 */
	private function isInOrganizationGroup(IUser $user, string $organizationUuid): bool {
		$organizationGroupName = $this->sanitizeGroupName(name: $organizationUuid);
		$organizationGroup = $this->_groupManager->get($organizationGroupName);

		return $organizationGroup !== null && $organizationGroup->inGroup($user) === true;
	}//end isInOrganizationGroup()

	/**
	 * Checks if any of the user's groups has a name that contains the organization UUID.
	 *
	 * @param IUser  $user             The user to check
	 * @param string $organizationUuid The organization UUID
	 *
	 * @return bool True if such a group exists
	 */
	private function hasGroupNamingOrganization(IUser $user, string $organizationUuid): bool {
		$userGroups = $this->_groupManager->getUserGroups($user);
		foreach ($userGroups as $group) {
			// Check if any group name contains the organization UUID.
			if (strpos(haystack: $group->getGID(), needle: $organizationUuid) !== false) {
				return true;
			}
		}

		return false;
	}//end hasGroupNamingOrganization()

	/**
	 * Builds a human-readable title for a contactpersoon row.
	 *
	 * Prefers `voornaam + tussenvoegsel + achternaam` (joined with single
	 * spaces); falls back to the email address; final fallback is the literal
	 * "Contact Person". Extracted from {@see processContactpersonen()} as part
	 * of task 8.1.
	 *
	 * @param array<string, mixed> $contactPerson The raw contactpersoon payload.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-8
	 */
	private function buildContactPersonTitle(array $contactPerson): string {
		$parts = array_filter(
			[
				$contactPerson['voornaam'] ?? '',
				$contactPerson['tussenvoegsel'] ?? '',
				$contactPerson['achternaam'] ?? '',
			]
		);

		if (empty($parts) === false) {
			return implode(' ', $parts);
		}

		return $contactPerson['email'] ?? 'Contact Person';
	}//end buildContactpersoonTitle()
}//end class
