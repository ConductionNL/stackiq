<?php

/**
 * Stackiq EnvironmentStaffAccess
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use OCA\Stackiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The staff groups that read and write client environments.
 *
 * The admin setting `environment_staff_groups` names them. It is
 * security-relevant (ADR-102): empty means administrators only, never
 * everyone. The groups reach OpenRegister by being written into the
 * authorization of the environment schemas; apply() does that after a
 * change, after the register import and on an hourly reconcile.
 *
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
 */
class EnvironmentStaffAccess {

	/**
	 * The app config key holding the staff groups, a JSON list.
	 */
	public const CONFIG_KEY = 'environment_staff_groups';

	/**
	 * The app config key holding the groups last written into the schemas.
	 */
	public const APPLIED_KEY = 'environment_staff_groups_applied';

	/**
	 * The schemas stackiq owns for environments: only administrators and the staff groups.
	 *
	 * @var list<string>
	 */
	public const OWN_SCHEMAS = ['environment', 'environmentEvent', 'environmentCheck', 'availabilityDay', 'backupRun'];

	/**
	 * The groups the maintenance window declares itself; apply() never removes them.
	 *
	 * @var list<string>
	 */
	private const WINDOW_GROUPS = ['admin', 'public', 'software-catalog-admins', 'aanbod-beheerder'];

	/**
	 * The match that keeps a public read on product windows only.
	 *
	 * @var array<string, array<string, bool>>
	 */
	public const PRODUCT_ONLY = ['environment' => ['$exists' => false]];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $config    The app config.
	 * @param IGroupManager      $groups    The group manager.
	 * @param IDBConnection      $db        The database, for the stored schema rows.
	 * @param ContainerInterface $container The container, for OpenRegister's schema mapper.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly IGroupManager $groups,
		private readonly IDBConnection $db,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The staff groups; an empty or broken setting is no groups.
	 *
	 * @return list<string>
	 */
	public function groups(): array {
		$stored = $this->config->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, '');
		if ($stored === '') {
			// ADR-102: no staff groups configured means administrators only.
			return [];
		}

		return self::cleanGroups(groups: json_decode($stored, true));
	}//end groups()

	/**
	 * Store the staff groups and write them into the schemas.
	 *
	 * @param array<int, mixed> $groups The group ids.
	 *
	 * @return array{groups: list<string>, unknown: list<string>}
	 *
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	public function setGroups(array $groups): array {
		$known   = [];
		$unknown = [];
		foreach (self::cleanGroups(groups: $groups) as $group) {
			if ($this->groups->groupExists($group) === true) {
				$known[] = $group;
				continue;
			}

			$unknown[] = $group;
		}

		$this->config->setValueString(AppIdentity::APP_ID, self::CONFIG_KEY, json_encode($known, JSON_THROW_ON_ERROR));
		$this->apply();

		return ['groups' => $known, 'unknown' => $unknown];
	}//end setGroups()

	/**
	 * Whether a user is staff: an administrator, or a member of a staff group.
	 *
	 * @param IUser|null $user The user.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-c-only-staff-read-the-summary
	 */
	public function isStaff(?IUser $user): bool {
		if ($user === null) {
			return false;
		}

		$uid = $user->getUID();
		if ($this->groups->isAdmin($uid) === true) {
			return true;
		}

		foreach ($this->groups() as $group) {
			if ($this->groups->isInGroup($uid, $group) === true) {
				return true;
			}
		}

		return false;
	}//end isStaff()

	/**
	 * Write the staff groups into the authorization of the environment schemas.
	 *
	 * @return integer The number of schemas rewritten.
	 *
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	public function apply(): int {
		$groups   = $this->groups();
		$previous = self::cleanGroups(groups: json_decode($this->config->getValueString(AppIdentity::APP_ID, self::APPLIED_KEY, '[]'), true));
		$written  = 0;
		foreach (array_merge(self::OWN_SCHEMAS, ['maintenanceWindow']) as $slug) {
			if ($this->rewrite(slug: $slug, groups: $groups, previous: $previous) === true) {
				$written++;
			}
		}

		$this->config->setValueString(AppIdentity::APP_ID, self::APPLIED_KEY, json_encode($groups, JSON_THROW_ON_ERROR));
		return $written;
	}//end apply()

	/**
	 * The authorization of one schema with the staff groups in it.
	 *
	 * Stackiq's own environment schemas get exactly administrators plus the
	 * staff groups. The maintenance window keeps what it declares; groups
	 * written earlier and no longer staff are taken out.
	 *
	 * @param string               $slug          The schema slug.
	 * @param array<string, mixed> $authorization The stored authorization.
	 * @param list<string>         $groups        The staff groups.
	 * @param list<string>         $previous      The staff groups written last time.
	 *
	 * @return array<string, mixed>
	 */
	public static function authorizationFor(string $slug, array $authorization, array $groups, array $previous): array {
		if (in_array($slug, self::OWN_SCHEMAS, true) === true) {
			$authorization = ['create' => ['admin'], 'read' => [['group' => 'admin', 'crossOrganisation' => true]], 'update' => ['admin'], 'delete' => ['admin']];
			$previous      = [];
		}

		if ($slug === 'maintenanceWindow') {
			$authorization['read'] = self::productOnlyPublicRead(read: (array) ($authorization['read'] ?? []));
		}

		$stale = array_values(array_diff($previous, $groups, self::WINDOW_GROUPS));
		foreach (['create', 'read', 'update', 'delete'] as $action) {
			$entries = [];
			foreach ((array) ($authorization[$action] ?? []) as $entry) {
				if (in_array(self::groupOf(entry: $entry), $stale, true) === false) {
					$entries[] = $entry;
				}
			}

			foreach ($groups as $group) {
				if (in_array($group, array_map([self::class, 'groupOf'], $entries), true) === false) {
					$entries[] = ($action === 'read') ? ['group' => $group, 'crossOrganisation' => true] : $group;
				}
			}

			$authorization[$action] = $entries;
		}

		return $authorization;
	}//end authorizationFor()

	/**
	 * The window's read entries with every public entry limited to product windows.
	 *
	 * An existing install keeps its stored authorization on re-import, so the
	 * unconditional public read the window had before is narrowed here: a
	 * window on a client environment is never public.
	 *
	 * @param array<int, mixed> $read The stored read entries.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-005-the-operator-plans-a-maintenance-window-on-one-client-environment
	 */
	public static function productOnlyPublicRead(array $read): array {
		$narrowed = [];
		foreach ($read as $entry) {
			if (self::groupOf(entry: $entry) === 'public') {
				$entry = ['group' => 'public', 'crossOrganisation' => true, 'match' => array_merge((array) (is_array($entry) === true ? ($entry['match'] ?? []) : []), self::PRODUCT_ONLY)];
			}

			$narrowed[] = $entry;
		}

		return $narrowed;
	}//end productOnlyPublicRead()

	/**
	 * Rewrite one schema's stored authorization when it differs.
	 *
	 * @param string       $slug     The schema slug.
	 * @param list<string> $groups   The staff groups.
	 * @param list<string> $previous The staff groups written last time.
	 *
	 * @return bool True when the row was rewritten.
	 */
	private function rewrite(string $slug, array $groups, array $previous): bool {
		try {
			$mapper = $this->container->get('OCA\OpenRegister\Db\SchemaMapper');
			$schema = $mapper->findByApplicationAndSlug($slug, AppIdentity::APP_ID);
		} catch (Throwable $e) {
			return false;
		}

		if ($schema === null) {
			return false;
		}

		$stored  = (array) ($schema->getAuthorization() ?? []);
		$desired = self::authorizationFor(slug: $slug, authorization: $stored, groups: $groups, previous: $previous);
		if ($desired === $stored) {
			return false;
		}

		$schema->setAuthorization($desired);
		try {
			$mapper->update($schema);
			return true;
		} catch (Throwable $e) {
			$this->logger->info('EnvironmentStaffAccess: the schema mapper refused the update, writing the row', ['slug' => $slug, 'error' => $e->getMessage()]);
		}

		try {
			$this->db->executeStatement(
				'UPDATE `*PREFIX*openregister_schemas` SET `authorization` = ? WHERE id = ?',
				[json_encode($desired, JSON_UNESCAPED_SLASHES), $schema->getId()]
			);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning('EnvironmentStaffAccess: could not write the staff groups into the schema', ['slug' => $slug, 'error' => $e->getMessage()]);
			return false;
		}
	}//end rewrite()

	/**
	 * The group an authorization entry names.
	 *
	 * @param mixed $entry The entry: a group id or `{group, ...}`.
	 *
	 * @return string
	 */
	public static function groupOf(mixed $entry): string {
		if (is_string($entry) === true) {
			return $entry;
		}

		if (is_array($entry) === true && is_string($entry['group'] ?? null) === true) {
			return $entry['group'];
		}

		return '';
	}//end groupOf()

	/**
	 * Unique, trimmed, non-empty group ids from a stored or posted value.
	 *
	 * @param mixed $groups The value.
	 *
	 * @return list<string>
	 */
	public static function cleanGroups(mixed $groups): array {
		$clean = [];
		foreach ((is_array($groups) === true ? $groups : []) as $group) {
			if (is_string($group) === false) {
				continue;
			}

			$group = trim($group);
			if ($group !== '' && $group !== 'public' && in_array($group, $clean, true) === false) {
				$clean[] = $group;
			}
		}

		return $clean;
	}//end cleanGroups()
}//end class
