<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Stackiq;

use OCA\Stackiq\Service\Stackiq\OrganizationHandler;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests that a deleted organisation takes its Nextcloud group with it.
 *
 * @spec openspec/specs/softwarecatalogue-orchestration/spec.md#requirement-the-system-shall-react-to-organisation-createupdatedelete-events-and-sync-to-openregister-req-002
 */
class OrganizationHandlerDeletionTest extends TestCase {
	/**
	 * @var IGroupManager|MockObject
	 */
	private IGroupManager|MockObject $groupManager;

	/**
	 * Set up the group manager.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->groupManager = $this->createMock(IGroupManager::class);
	}//end setUp()

	/**
	 * The handler under test.
	 *
	 * @return OrganizationHandler
	 */
	private function handler(?array $others = []): OrganizationHandler {
		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		$settings->method('getRegisterIdForObjectType')->willReturn(1);
		$settings->method('getSchemaIdForObjectType')->willReturn(2);
		$objects = $this->createMock(ObjectServiceInterface::class);
		if ($others === null) {
			$objects->method('findAll')->willThrowException(new RuntimeException('register down'));
		} else {
			$objects->method('findAll')->willReturn($others);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => $id === RegisterConfigReaderInterface::class ? $settings : $objects
		);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);

		return new OrganizationHandler(
			$this->groupManager,
			$this->createMock(IUserManager::class),
			$container,
			$apps,
			$this->createMock(LoggerInterface::class)
		);
	}//end handler()

	/**
	 * A stand-in organisation object with a uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return object
	 */
	private function other(string $uuid): object {
		return new class($uuid) {
			public function __construct(private readonly string $uuid) {
			}

			public function getUuid(): string {
				return $this->uuid;
			}
		};
	}//end other()

	/**
	 * An organisation object carrying the given data.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return object
	 */
	private function organisation(array $data): object {
		return new class($data) {
			/**
			 * @param array<string, mixed> $data The object data.
			 */
			public function __construct(private readonly array $data) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->data;
			}

			/**
			 * @return int
			 */
			public function getId(): int {
				return 7;
			}

			/**
			 * @return string
			 */
			public function getUuid(): string {
				return 'uuid-7';
			}
		};
	}//end organisation()

	/**
	 * The group the organisation names is removed.
	 *
	 * @return void
	 */
	public function testTheGroupOfTheDeletedOrganisationIsRemoved(): void {
		$group = $this->createMock(IGroup::class);
		$group->expects($this->once())->method('delete')->willReturn(true);
		$this->groupManager->expects($this->once())->method('get')->with('Gemeente_Utrecht')->willReturn($group);

		$removed = $this->handler()->handleOrganizationDeletion(organizationObject: $this->organisation(data: ['group' => 'Gemeente_Utrecht']));

		$this->assertTrue($removed);
	}//end testTheGroupOfTheDeletedOrganisationIsRemoved()

	/**
	 * A deleted organisation never removes Nextcloud's admin group or a role group
	 * this app grants, even when its `group` property names one.
	 *
	 * @return void
	 */
	public function testAProtectedGroupIsNeverRemoved(): void {
		$this->groupManager->expects($this->never())->method('get');

		foreach (['admin', 'Admin', 'maintainer', 'functioneel-beheerder'] as $groupId) {
			$removed = $this->handler()->handleOrganizationDeletion(organizationObject: $this->organisation(data: ['group' => $groupId]));
			$this->assertFalse($removed, $groupId);
		}
	}//end testAProtectedGroupIsNeverRemoved()

	/**
	 * An organisation without a group needs no clean-up and no group is looked up.
	 *
	 * @return void
	 */
	public function testAnOrganisationWithoutAGroupChangesNothing(): void {
		$this->groupManager->expects($this->never())->method('get');

		$this->assertFalse($this->handler()->handleOrganizationDeletion(organizationObject: $this->organisation(data: ['name' => 'Utrecht'])));
		$this->assertFalse($this->handler()->handleOrganizationDeletion(organizationObject: $this->organisation(data: ['group' => '  '])));
	}//end testAnOrganisationWithoutAGroupChangesNothing()

	/**
	 * A group that is already gone is not an error.
	 *
	 * @return void
	 */
	public function testAGroupThatIsAlreadyGoneIsLeftAlone(): void {
		$this->groupManager->method('get')->willReturn(null);

		$this->assertFalse($this->handler()->handleOrganizationDeletion(organizationObject: $this->organisation(data: ['group' => 'Gone'])));
	}//end testAGroupThatIsAlreadyGoneIsLeftAlone()

	/**
	 * A group that cannot be removed is reported as not removed and does not throw.
	 *
	 * @return void
	 */
	public function testAFailingRemovalIsReportedNotThrown(): void {
		$group = $this->createMock(IGroup::class);
		$group->method('delete')->willThrowException(new RuntimeException('database down'));
		$this->groupManager->method('get')->willReturn($group);

		$this->assertFalse($this->handler()->handleOrganizationDeletion(organizationObject: $this->organisation(data: ['group' => 'Busy'])));
	}//end testAFailingRemovalIsReportedNotThrown()

	/**
	 * A group Nextcloud refuses to delete is reported as not removed.
	 *
	 * @return void
	 */
	public function testARefusedRemovalIsReportedAsNotRemoved(): void {
		$group = $this->createMock(IGroup::class);
		$group->method('delete')->willReturn(false);
		$this->groupManager->method('get')->willReturn($group);

		$this->assertFalse($this->handler()->handleOrganizationDeletion(organizationObject: $this->organisation(data: ['group' => 'admin'])));
	}//end testARefusedRemovalIsReportedAsNotRemoved()

	/**
	 * A group another organisation still names is kept.
	 *
	 * @return void
	 */
	public function testAGroupSharedWithAnotherOrganisationIsKept(): void {
		$group = $this->createMock(IGroup::class);
		$group->expects($this->never())->method('delete');
		$this->groupManager->method('get')->willReturn($group);

		$removed = $this->handler(others: [$this->other('uuid-7'), $this->other('uuid-9')])->handleOrganizationDeletion(organizationObject: $this->organisation(data: ['group' => 'Shared']));

		$this->assertFalse($removed);
	}//end testAGroupSharedWithAnotherOrganisationIsKept()

	/**
	 * When the lookup of other organisations fails, the group is kept.
	 *
	 * @return void
	 */
	public function testAGroupIsKeptWhenSharingCannotBeChecked(): void {
		$group = $this->createMock(IGroup::class);
		$group->expects($this->never())->method('delete');
		$this->groupManager->method('get')->willReturn($group);

		$this->assertFalse($this->handler(others: null)->handleOrganizationDeletion(organizationObject: $this->organisation(data: ['group' => 'Unknown'])));
	}//end testAGroupIsKeptWhenSharingCannotBeChecked()
}//end class
