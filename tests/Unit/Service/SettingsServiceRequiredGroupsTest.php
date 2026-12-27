<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://stackiq.app
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The required user groups: a missing group is created, an existing one is kept, and the role groups are stored.
 */
final class SettingsServiceRequiredGroupsTest extends TestCase {

	/**
	 * Run the private group creation with the given group manager.
	 *
	 * @param IGroupManager     $groups The group manager.
	 * @param RoleGroupSettings $roles  The role group settings.
	 *
	 * @return void
	 */
	private function createGroups(IGroupManager $groups, RoleGroupSettings $roles): void {
		$service = new SettingsService(
			$this->createMock(CatalogueLocator::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(IRequest::class),
			$roles,
			$this->createMock(ContainerInterface::class),
			$this->createMock(IAppManager::class),
			$this->createMock(LoggerInterface::class),
			$groups,
			$this->createMock(IL10N::class),
			$this->createMock(EmailSettings::class)
		);

		(new \ReflectionMethod(SettingsService::class, 'createRequiredUserGroups'))->invoke($service);
	}//end createGroups()

	/**
	 * Only the groups that do not exist yet are created, and the default role groups are stored once.
	 *
	 * @return void
	 */
	public function testOnlyMissingGroupsAreCreatedAndTheRoleGroupsAreStored(): void {
		$required = (new \ReflectionClassConstant(SettingsService::class, 'REQUIRED_USER_GROUPS'))->getValue();
		$groups   = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturnCallback(static fn (string $id): bool => $id === 'admin' || $id === array_key_first($required));

		$created = [];
		$groups->method('createGroup')->willReturnCallback(
			function (string $id) use (&$created): IGroup {
				$created[] = $id;
				return $this->createMock(IGroup::class);
			}
		);

		$roles = $this->createMock(RoleGroupSettings::class);
		$roles->expects($this->once())->method('setGenericUserGroups')->with(['software-catalog-users']);
		$roles->expects($this->once())->method('setOrganizationAdminGroups')->with([]);
		$roles->expects($this->once())->method('setSuperUserGroups')->with(['admin', 'software-catalog-admins']);

		$this->createGroups(groups: $groups, roles: $roles);

		$this->assertSame(array_slice(array_keys($required), 1), $created);
	}//end testOnlyMissingGroupsAreCreatedAndTheRoleGroupsAreStored()

	/**
	 * A failure is rethrown as a RuntimeException that names the cause.
	 *
	 * @return void
	 */
	public function testAFailureIsRethrownWithItsCause(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willThrowException(new \Exception('backend down'));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Failed to create required user groups: backend down');

		$this->createGroups(groups: $groups, roles: $this->createMock(RoleGroupSettings::class));
	}//end testAFailureIsRethrownWithItsCause()
}//end class
