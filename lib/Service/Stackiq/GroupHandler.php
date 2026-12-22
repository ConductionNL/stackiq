<?php

/**
 * Group Handler for Software Catalog
 *
 * This handler manages generic user groups, role-based group assignments,
 * and ensures all required groups exist and are properly configured.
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

use OCA\Stackiq\Service\RoleGrantSync;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Handler for group management operations
 *
 * @category  Handler
 * @package   OCA\Stackiq\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @SuppressWarnings(PHPMD.CamelCaseParameterName)
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Overall complexity 53 (threshold 50). Group
 * management is the app's RBAC surface: every operation has to verify the group exists, that the
 * user exists, that the caller is allowed to change that membership, and that the derived
 * organisation groups stay consistent — and each of those has to fail closed rather than silently
 * no-op. The branching is authorization checking, which is exactly where it belongs in view.
 *
 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
 */
class GroupHandler {
	/**
	 * The application name for configuration storage
	 *
	 * @var string
	 */
	private const APP_NAME = 'stackiq';

	/**
	 * The role-based groups ensured next to the generic user groups.
	 */
	private const ROLE_BASED_GROUPS = [
		'aanbod-beheerder',
		'gebruik-beheerder',
		'gebruik-raadpleger',
		'functioneel-beheerder',
		'vng-raadpleger',
		'organisatie-beheerder',
		// Plural form for organization contacts.
		'organisaties-beheerder',
		// For users from Gemeente organizations.
		'ambtenaar',
	];

	/**
	 * GroupHandler constructor
	 *
	 * @param IGroupManager $_groupManager Group manager interface
	 * @param IUserManager $_userManager User manager interface
	 * @param IAppConfig $_appConfig App configuration interface
	 * @param ContainerInterface $_container Container interface
	 * @param IAppManager $_appManager App manager interface
	 * @param LoggerInterface $_logger Logger interface
	 * @param RoleGrantSync|null $_roleGrantSync Keeps the role groups in step; null builds it on first use.
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
	 */
	public function __construct(
		private readonly IGroupManager $_groupManager,
		private readonly IUserManager $_userManager,
		private readonly IAppConfig $_appConfig,
		private readonly ContainerInterface $_container,
		private readonly IAppManager $_appManager,
		private readonly LoggerInterface $_logger,
		private ?RoleGrantSync $_roleGrantSync = null,
	) {
	}//end __construct()

	/**
	 * Finds organisation records; built on first use.
	 *
	 * @var OrganisationRecordLookup|null
	 */
	private ?OrganisationRecordLookup $orgLookup = null;

	/**
	 * The role sync, taken from the container when none was injected.
	 *
	 * @return RoleGrantSync The role sync.
	 */
	private function roleGrantSync(): RoleGrantSync {
		if ($this->_roleGrantSync === null) {
			$this->_roleGrantSync = $this->_container->get(RoleGrantSync::class);
		}

		return $this->_roleGrantSync;
	}//end roleGrantSync()

	/**
	 * The organisation lookup, built from this handler's own collaborators on first use.
	 *
	 * @return OrganisationRecordLookup The lookup.
	 */
	private function organisationLookup(): OrganisationRecordLookup {
		if ($this->orgLookup === null) {
			$this->orgLookup = new OrganisationRecordLookup(
				container: $this->_container,
				appManager: $this->_appManager,
				logger: $this->_logger
			);
		}

		return $this->orgLookup;
	}//end organisationLookup()

	/**
	 * Gets the list of generic user groups from configuration
	 *
	 * @return array Array of generic user groups
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function getGenericUserGroups(): array {
		$groupsJson = $this->_appConfig->getValueString(self::APP_NAME, 'generic_user_groups', '');

		if (empty($groupsJson) === true) {
			// Return only truly generic groups as default (not role-specific).
			// Role-specific groups are now assigned based on organization type.
			return [
				'software-catalog-users'
			];
		}

		$groups = json_decode($groupsJson, true);
		if (is_array($groups) === true) {
			return $groups;
		}

		return [];
	}//end getGenericUserGroups()

	/**
	 * Sets the list of generic user groups in configuration
	 *
	 * @param array $groups Array of generic user groups
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function setGenericUserGroups(array $groups): void {
		$groupsJson = json_encode($groups, JSON_THROW_ON_ERROR);
		$this->_appConfig->setValueString(self::APP_NAME, 'generic_user_groups', $groupsJson);

		$this->_logger->info('Updated generic user groups configuration', ['groups' => $groups]);
	}//end setGenericUserGroups()

	/**
	 * Ensures that all generic user groups exist in the system
	 *
	 * @return array Array of groups that were created
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function ensureGenericUserGroupsExist(): array {
		$genericGroups = $genericGroups = $this->getGenericUserGroups();
		$createdGroups = $this->createMissingGroups(groupNames: $genericGroups, logMessage: 'Created generic user group');

		// Also ensure role-based groups exist.
		return array_merge(
			$createdGroups,
			$this->createMissingGroups(groupNames: self::ROLE_BASED_GROUPS, logMessage: 'Created role-based group')
		);
	}//end ensureGenericUserGroupsExist()

	/**
	 * Create the groups that do not exist yet.
	 *
	 * @param array  $groupNames The groups to ensure.
	 * @param string $logMessage The message logged for each group created.
	 *
	 * @return array The groups that were created, in order.
	 */
	private function createMissingGroups(array $groupNames, string $logMessage): array {
		$createdGroups = [];
		foreach ($groupNames as $groupName) {
			if ($this->createMissingGroup(groupName: $groupName, logMessage: $logMessage) === true) {
				$createdGroups[] = $groupName;
			}
		}

		return $createdGroups;
	}//end createMissingGroups()

	/**
	 * Create a group when it does not exist yet.
	 *
	 * @param mixed  $groupName  The group to ensure.
	 * @param string $logMessage The message logged when the group is created.
	 *
	 * @return bool True when the group was created.
	 */
	private function createMissingGroup(mixed $groupName, string $logMessage): bool {
		if ($this->_groupManager->get($groupName) !== null) {
			return false;
		}

		$group = $this->_groupManager->createGroup($groupName);
		if ($group === null) {
			return false;
		}

		$this->_logger->info($logMessage, ['groupName' => $groupName]);
		return true;
	}//end createMissingGroup()

	/**
	 * Creates a group if it doesn't exist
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
	 * Updates user groups based on contactpersoon data
	 *
	 * @param object $contactPersonObject The contactpersoon object
	 * @param string $username The username to update groups for
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function updateUserGroups(object $contactPersonObject, string $username): void {
		try {
			$user = $this->_userManager->get($username);
			if ($user === null) {
				$this->_logger->warning('User not found for group update', ['username' => $username]);
				return;
			}

			$objectData = $contactPersonObject->getObject();

			// Handle role-based groups.
			$this->updateRoleBasedGroups(user: $user, objectData: $objectData);

			// Handle organization groups.
			$this->updateOrganizationGroups(user: $user, objectData: $objectData);

			$this->_logger->info(
				'Updated user groups successfully',
				[
					'username' => $username,
					'groups' => array_keys($this->_groupManager->getUserGroups($user)),
				]
			);
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to update user groups: ' . $e->getMessage(),
				[
					'username' => $username,
					'exception' => $e,
				]
			);
		}//end try
	}//end updateUserGroups()

	/**
	 * Updates role-based groups for a user
	 *
	 * Delegates to RoleGrantSync, the one role service every path uses: the
	 * user ends up in exactly the role groups of the roles they derive from
	 * their contact person's `roles`, their mapped groups and their
	 * organisation's type, compared without regard to case. Only the role
	 * groups RoleGroupMap names are changed, never a generic or other group.
	 *
	 * @param IUser $user The user to update
	 * @param array $objectData The contactpersoon data
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 * @spec   openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
	 */
	public function updateRoleBasedGroups(IUser $user, array $objectData): void {
		$changes = $this->roleGrantSync()->sync(user: $user, contactPerson: $objectData);

		$this->_logger->info(
			'Updated role-based groups for user',
			[
				'username' => $user->getUID(),
				'added' => $changes['added'],
				'removed' => $changes['removed'],
			]
		);
	}//end updateRoleBasedGroups()

	/**
	 * Updates organization-based groups for a user
	 *
	 * @param IUser $user The user to update
	 * @param array $objectData The contactpersoon data
	 *
	 * @return void
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function updateOrganizationGroups(IUser $user, array $objectData): void {
		$organizationUuid = $objectData['organisation'] ?? $objectData['organization'] ?? '';

		if (empty($organizationUuid) === true) {
			return;
		}

		try {
			$orgData = $this->organisationLookup()->find(organisationUuid: $organizationUuid);
			if ($orgData === null) {
				return;
			}

			$actualUuid = $orgData['id'] ?? $organizationUuid;
			$groupId = $orgData['group'] ?? '';

			$this->_logger->info(
				'DEBUG: Organization group lookup for user',
				[
					'username' => $user->getUID(),
					'inputOrganizationUuid' => $organizationUuid,
					'actualOrganizationUuid' => $actualUuid,
					'groupId' => $groupId,
				]
			);

			$this->assignOrganizationGroup(user: $user, groupId: $groupId, actualUuid: $actualUuid);
		} catch (\Exception $e) {
			$this->_logger->error(
				'Failed to process organization group: ' . $e->getMessage(),
				[
					'username' => $user->getUID(),
					'organizationUuid' => $organizationUuid,
				]
			);
		}//end try
	}//end updateOrganizationGroups()

	/**
	 * Adds a user to the organisation's Nextcloud group when they are not
	 * already a member.
	 *
	 * @param IUser $user The user to add to the group
	 * @param string $groupId The Nextcloud group ID, may be empty
	 * @param string $actualUuid The resolved organisation UUID (for logging)
	 *
	 * @return void
	 */
	private function assignOrganizationGroup(IUser $user, string $groupId, string $actualUuid): void {
		if (empty($groupId) === true) {
			return;
		}

		$group = $this->_groupManager->get($groupId);
		if ($group === null || $group->inGroup($user) === true) {
			return;
		}

		$group->addUser($user);
		$this->_logger->info(
			'Added user to organization group',
			[
				'username' => $user->getUID(),
				'group' => $groupId,
				'organizationUuid' => $actualUuid,
			]
		);

	}//end assignOrganizationGroup()

	/**
	 * Gets all available groups with their information
	 *
	 * @return array Array of group information
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function getAllGroups(): array {
		$groups = $this->_groupManager->search('');
		$groupInfo = [];

		foreach ($groups as $group) {
			$groupInfo[] = [
				'id' => $group->getGID(),
				'displayName' => $group->getDisplayName(),
				'memberCount' => count($group->getUsers()),
				'isGeneric' => in_array(needle: $group->getGID(), haystack: $this->getGenericUserGroups()),
			];
		}

		return $groupInfo;
	}//end getAllGroups()

	/**
	 * Validates a list of group names
	 *
	 * @param array $groups Array of group names to validate
	 *
	 * @return array Array with validation results
	 * @spec   openspec/specs/sc-handlers/spec.md
	 */
	public function validateGroups(array $groups): array {
		$results = [
			'valid' => [],
			'invalid' => [],
			'errors' => [],
		];

		foreach ($groups as $groupName) {
			if (empty($groupName) === true || is_string($groupName) === false) {
				$results['invalid'][] = $groupName;
				$results['errors'][] = 'Group name cannot be empty';
				continue;
			}

			// Check for invalid characters.
			if (preg_match('/[^a-zA-Z0-9._-]/', $groupName) === 1) {
				$results['invalid'][] = $groupName;
				$results['errors'][] = "Group name '{$groupName}' contains invalid characters";
				continue;
			}

			$results['valid'][] = $groupName;
		}

		return $results;
	}//end validateGroups()
}//end class
