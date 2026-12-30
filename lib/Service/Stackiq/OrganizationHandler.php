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
	 * The OpenRegister object service, through the contactgegevens writer that resolves it.
	 *
	 * @return object The service.
	 *
	 * @throws \RuntimeException When OpenRegister is not installed.
	 */
	private function getObjectService(): object {
		return $this->contactgegevensWriter()->objectService();
	}//end getObjectService()

	/**
	 * The writer of the contact persons' contactgegevens.
	 *
	 * @return ContactgegevensWriter The writer.
	 */
	private function contactgegevensWriter(): ContactgegevensWriter {
		return new ContactgegevensWriter(_container: $this->_container, _appManager: $this->_appManager, _logger: $this->_logger);
	}//end contactgegevensWriter()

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

		$saver = new ObjectSaver();
		$saver->save(
			objectService: $objectService,
			object: $objectData,
			target: $saver->target(place: ['register' => $register, 'schema' => $schema, 'uuid' => $organizationObject->getUuid()])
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

			return $this->contactgegevensWriter()->upsertEachContact(contactpersonen: $contactpersonen, organizationUuid: $organizationUuid);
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

}//end class
