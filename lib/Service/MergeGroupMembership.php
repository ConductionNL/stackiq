<?php

/**
 * Organisation merge — Nextcloud group membership.
 *
 * Extracted from `MergeOrganisatieService` to keep that class's method count
 * under the project's PHPMD threshold.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/organisation-merge/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\Stackiq\Service\Stackiq\OrganizationHandler;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;

/**
 * Counts and moves the members of a source organisation's Nextcloud group to
 * the target organisation's group.
 *
 * @spec openspec/specs/organisation-merge/spec.md#requirement-nc-group-membership-must-be-migrated-from-source-to-target
 */
final class MergeGroupMembership {
	/**
	 * Finds an organisation entity by uuid, or null.
	 *
	 * @var callable(string): ?object
	 */
	private $findOrganisation;

	/**
	 * Constructor.
	 *
	 * @param IGroupManager       $groupManager        Nextcloud groups.
	 * @param OrganizationHandler $organizationHandler Ensures the target organisation's group.
	 * @param LoggerInterface     $logger              Logger.
	 * @param callable            $findOrganisation    Finds an organisation entity by uuid, or null.
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly OrganizationHandler $organizationHandler,
		private readonly LoggerInterface $logger,
		callable $findOrganisation,
	) {
		$this->findOrganisation = $findOrganisation;
	}//end __construct()

	/**
	 * Migrate Nextcloud group membership from the source organisation's
	 * group to the target organisation's group. Idempotent — a user already
	 * in the target group is skipped without error.
	 *
	 * @param string $sourceUuid The source organisation UUID.
	 * @param string $targetUuid The target organisation UUID.
	 *
	 * @return int The number of source-group members processed.
	 *
	 * @spec openspec/specs/organisation-merge/spec.md#requirement-nc-group-membership-must-be-migrated-from-source-to-target
	 */
	public function migrate(string $sourceUuid, string $targetUuid): int {
		$sourceGroup = $this->resolveSourceGroup(sourceUuid: $sourceUuid);
		if ($sourceGroup === null) {
			return 0;
		}

		$targetGroup = $this->resolveTargetGroup(targetUuid: $targetUuid);
		if ($targetGroup === null) {
			$this->logger->warning(
				'MergeOrganisatieService: could not resolve/create target group for membership migration',
				['targetUuid' => $targetUuid]
			);
			return 0;
		}

		$members = $sourceGroup->getUsers();
		foreach ($members as $user) {
			if ($targetGroup->inGroup($user) === false) {
				$targetGroup->addUser($user);
			}
		}

		return count($members);
	}//end migrate()

	/**
	 * Count the source organisation's NC group members (for dry-run's
	 * `groupMembers` count) without migrating anything.
	 *
	 * @param string $sourceUuid The source organisation UUID.
	 *
	 * @return int The number of source-group members.
	 *
	 * @spec openspec/specs/organisation-merge/spec.md#requirement-the-system-shall-preview-a-merge-with-per-relation-type-counts-before-any-write
	 */
	public function count(string $sourceUuid): int {
		$sourceGroup = $this->resolveSourceGroup(sourceUuid: $sourceUuid);
		if ($sourceGroup === null) {
			return 0;
		}

		return count($sourceGroup->getUsers());
	}//end count()

	/**
	 * Resolve the source organisation's NC group, if any.
	 *
	 * @param string $sourceUuid The source organisation UUID.
	 *
	 * @return \OCP\IGroup|null The source group, or null when unresolvable.
	 */
	private function resolveSourceGroup(string $sourceUuid): ?\OCP\IGroup {
		$sourceEntity = ($this->findOrganisation)($sourceUuid);
		if ($sourceEntity === null) {
			return null;
		}

		$sourceGroupId = $sourceEntity->getObject()['group'] ?? null;
		if (empty($sourceGroupId) === true) {
			return null;
		}

		return $this->groupManager->get($sourceGroupId);
	}//end resolveSourceGroup()

	/**
	 * Resolve (or, via `OrganizationHandler`, create) the target
	 * organisation's NC group.
	 *
	 * @param string $targetUuid The target organisation UUID.
	 *
	 * @return \OCP\IGroup|null The target group, or null when unresolvable.
	 */
	private function resolveTargetGroup(string $targetUuid): ?\OCP\IGroup {
		$targetEntity = ($this->findOrganisation)($targetUuid);
		if ($targetEntity === null) {
			return null;
		}

		$targetData = $targetEntity->getObject();

		return $this->storedTargetGroup(targetData: $targetData)
			?? $this->ensuredTargetGroup(targetEntity: $targetEntity, targetData: $targetData);
	}//end resolveTargetGroup()

	/**
	 * The NC group the target organisation stores, when it exists.
	 *
	 * @param array $targetData The target organisation's data.
	 *
	 * @return \OCP\IGroup|null The group, or null when none is stored or it does not exist.
	 */
	private function storedTargetGroup(array $targetData): ?\OCP\IGroup {
		$targetGroupId = $targetData['group'] ?? null;
		if (empty($targetGroupId) === true) {
			return null;
		}

		return $this->groupManager->get($targetGroupId);
	}//end storedTargetGroup()

	/**
	 * The target organisation's NC group as `OrganizationHandler` ensures it.
	 *
	 * @param object $targetEntity The target organisation.
	 * @param array  $targetData   Its data.
	 *
	 * @return \OCP\IGroup|null The group, or null when unresolvable.
	 */
	private function ensuredTargetGroup(object $targetEntity, array $targetData): ?\OCP\IGroup {
		$targetGroupId = $this->organizationHandler->ensureOrganizationGroup(organizationObject: $targetEntity, objectData: $targetData);
		if ($targetGroupId === null) {
			return null;
		}

		return $this->groupManager->get($targetGroupId);
	}//end ensuredTargetGroup()
}//end class
