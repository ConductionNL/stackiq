<?php

/**
 * Unit tests for the organisations the page hands the app shell.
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

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\Stackiq\Service\ShellOrganisations;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The switcher reads the same shape `/api/me` answers, so the initial state
 * must carry the user's own organisations, the active one and `isBeheerder`.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 */
#[CoversClass(\OCA\Stackiq\Service\ShellOrganisations::class)]
class ShellOrganisationsTest extends TestCase {

	/**
	 * An OpenRegister organisation.
	 *
	 * @param string      $uuid The uuid.
	 * @param string      $name The name.
	 * @param int         $id   The id.
	 * @param string|null $slug The slug, or null.
	 *
	 * @return Organisation The organisation.
	 */
	private function organisation(string $uuid, string $name, int $id, ?string $slug): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$organisation->setName($name);
		$organisation->setId($id);
		$organisation->setSlug($slug);
		return $organisation;

	}//end organisation()

	/**
	 * The service with OpenRegister answering through the given callable.
	 *
	 * @param bool          $maintainer Whether the user is in the maintainer group.
	 * @param callable|null $lookup     Returns OpenRegister's organisation service, or throws.
	 * @param int           $warnings   How many warnings must be logged.
	 *
	 * @return ShellOrganisations The service.
	 */
	private function service(bool $maintainer, ?callable $lookup, int $warnings=0): ShellOrganisations {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(
			fn (string $uid, string $group): bool => $uid === 'henk' && $group === 'maintainer' && $maintainer
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		if ($lookup === null) {
			$container->expects($this->never())->method('get');
		} else {
			$container->method('get')->willReturnCallback(
				function (string $id) use ($lookup): object {
					$this->assertSame(expected: OrganisationService::class, actual: $id);
					return $lookup();
				}
			);
		}

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->exactly(count: $warnings))->method('warning');

		return new ShellOrganisations(groupManager: $groups, container: $container, logger: $logger);

	}//end service()

	/**
	 * A user double.
	 *
	 * @return IUser The user `henk`.
	 */
	private function henk(): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('henk');
		return $user;

	}//end henk()

	/**
	 * The user's organisations and the active one, in the `/api/me` shape.
	 *
	 * @return void
	 */
	public function testListsTheUsersOrganisationsAndTheActiveOne(): void {
		$one = $this->organisation(uuid: 'u-1', name: 'Gemeente Oost', id: 7, slug: 'oost');
		$two = $this->organisation(uuid: 'u-2', name: 'Gemeente West & Zo', id: 9, slug: null);

		$organisations = $this->createMock(originalClassName: OrganisationService::class);
		$organisations->method('getActiveOrganisation')->willReturn($two);
		$organisations->method('getUserOrganisations')->willReturn([$one, $two]);

		$result = $this->service(maintainer: true, lookup: fn () => $organisations)->forUser(user: $this->henk());

		$west = ['uuid' => 'u-2', 'name' => 'Gemeente West & Zo', 'id' => '9', 'slug' => 'gemeente-west-zo'];
		$this->assertSame(
			expected: [
				'active'      => $west,
				'all'         => [['uuid' => 'u-1', 'name' => 'Gemeente Oost', 'id' => '7', 'slug' => 'oost'], $west],
				'isBeheerder' => true,
			],
			actual: $result
		);

	}//end testListsTheUsersOrganisationsAndTheActiveOne()

	/**
	 * No active organisation leaves `active` null; not a maintainer is false.
	 *
	 * @return void
	 */
	public function testNoActiveOrganisationAndNoMaintainer(): void {
		$organisations = $this->createMock(originalClassName: OrganisationService::class);
		$organisations->method('getActiveOrganisation')->willReturn(null);
		$organisations->method('getUserOrganisations')->willReturn([]);

		$this->assertSame(
			expected: ['active' => null, 'all' => [], 'isBeheerder' => false],
			actual: $this->service(maintainer: false, lookup: fn () => $organisations)->forUser(user: $this->henk())
		);

	}//end testNoActiveOrganisationAndNoMaintainer()

	/**
	 * An OpenRegister that fails leaves the user single-tenant and logs it,
	 * without a half-filled list.
	 *
	 * @return void
	 */
	public function testAFailingOpenRegisterLeavesNoOrganisations(): void {
		$active        = $this->organisation(uuid: 'u-1', name: 'Oost', id: 7, slug: 'oost');
		$organisations = $this->createMock(originalClassName: OrganisationService::class);
		$organisations->method('getActiveOrganisation')->willReturn($active);
		$organisations->method('getUserOrganisations')->willThrowException(new \RuntimeException('down'));

		$this->assertSame(
			expected: ['active' => null, 'all' => [], 'isBeheerder' => true],
			actual: $this->service(maintainer: true, lookup: fn () => $organisations, warnings: 1)->forUser(user: $this->henk())
		);

	}//end testAFailingOpenRegisterLeavesNoOrganisations()

	/**
	 * Without OpenRegister installed the lookup throws; the page still renders.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheUserHasNoOrganisations(): void {
		$lookup = function (): object {
			throw new \RuntimeException('OCA\OpenRegister\Service\OrganisationService not found');
		};

		$this->assertSame(
			expected: ['active' => null, 'all' => [], 'isBeheerder' => false],
			actual: $this->service(maintainer: false, lookup: $lookup, warnings: 1)->forUser(user: $this->henk())
		);

	}//end testWithoutOpenRegisterTheUserHasNoOrganisations()

	/**
	 * Without a signed-in user nothing is looked up.
	 *
	 * @return void
	 */
	public function testNoUserHasNothing(): void {
		$this->assertSame(
			expected: ['active' => null, 'all' => [], 'isBeheerder' => false],
			actual: $this->service(maintainer: true, lookup: null)->forUser(user: null)
		);

	}//end testNoUserHasNothing()
}//end class
