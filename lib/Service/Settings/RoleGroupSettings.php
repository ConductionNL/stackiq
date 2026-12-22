<?php

/**
 * Role Group Settings for Stackiq
 *
 * Moved out of the general settings service: the configured generic,
 * organisation admin and super user group lists, the validation of group
 * names, the group listing for the settings page, and the combined user
 * groups configuration read and update.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-service/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Settings;

use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Kernel\Contracts\RoleGroupSettingsInterface;
use OCA\Stackiq\Service\RoleGrantSync;
use OCA\Stackiq\Service\RoleGroupMap;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads, validates and writes the role group lists.
 *
 * Not final, like the other settings handlers in this directory, so the
 * services that depend on it can be tested against a mock.
 *
 * @spec openspec/specs/settings-service/spec.md
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Reading, validating and remapping the role groups share one settings shape.
*/
class RoleGroupSettings implements RoleGroupSettingsInterface {

	/**
	 * The name each role group list goes by in result messages and logs.
	 *
	 * @var array<string, string>
	 */
	private const ROLE_GROUP_LABELS = [
		'generic' => 'generic user groups',
		'organizationAdmin' => 'organization admin groups',
		'superUser' => 'super user groups',
	];

	/**
	 * The role mapping, the organisation type roles and the review interval.
	 *
	 * @var RoleGroupMap
	 */
	private readonly RoleGroupMap $roleGroupMap;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig              $config       The app config holding the group lists.
	 * @param IAppManager             $appManager   Tells whether user_management is installed.
	 * @param IGroupManager           $groupManager Lists the Nextcloud groups.
	 * @param LoggerInterface         $logger       The logger.
	 * @param RoleGroupMap|null       $roleGroupMap The catalogue role map; null reads it from the same app config.
	 * @param ContainerInterface|null $container    Resolves RoleGrantSync when a remapped group is synced; null leaves that to the nightly job.
	 *                                              Looked up on use, not injected: RoleGrantSync reads the register through SettingsService,
	 *                                              which takes this class, so a constructor dependency is a cycle that recurses until the
	 *                                              stack runs out on PHP 8.3 (`occ app:enable stackiq` died on it).
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-001-a-nextcloud-admin-shall-map-each-catalogue-role-onto-groups-of-their-choice
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly IAppManager $appManager,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
		?RoleGroupMap $roleGroupMap = null,
		private readonly ?ContainerInterface $container = null,
	) {
		$this->roleGroupMap = $roleGroupMap ?? new RoleGroupMap(appConfig: $config);
	}//end __construct()

	/**
	 * Gets the list of generic user groups from configuration
	 *
	 * @return array Array of generic user groups
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getGenericUserGroups(): array {
		$groupsJson = $this->config->getValueString(AppIdentity::APP_ID, 'generic_user_groups', '');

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
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function setGenericUserGroups(array $groups): void {
		$groupsJson = json_encode($groups, JSON_THROW_ON_ERROR);
		$this->config->setValueString(AppIdentity::APP_ID, 'generic_user_groups', $groupsJson);

		$this->logger->info(
			'Updated generic user groups configuration',
			[
				'groups' => $groups,
			]
		);
	}//end setGenericUserGroups()

	/**
	 * Gets the list of organization admin groups from configuration
	 *
	 * Returns the list an admin saved under `organization_admin_groups`, or an
	 * empty list when nothing is saved. There is no default list: commit
	 * bc4dc9ea dropped the old default (organisaties-beheerder) on purpose,
	 * and first contacts are not added to these groups automatically (see
	 * ContactPersonHandler::assignUserGroups()). Until stackiq#1136 this getter
	 * returned an empty list unconditionally, which discarded the saved
	 * setting as well.
	 *
	 * @return array Array of organization admin groups
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getOrganizationAdminGroups(): array {
		$groupsJson = $this->config->getValueString(AppIdentity::APP_ID, 'organization_admin_groups', '');

		if (empty($groupsJson) === true) {
			return [];
		}

		$groups = json_decode($groupsJson, true);
		if (is_array($groups) === true) {
			return $groups;
		}

		return [];
	}//end getOrganizationAdminGroups()

	/**
	 * Sets the list of organization admin groups in configuration
	 *
	 * @param array $groups Array of organization admin groups
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function setOrganizationAdminGroups(array $groups): void {
		$groupsJson = json_encode($groups, JSON_THROW_ON_ERROR);
		$this->config->setValueString(AppIdentity::APP_ID, 'organization_admin_groups', $groupsJson);

		$this->logger->info(
			'Updated organization admin groups configuration',
			[
				'groups' => $groups,
			]
		);
	}//end setOrganizationAdminGroups()

	/**
	 * Gets the list of super user groups from configuration
	 *
	 * @return array Array of super user groups
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getSuperUserGroups(): array {
		$groupsJson = $this->config->getValueString(AppIdentity::APP_ID, 'super_user_groups', '');

		if (empty($groupsJson) === true) {
			// Return default groups if no configuration exists.
			return [
				'admin',
				'software-catalog-admins',
			];
		}

		$groups = json_decode($groupsJson, true);
		if (is_array($groups) === true) {
			return $groups;
		}

		return [];
	}//end getSuperUserGroups()

	/**
	 * Sets the list of super user groups in configuration
	 *
	 * @param array $groups Array of super user groups
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function setSuperUserGroups(array $groups): void {
		$groupsJson = json_encode($groups, JSON_THROW_ON_ERROR);
		$this->config->setValueString(AppIdentity::APP_ID, 'super_user_groups', $groupsJson);

		$this->logger->info(
			'Updated super user groups configuration',
			[
				'groups' => $groups,
			]
		);
	}//end setSuperUserGroups()

	/**
	 * Validates a list of group names
	 *
	 * @param array $groups Array of group names to validate
	 *
	 * @return array Array with validation results
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function validateGroups(array $groups): array {
		$results = ['valid' => [], 'invalid' => [], 'errors' => []];

		foreach ($groups as $groupName) {
			$error = $this->groupNameError(groupName: $groupName);
			if ($error !== null) {
				$results['invalid'][] = $groupName;
				$results['errors'][] = $error;
				continue;
			}

			$results['valid'][] = $groupName;
		}

		return $results;
	}//end validateGroups()

	/**
	 * Why a group name is not acceptable, or null when it is.
	 *
	 * @param mixed $groupName The group name to check.
	 *
	 * @return string|null The error message
	 */
	private function groupNameError(mixed $groupName): ?string {
		if (empty($groupName) === true || is_string($groupName) === false) {
			return 'Group name cannot be empty';
		}

		// Check for invalid characters.
		if (preg_match('/[^a-zA-Z0-9._-]/', $groupName) === 1) {
			return "Group name '{$groupName}' contains invalid characters";
		}

		return null;
	}//end groupNameError()

	/**
	 * Gets all available groups with their information
	 *
	 * @return array Array of group information
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getAllGroups(): array {
		$groups = [];

		// Get group manager if possible.
		if ($this->appManager->isInstalled('user_management') === true) {
			try {
				foreach ($this->groupManager->search('') as $group) {
					$groups[] = $this->groupInfo(group: $group);
				}
			} catch (\Exception $e) {
				$this->logger->error('Failed to get all groups: ' . $e->getMessage());
			}
		}

		return $groups;
	}//end getAllGroups()

	/**
	 * The listing entry of one group: id, display name, member count and whether it is a generic group.
	 *
	 * @param IGroup $group The group.
	 *
	 * @return array{id: string, displayName: string, memberCount: int, isGeneric: bool}
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function groupInfo(IGroup $group): array {
		$isGeneric = in_array($group->getGID(), $this->getGenericUserGroups()) === true;
		return ['id' => $group->getGID(), 'displayName' => $group->getDisplayName(), 'memberCount' => count($group->getUsers()), 'isGeneric' => $isGeneric];
	}//end groupInfo()

	/**
	 * Update generic user groups with validation
	 *
	 * @param array $groups Groups to set.
	 *
	 * @return array Update result with validation.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function updateGenericUserGroups(array $groups): array {
		return $this->updateRoleGroups(groups: $groups, role: 'generic');
	}//end updateGenericUserGroups()

	/**
	 * Update organization admin groups with validation
	 *
	 * @param array $groups Groups to set.
	 *
	 * @return array Update result with validation.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function updateOrganizationAdminGroups(array $groups): array {
		return $this->updateRoleGroups(groups: $groups, role: 'organizationAdmin');
	}//end updateOrganizationAdminGroups()

	/**
	 * Update super user groups with validation
	 *
	 * @param array $groups Groups to set.
	 *
	 * @return array Update result with validation.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function updateSuperUserGroups(array $groups): array {
		return $this->updateRoleGroups(groups: $groups, role: 'superUser');
	}//end updateSuperUserGroups()

	/**
	 * Validate a role's group list and store it when every name is valid.
	 *
	 * @param array  $groups Groups to set.
	 * @param string $role   The role: generic, organizationAdmin or superUser.
	 *
	 * @psalm-param 'generic'|'organizationAdmin'|'superUser' $role
	 *
	 * @return array Update result with validation.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function updateRoleGroups(array $groups, string $role): array {
		$label = self::ROLE_GROUP_LABELS[$role];
		try {
			return $this->storeRoleGroups(groups: $groups, role: $role);
		} catch (\Exception $e) {
			$this->logger->error('SettingsService: Failed to update ' . $label, ['exception' => $e->getMessage()]);
			return ['success' => false, 'message' => 'Failed to update ' . $label . ': ' . $e->getMessage()];
		}
	}//end updateRoleGroups()

	/**
	 * Validate a role's group list and store it when every name is valid.
	 *
	 * @param array  $groups Groups to set.
	 * @param string $role   The role: generic, organizationAdmin or superUser.
	 *
	 * @psalm-param 'generic'|'organizationAdmin'|'superUser' $role
	 *
	 * @return array Update result with validation.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function storeRoleGroups(array $groups, string $role): array {
		$validation = $this->validateGroups(groups: $groups);
		if (empty($validation['invalid']) === false) {
			return ['success' => false, 'message' => 'Invalid group names provided', 'validation' => $validation];
		}

		match ($role) {
			'generic' => $this->setGenericUserGroups(groups: $validation['valid']),
			'organizationAdmin' => $this->setOrganizationAdminGroups(groups: $validation['valid']),
			'superUser' => $this->setSuperUserGroups(groups: $validation['valid']),
		};

		return ['success' => true, 'message' => ucfirst(self::ROLE_GROUP_LABELS[$role]) . ' updated successfully', 'groups' => $validation['valid']];
	}//end storeRoleGroups()

	/**
	 * Get user groups configuration only
	 *
	 * Next to the three group lists it carries the catalogue role mapping:
	 * `roleMapping`, `organisationTypeRoles` and `accessReviewIntervalDays`.
	 *
	 * @return array User groups configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 * @spec   openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-001-a-nextcloud-admin-shall-map-each-catalogue-role-onto-groups-of-their-choice
	 */
	#[Override]
	public function getUserGroupsConfig(): array {
		try {
			return ['success' => true, 'config' => $this->userGroupLists(), 'timestamp' => time()];
		} catch (\Exception $e) {
			$this->logger->error('Failed to get user groups config', ['exception' => $e->getMessage()]);
			return ['success' => false, 'message' => 'Failed to get user groups config: ' . $e->getMessage()];
		}
	}//end getUserGroupsConfig()

	/**
	 * The three group lists, all groups and the catalogue role mapping.
	 *
	 * @return array<string, mixed>
	 */
	private function userGroupLists(): array {
		$lists = ['generic' => $this->getGenericUserGroups(), 'organizationAdmin' => $this->getOrganizationAdminGroups()];
		$lists += ['superUser' => $this->getSuperUserGroups(), 'allGroups' => $this->getAllGroups()];
		return array_merge($lists, $this->roleGroupMap->toArray());
	}//end userGroupLists()

	/**
	 * Sync the members of every group whose mapped roles changed.
	 *
	 * Runs only once the role groups are seeded; a member without a contact
	 * person is left alone, and a failed sync is logged without failing the save.
	 *
	 * @param array<string, list<string>> $before The source groups per role before the save.
	 * @param array<string, list<string>> $after  The source groups per role after the save.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
	 */
	private function syncRemappedGroups(array $before, array $after): void {
		if ($this->container === null || $this->roleGroupMap->grantsSeeded() === false) {
			return;
		}

		$roleGrantSync = $this->roleGrantSync();
		if ($roleGrantSync === null) {
			return;
		}

		foreach ($this->remappedMembers(before: $before, after: $after) as $member) {
			$this->syncMember(roleGrantSync: $roleGrantSync, member: $member);
		}
	}//end syncRemappedGroups()

	/**
	 * Sync one member of a remapped group; a failed sync is logged without failing the save.
	 *
	 * @param RoleGrantSync                                $roleGrantSync The role grant sync.
	 * @param array{user: \OCP\IUser, group: string} $member        The member and the changed group that holds them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function syncMember(RoleGrantSync $roleGrantSync, array $member): void {
		try {
			$roleGrantSync->syncCatalogueUser(user: $member['user']);
		} catch (\Throwable $e) {
			$context = ['username' => $member['user']->getUID(), 'group' => $member['group'], 'error' => $e->getMessage()];
			$this->logger->warning('Role groups of a remapped group member not synced', $context);
		}
	}//end syncMember()

	/**
	 * The members of every group whose mapped roles changed, once each, keyed by user id.
	 *
	 * @param array<string, list<string>> $before The source groups per role before the save.
	 * @param array<string, list<string>> $after  The source groups per role after the save.
	 *
	 * @return array<string, array{user: \OCP\IUser, group: string}> The member and the first changed group that holds them.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function remappedMembers(array $before, array $after): array {
		$members = [];
		foreach ($this->changedGroupIds(before: $before, after: $after) as $groupId) {
			$group = $this->groupManager->get($groupId);
			if ($group === null) {
				continue;
			}

			foreach ($group->getUsers() as $user) {
				$members[$user->getUID()] ??= ['user' => $user, 'group' => $groupId];
			}
		}

		return $members;
	}//end remappedMembers()

	/**
	 * The ids of the groups whose mapped roles differ between two saves.
	 *
	 * @param array<string, list<string>> $before The source groups per role before the save.
	 * @param array<string, list<string>> $after  The source groups per role after the save.
	 *
	 * @return list<string> The changed group ids.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function changedGroupIds(array $before, array $after): array {
		$rolesBefore = self::rolesPerGroup(sourceGroups: $before);
		$rolesAfter = self::rolesPerGroup(sourceGroups: $after);
		$groups = array_unique(array_merge(array_keys($rolesBefore), array_keys($rolesAfter)));
		$changed = array_filter($groups, static fn($groupId) => ($rolesBefore[$groupId] ?? []) !== ($rolesAfter[$groupId] ?? []));
		return array_map('strval', array_values($changed));
	}//end changedGroupIds()

	/**
	 * The role grant sync, resolved on use so the constructors do not form a cycle.
	 *
	 * @return RoleGrantSync|null The sync, or null when the container cannot build it (logged).
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
	 */
	private function roleGrantSync(): ?RoleGrantSync {
		try {
			$sync = $this->container?->get(RoleGrantSync::class);
		} catch (\Throwable $e) {
			$this->logger->warning('Role grant sync unavailable; remapped groups sync on the nightly job', ['error' => $e->getMessage()]);
			return null;
		}

		if ($sync instanceof RoleGrantSync) {
			return $sync;
		}

		return null;
	}//end roleGrantSync()

	/**
	 * The roles each source group grants.
	 *
	 * @param array<string, list<string>> $sourceGroups The source groups per role.
	 *
	 * @return array<string, list<string>> The sorted roles per group id, as the mapping names it.
	 */
	private static function rolesPerGroup(array $sourceGroups): array {
		$roles = [];
		foreach ($sourceGroups as $role => $groups) {
			foreach ($groups as $group) {
				$roles[(string) $group][] = (string) $role;
			}
		}

		foreach ($roles as $group => $list) {
			sort($list);
			$roles[$group] = $list;
		}

		return $roles;
	}//end rolesPerGroup()

	/**
	 * Update user groups configuration
	 *
	 * The role mapping parts are validated and saved together by RoleGroupMap,
	 * all or nothing.
	 *
	 * @param array $config User groups configuration data
	 *
	 * @return array Result of the update operation
	 * @spec   openspec/specs/settings-service/spec.md
	 * @spec   openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-001-a-nextcloud-admin-shall-map-each-catalogue-role-onto-groups-of-their-choice
	 */
	#[Override]
	public function updateUserGroupsConfig(array $config): array {
		try {
			$results = $this->updateRoleLists(config: $config);

			$roleMapping = $this->updateRoleMapping(config: $config);
			if ($roleMapping !== null) {
				$results['roleMapping'] = $roleMapping;
			}

			return $this->userGroupsUpdateResult(results: $results);
		} catch (\Exception $e) {
			$this->logger->error('Failed to update user groups config', ['exception' => $e->getMessage(), 'config' => $config]);
			return ['success' => false, 'message' => 'Failed to update user groups config: ' . $e->getMessage()];
		}
	}//end updateUserGroupsConfig()

	/**
	 * Saves the generic, organization admin and super user group lists the config holds.
	 *
	 * @param array $config User groups configuration data.
	 *
	 * @return array The update result per list that was in the config.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function updateRoleLists(array $config): array {
		$results = [];

		if (isset($config['generic']) === true) {
			$results['generic'] = $this->updateGenericUserGroups(groups: $config['generic']);
		}

		if (isset($config['organizationAdmin']) === true) {
			$results['organizationAdmin'] = $this->updateOrganizationAdminGroups(groups: $config['organizationAdmin']);
		}

		if (isset($config['superUser']) === true) {
			$results['superUser'] = $this->updateSuperUserGroups(groups: $config['superUser']);
		}

		return $results;
	}//end updateRoleLists()

	/**
	 * Saves the role mapping parts of the config together (RoleGroupMap, all
	 * or nothing) and, when that succeeds, moves members of remapped groups.
	 *
	 * @param array $config User groups configuration data.
	 *
	 * @return array|null RoleGroupMap's result, or null when the config holds no role mapping part.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function updateRoleMapping(array $config): ?array {
		$roleMapKeys = array_intersect_key($config, array_flip(['roleMapping', 'organisationTypeRoles', 'accessReviewIntervalDays']));
		if ($roleMapKeys === []) {
			return null;
		}

		$before = $this->roleGroupMap->sourceGroups();
		$result = $this->roleGroupMap->update(config: $roleMapKeys);
		if ($result['success'] === true) {
			$this->syncRemappedGroups(before: $before, after: $this->roleGroupMap->sourceGroups());
		}

		return $result;
	}//end updateRoleMapping()

	/**
	 * The answer to a user groups update: the failed parts, or the new config.
	 *
	 * @param array $results The result per updated part.
	 *
	 * @return array The update result.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function userGroupsUpdateResult(array $results): array {
		$failed = array_filter($results, static fn($result) => $result['success'] === false);

		if (empty($failed) === false) {
			return ['success' => false, 'message' => 'Some user group updates failed', 'results' => $results];
		}

		return ['success' => true, 'message' => 'User groups configuration updated successfully', 'config' => $this->getUserGroupsConfig()];
	}//end userGroupsUpdateResult()
}//end class
