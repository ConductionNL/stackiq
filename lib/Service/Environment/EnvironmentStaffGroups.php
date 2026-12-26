<?php

/**
 * Stackiq environment staff groups.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use InvalidArgumentException;
use OCA\Stackiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The admin setting `environment_staff_groups`: the Nextcloud groups whose
 * members read and write client environments and their events.
 *
 * Saving it rewrites the read, create, update and delete rules of both
 * schemas. An empty or unreadable setting means administrators only (ADR-102:
 * the setting is security relevant, so it fails closed). The register import
 * keeps a stored schema's authorization, so the rule survives upgrades.
 *
 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
 */
class EnvironmentStaffGroups {

	public const KEY = 'environment_staff_groups';

	public const ADMIN = 'admin';

	public const SCHEMAS = ['clientEnvironment', 'environmentEvent', 'environmentCheck', 'availabilityDay', 'backupRun'];

	public const ACTIONS = ['read', 'create', 'update', 'delete'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $appConfig    Holds the setting.
	 * @param IGroupManager   $groupManager Checks that a group exists.
	 * @param IDBConnection   $db           Writes the schemas' authorization.
	 * @param LoggerInterface $logger       The logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IGroupManager $groupManager,
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The configured groups; empty means administrators only.
	 *
	 * @return list<string> Group ids.
	 *
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	public function groups(): array {
		try {
			$stored = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, self::KEY, '[]'), true);
		} catch (Throwable $e) {
			$this->logger->warning('EnvironmentStaffGroups: setting unreadable, administrators only', ['error' => $e->getMessage()]);
			return [];
		}

		return self::clean(groups: $stored);
	}//end groups()

	/**
	 * Whether a user is environment staff: an administrator, or a member of a configured group.
	 *
	 * @param string $uid The user id.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	public function isStaff(string $uid): bool {
		if ($uid === '') {
			return false;
		}

		if ($this->groupManager->isAdmin($uid) === true) {
			return true;
		}

		foreach ($this->groups() as $group) {
			if ($this->groupManager->isInGroup($uid, $group) === true) {
				return true;
			}
		}

		return false;
	}//end isStaff()

	/**
	 * Save the groups and apply them to both schemas.
	 *
	 * @param mixed $groups The group ids.
	 *
	 * @return array{groups: list<string>, schemas: int} The saved groups and how many schemas were rewritten.
	 *
	 * @throws InvalidArgumentException When the value is not a list of existing group ids.
	 *
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	public function save(mixed $groups): array {
		if (is_array($groups) === false || array_is_list($groups) === false) {
			throw new InvalidArgumentException('groups must be a list of group ids');
		}

		$clean = self::clean(groups: $groups);
		foreach ($clean as $group) {
			if ($this->groupManager->groupExists($group) === false) {
				throw new InvalidArgumentException('Group "'.$group.'" does not exist');
			}
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, self::KEY, json_encode($clean, JSON_THROW_ON_ERROR));

		return ['groups' => $clean, 'schemas' => $this->apply(groups: $clean)];
	}//end save()

	/**
	 * The authorization block for a list of groups.
	 *
	 * @param list<string> $groups Group ids; empty means administrators only.
	 *
	 * @return array<string, list<string>> The rule per action.
	 *
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	public static function authorization(array $groups): array {
		$who = $groups;
		if ($who === []) {
			$who = [self::ADMIN];
		}

		return array_fill_keys(self::ACTIONS, $who);
	}//end authorization()

	/**
	 * Unique, trimmed, non-empty strings, in order.
	 *
	 * @param mixed $groups Anything.
	 *
	 * @return list<string> The group ids.
	 *
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	public static function clean(mixed $groups): array {
		if (is_array($groups) === false) {
			return [];
		}

		$clean = [];
		foreach ($groups as $group) {
			if (is_string($group) === true && trim($group) !== '') {
				$clean[] = trim($group);
			}
		}

		return array_values(array_unique($clean));
	}//end clean()

	/**
	 * Write the rule onto the stackiq environment schemas, keeping their other actions.
	 *
	 * @param list<string> $groups The group ids.
	 *
	 * @return integer The number of schemas rewritten.
	 */
	private function apply(array $groups): int {
		$rule  = self::authorization(groups: $groups);
		$count = 0;
		foreach (self::SCHEMAS as $slug) {
			$count += $this->rewrite(slug: $slug, rule: $rule);
		}

		return $count;
	}//end apply()

	/**
	 * Merge the rule into the authorization of every stackiq schema with this slug.
	 *
	 * @param string               $slug The schema slug.
	 * @param array<string, mixed> $rule The rule to merge in.
	 *
	 * @return integer The number of schemas rewritten.
	 */
	private function rewrite(string $slug, array $rule): int {
		$rows = $this->db->executeQuery(
			'SELECT id, `authorization` FROM `*PREFIX*openregister_schemas` WHERE slug = ? AND application = ?',
			[$slug, AppIdentity::APP_ID]
		)->fetchAll();
		foreach ($rows as $row) {
			$this->merge(row: $row, rule: $rule);
		}

		return count($rows);
	}//end rewrite()

	/**
	 * Write the rule over one schema's authorization, keeping its other actions.
	 *
	 * @param array<string, mixed> $row  The schema row (id, authorization).
	 * @param array<string, mixed> $rule The rule to merge in.
	 *
	 * @return void
	 */
	private function merge(array $row, array $rule): void {
		$authorization = json_decode((string) ($row['authorization'] ?? ''), true);
		if (is_array($authorization) === false) {
			$authorization = [];
		}

		$this->db->executeStatement(
			'UPDATE `*PREFIX*openregister_schemas` SET `authorization` = ? WHERE id = ?',
			[json_encode(array_merge($authorization, $rule), JSON_UNESCAPED_SLASHES), $row['id']]
		);
	}//end merge()
}//end class
