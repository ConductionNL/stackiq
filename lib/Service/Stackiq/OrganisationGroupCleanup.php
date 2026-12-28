<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Stackiq;

use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\IGroupManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Cleans up after a deleted organisation: removes the Nextcloud group it names.
 *
 * @category  Handler
 * @package   OCA\Stackiq\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/softwarecatalogue-orchestration/spec.md#requirement-the-system-shall-react-to-organisation-createupdatedelete-events-and-sync-to-openregister-req-002
 *
 * @SuppressWarnings(PHPMD.LongVariable)
 * @SuppressWarnings(PHPMD.CamelCaseParameterName)
 */
class OrganisationGroupCleanup {
	/**
	 * Groups a deleted organisation never takes with it, whatever its `group`
	 * property names: Nextcloud's administrators and the roles this app grants
	 * (maintainer, functional administrator). An organisation's `group` keeps
	 * any value it was saved with, so without this list deleting an
	 * organisation that names one of them would remove that role from everyone.
	 */
	private const PROTECTED_GROUPS = ['admin', 'maintainer', 'functioneel-beheerder'];

	/**
	 * OrganisationGroupCleanup constructor.
	 *
	 * @param IGroupManager      $_groupManager Group manager interface
	 * @param ContainerInterface $_container    Container interface
	 * @param IAppManager        $_appManager   App manager interface
	 * @param LoggerInterface    $_logger       Logger interface
	 */
	public function __construct(
		private readonly IGroupManager $_groupManager,
		private readonly ContainerInterface $_container,
		private readonly IAppManager $_appManager,
		private readonly LoggerInterface $_logger,
	) {
	}//end __construct()

	/**
	 * Gets the OpenRegister ObjectService if available.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface
	 *
	 * @throws RuntimeException If the service is not available
	 */
	private function objectService(): \OCA\OpenRegister\Contract\ObjectServiceInterface {
		if (in_array(needle: 'openregister', haystack: $this->_appManager->getInstalledApps()) === true) {
			return $this->_container->get('OCA\OpenRegister\Service\ObjectService');
		}

		throw new RuntimeException('OpenRegister service is not available.');
	}//end objectService()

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
	public function handle(object $organizationObject): bool {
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
	}//end handle()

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

			$found = $this->objectService()->findAll(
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
}//end class
