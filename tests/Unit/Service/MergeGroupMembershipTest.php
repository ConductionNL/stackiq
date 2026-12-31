<?php

/**
 * Unit tests for MergeGroupMembership: members of a merged organisation's group move to the target group.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/organisation-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\MergeGroupMembership;
use OCA\Stackiq\Service\Stackiq\OrganizationHandler;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Members who are not yet in the target group are added; members already there are left alone.
 */
#[CoversClass(MergeGroupMembership::class)]
class MergeGroupMembershipTest extends TestCase {

	private IGroupManager&MockObject $groups;

	private OrganizationHandler&MockObject $handler;

	private LoggerInterface&MockObject $logger;

	/**
	 * Create the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->groups = $this->createMock(IGroupManager::class);
		$this->handler = $this->createMock(OrganizationHandler::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the service over a map of organisation uuid to its stored object.
	 *
	 * @param array<string, array<string, mixed>> $organisations The stored organisations.
	 *
	 * @return MergeGroupMembership
	 */
	private function service(array $organisations): MergeGroupMembership {
		$find = static function (string $uuid) use ($organisations): ?object {
			if (isset($organisations[$uuid]) === false) {
				return null;
			}

			return new class ($organisations[$uuid]) {
				/**
				 * Hold the stored data.
				 *
				 * @param array<string, mixed> $data The data.
				 */
				public function __construct(private readonly array $data) {
				}

				/**
				 * The stored object.
				 *
				 * @return array<string, mixed>
				 */
				public function getObject(): array {
					return $this->data;
				}
			};
		};

		return new MergeGroupMembership($this->groups, $this->handler, $this->logger, $find);
	}//end service()

	/**
	 * A group with the given members.
	 *
	 * @param array<int, IUser> $members The members.
	 *
	 * @return IGroup&MockObject
	 */
	private function group(array $members): IGroup&MockObject {
		$group = $this->createMock(IGroup::class);
		$group->method('getUsers')->willReturn($members);

		return $group;
	}//end group()

	/**
	 * Only members missing from the target group are added, and every source member is counted.
	 *
	 * @return void
	 */
	public function testMigrateAddsOnlyMissingMembers(): void {
		$alice = $this->createMock(IUser::class);
		$bob = $this->createMock(IUser::class);
		$source = $this->group([$alice, $bob]);
		$target = $this->group([]);
		$target->method('inGroup')->willReturnCallback(static fn (IUser $u): bool => $u === $bob);
		$target->expects($this->once())->method('addUser')->with($alice);
		$this->groups->method('get')->willReturnMap([['src-group', $source], ['tgt-group', $target]]);

		$service = $this->service(['s' => ['group' => 'src-group'], 't' => ['group' => 'tgt-group']]);

		$this->assertSame(2, $service->migrate('s', 't'));
	}//end testMigrateAddsOnlyMissingMembers()

	/**
	 * A source organisation that is gone or has no group moves nobody.
	 *
	 * @return void
	 */
	public function testMigrateWithoutSourceGroupMovesNobody(): void {
		$this->groups->expects($this->never())->method('get');
		$service = $this->service(['nogroup' => ['name' => 'x'], 't' => ['group' => 'g']]);

		$this->assertSame(0, $service->migrate('missing', 't'));
		$this->assertSame(0, $service->migrate('nogroup', 't'));
	}//end testMigrateWithoutSourceGroupMovesNobody()

	/**
	 * When no target group can be found or created, nobody moves and a warning says why.
	 *
	 * @return void
	 */
	public function testMigrateWithoutTargetGroupWarns(): void {
		$source = $this->group([$this->createMock(IUser::class)]);
		$this->groups->method('get')->willReturnMap([['src-group', $source]]);
		$this->handler->method('ensureOrganizationGroup')->willReturn(null);
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('could not resolve/create target group'), ['targetUuid' => 't']);

		$service = $this->service(['s' => ['group' => 'src-group'], 't' => ['name' => 'no group yet']]);

		$this->assertSame(0, $service->migrate('s', 't'));
	}//end testMigrateWithoutTargetGroupWarns()

	/**
	 * A target without a stored group gets one created, and the members move into it.
	 *
	 * @return void
	 */
	public function testMigrateCreatesTheTargetGroupWhenNoneIsStored(): void {
		$alice = $this->createMock(IUser::class);
		$source = $this->group([$alice]);
		$created = $this->group([]);
		$created->method('inGroup')->willReturn(false);
		$created->expects($this->once())->method('addUser')->with($alice);
		$this->groups->method('get')->willReturnMap([['src-group', $source], ['new-group', $created]]);
		$this->handler->expects($this->once())->method('ensureOrganizationGroup')->willReturn('new-group');

		$service = $this->service(['s' => ['group' => 'src-group'], 't' => ['name' => 'fresh']]);

		$this->assertSame(1, $service->migrate('s', 't'));
	}//end testMigrateCreatesTheTargetGroupWhenNoneIsStored()

	/**
	 * Counting reports the source group's members without moving any, and 0 when there is no group.
	 *
	 * @return void
	 */
	public function testCountReportsMembersWithoutMoving(): void {
		$source = $this->group([$this->createMock(IUser::class), $this->createMock(IUser::class), $this->createMock(IUser::class)]);
		$source->expects($this->never())->method('addUser');
		$this->groups->method('get')->willReturnMap([['src-group', $source]]);
		$service = $this->service(['s' => ['group' => 'src-group'], 'none' => []]);

		$this->assertSame(3, $service->count('s'));
		$this->assertSame(0, $service->count('none'));
		$this->assertSame(0, $service->count('unknown'));
	}//end testCountReportsMembersWithoutMoving()
}//end class
