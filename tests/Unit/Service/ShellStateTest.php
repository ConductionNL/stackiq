<?php

/**
 * Unit tests for the initial state the page hands the app shell.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ShellCatalogue;
use OCA\Stackiq\Service\ShellOrganisations;
use OCA\Stackiq\Service\ShellPermissions;
use OCA\Stackiq\Service\ShellState;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The shell reads `permissions` and `organisations` by name.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @covers \OCA\Stackiq\Service\ShellState
 * @uses   \OCA\Stackiq\Service\ShellPermissions
 * @uses   \OCA\Stackiq\Service\ShellOrganisations
 * @uses   \OCA\Stackiq\Service\ShellCatalogue
 * @uses   \OCA\Stackiq\Service\SyncAccessPolicy
 */
class ShellStateTest extends TestCase {

	/**
	 * Without the organisations service only the permissions are provided.
	 *
	 * @return void
	 */
	public function testOnlyThePermissionsWithoutOrganisations(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('getUserGroups')->willReturn([]);

		$state = new ShellState(permissions: new ShellPermissions(groupManager: $groups));

		$this->assertSame(expected: ['permissions' => []], actual: $state->forUser(user: null));

	}//end testOnlyThePermissionsWithoutOrganisations()

	/**
	 * With it, the organisations follow the permissions.
	 *
	 * @return void
	 */
	public function testThePermissionsThenTheOrganisations(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('henk');
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('getUserGroups')->willReturn([]);
		$groups->method('isInGroup')->willReturn(true);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no OpenRegister'));

		$state = new ShellState(
			permissions: new ShellPermissions(groupManager: $groups),
			organisations: new ShellOrganisations(
				groupManager: $groups,
				container: $container,
				logger: $this->createMock(originalClassName: LoggerInterface::class)
			)
		);

		$this->assertSame(
			expected: [
				'permissions'   => ['user'],
				'organisations' => ['active' => null, 'all' => [], 'isBeheerder' => true],
			],
			actual: $state->forUser(user: $user)
		);

	}//end testThePermissionsThenTheOrganisations()

	/**
	 * With the catalogue service a signed-in user also gets `catalogue`;
	 * without a user nothing is looked up.
	 *
	 * @return void
	 */
	public function testTheCatalogueForASignedInUserOnly(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('henk');
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('getUserGroups')->willReturn([]);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no OpenRegister'));

		$state = new ShellState(
			permissions: new ShellPermissions(groupManager: $groups),
			catalogue: new ShellCatalogue(container: $container, logger: $this->createMock(originalClassName: LoggerInterface::class))
		);

		$this->assertSame(expected: ['permissions' => ['user'], 'catalogue' => null], actual: $state->forUser(user: $user));
		$this->assertSame(expected: ['permissions' => []], actual: $state->forUser(user: null));

	}//end testTheCatalogueForASignedInUserOnly()
}//end class
