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

			// Check if organization is active (beoordeling = "actief" or "Active").
			$assessment = strtolower($objectData['beoordeling'] ?? '');
			if ($assessment !== 'actief') {
				$this->_logger->info(
					'Organization not active, skipping processing',
					[
						'organizationId' => $organizationObject->getId(),
						'beoordeling' => $assessment,
					]
				);
				// Not an error, just not ready for processing.
				return true;
			}

			// Ensure organization has a unique group.
			$groupId = $this->ensureOrganizationGroup(organizationObject: $organizationObject, objectData: $objectData);

			if ($groupId !== null) {
				$this->_logger->info(
					'Successfully processed organization group',
					[
						'organizationId' => $organizationObject->getId(),
						'groupId' => $groupId,
					]
				);
			}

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

				// Save the updated organization with correct register/schema IDs.
				$objectService = $this->getObjectService();
				$settingsService = $this->_container->get(RegisterConfigReaderInterface::class);
				$registerId = $settingsService->getRegisterIdForObjectType('organization');
				$organizationSchemaId = $settingsService->getSchemaIdForObjectType('organization');

				if ($registerId === null || $organizationSchemaId === null) {
					$this->_logger->warning(
						'Missing register or schema ID for organization, using fallback save method',
						[
							'registerId' => $registerId,
							'organizationSchemaId' => $organizationSchemaId,
						]
					);
					// Fall back to the entity's OWN coordinates. Handing the entity
					// itself relied on an OpenRegister-only widening of the first
					// parameter (`array|ObjectEntity`) that ADR-084's published
					// contract does not carry, and supplying no register/schema at
					// all left the write to whatever the service happened to be
					// scoped to at that moment.
					(new ObjectSaver())->save(
						objectService: $objectService,
						object: $objectData,
						register: $organizationObject->getRegister(),
						schema: $organizationObject->getSchema(),
						uuid: $organizationObject->getUuid()
					);
				}

				if ($registerId !== null && $organizationSchemaId !== null) {
					(new ObjectSaver())->save(
						objectService: $objectService,
						object: $objectData,
						register: (int)$registerId,
						schema: (int)$organizationSchemaId,
						uuid: $organizationObject->getUuid()
					);
				}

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

			$objectService = $this->getObjectService();

			foreach ($contactpersonen as $index => $contactPerson) {
				try {
					// Get the contactgegevens schema ID from settings.
					$settingsService = $this->_container->get(RegisterConfigReaderInterface::class);
					$contactgegevensSchemaId = $settingsService->getSchemaIdForObjectType('contactgegevens');
					$registerId = $settingsService->getVoorzieningenRegisterId();

					if ($registerId === null) {
						throw new \Exception('Voorzieningen register ID not configured');
					}

					$contactEmail = $contactPerson['email'] ?? $contactPerson['e-mailadres'] ?? '';

					// Check if contactgegevens object already exists for this email + organization.
					$existingContactgegevens = $this->findExistingContactgegevens(parts: [
						'email'                   => $contactEmail,
						'organizationUuid'        => $organizationUuid,
						'objectService'           => $objectService,
						'registerId'              => $registerId,
						'contactgegevensSchemaId' => $contactgegevensSchemaId,
					]);

					$logMessage = 'Creating new contactgegevens object';
					if ($existingContactgegevens !== null) {
						$logMessage = 'Updating existing contactgegevens object';
					}

					$existingId = null;
					if ($existingContactgegevens !== null) {
						$existingId = $existingContactgegevens->getId();
					}

					$this->_logger->info(
						$logMessage,
						[
							'contactgegevensSchemaId' => $contactgegevensSchemaId,
							'organizationUuid' => $organizationUuid,
							'contactpersoonIndex' => $index,
							'email' => $contactEmail,
							'existingId' => $existingId,
						]
					);

					$title = $this->buildContactPersonTitle(contactPerson: $contactPerson);

					// Create contactgegevens object with proper schema.
					$contactRole = $contactPerson['role'] ?? '';
					$contactRoles = $this->mapRoleToRoles(
						role: $contactRole,
						isFirstContact: ($index === 0)
					);
					$contactgegevensData = [
						// Required by OpenRegister.
						'title' => $title,
						'voornaam' => $contactPerson['voornaam'] ?? '',
						'tussenvoegsel' => $contactPerson['tussenvoegsel'] ?? '',
						'achternaam' => $contactPerson['achternaam'] ?? '',
						'telefoon' => $contactPerson['telefoon'] ?? '',
						'email' => $contactEmail,
						'role' => $contactRole,
						// Link to organization.
						'organisation' => $organizationUuid,
						'roles' => $contactRoles,
						// Will be set when user is created.
						'username' => '',
					];

					// If updating existing contactgegevens, preserve the username if it exists.
					if ($existingContactgegevens !== null) {
						$existingData = $existingContactgegevens->getObject();
						$contactgegevensData['username'] = $existingData['username'] ?? '';
					}

					// Create or update the contactgegevens object via ObjectService.
					if ($existingContactgegevens !== null) {
						// Update existing contactgegevens object.
						$contactgegevensObject = (new ObjectSaver())->save(
							objectService: $objectService,
							object: $contactgegevensData,
							register: $registerId,
							schema: $contactgegevensSchemaId,
							uuid: $existingContactgegevens->getUuid()
						);
					} else {
						// Create new contactgegevens object.
						$contactgegevensObject = (new ObjectSaver())->save(
							objectService: $objectService,
							object: $contactgegevensData,
							register: $registerId,
							schema: $contactgegevensSchemaId
						);
					}

					// No null guard: saveObject() returns a non-nullable
					// ObjectEntityInterface and throws on failure, which the
					// catch below handles.
					$processedContacts[] = $contactgegevensObject;

					$actionLogMessage = 'Created new contactgegevens from contactpersoon';
					$actionValue = 'create';
					if ($existingContactgegevens !== null) {
						$actionLogMessage = 'Updated existing contactgegevens from contactpersoon';
						$actionValue = 'update';
					}

					$this->_logger->info(
						$actionLogMessage,
						[
							'organizationId' => $organizationUuid,
							// UUID, not getId(): `getId()` is not on
							// ObjectEntityInterface (ADR-084), and the UUID is
							// the identifier every other log line here carries.
							'contactgegevensId' => $contactgegevensObject->getUuid(),
							'contactpersoonIndex' => $index,
							'email' => $contactgegevensData['email'],
							'action' => $actionValue,
						]
					);
				} catch (\Exception $e) {
					$this->_logger->error(
						'Failed to process contactPerson: ' . $e->getMessage(),
						[
							'organizationId' => $organizationUuid,
							'contactpersoonIndex' => $index,
							'contactPerson' => $contactPerson,
							'exception' => $e,
						]
					);
				}//end try
			}//end foreach

			return $processedContacts;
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

			// Search for existing contactgegevens with this email and organization.
			$searchFilters = [
				'email' => $parts['email'],
				'organisation' => $parts['organizationUuid'],
			];

			$existingObjects = $parts['objectService']->findAll(
				config: [
					'filters' => $searchFilters,
					'_register' => $parts['registerId'],
					'_schema' => $parts['contactgegevensSchemaId'],
				]
			);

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
