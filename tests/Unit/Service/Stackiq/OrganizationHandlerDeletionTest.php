<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Stackiq;

use OCA\Stackiq\Service\Stackiq\OrganizationHandler;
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
	private function handler(): OrganizationHandler {
		return new OrganizationHandler(
			$this->groupManager,
			$this->createMock(IUserManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(IAppManager::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end handler()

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
}//end class
