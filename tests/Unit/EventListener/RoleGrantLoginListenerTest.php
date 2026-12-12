<?php

/**
 * Unit tests for RoleGrantLoginListener.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\Stackiq\EventListener\RoleGrantLoginListener;
use OCA\Stackiq\Service\RoleGrantSync;
use OCA\Stackiq\Service\RoleGroupMap;
use OCP\EventDispatcher\Event;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\User\Events\UserLoggedInEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Sign-in syncs the person's role groups, once the role groups are seeded.
 *
 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
 */
#[CoversClass(RoleGrantLoginListener::class)]
final class RoleGrantLoginListenerTest extends TestCase {

	/**
	 * The sync double.
	 *
	 * @var RoleGrantSync&MockObject
	 */
	private RoleGrantSync&MockObject $sync;

	/**
	 * The role map double.
	 *
	 * @var RoleGroupMap&MockObject
	 */
	private RoleGroupMap&MockObject $roleGroupMap;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The signing-in user.
	 *
	 * @var IUser&MockObject
	 */
	private IUser&MockObject $user;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->sync = $this->createMock(originalClassName: RoleGrantSync::class);
		$this->roleGroupMap = $this->createMock(originalClassName: RoleGroupMap::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->user = $this->createMock(originalClassName: IUser::class);
		$this->user->method('getUID')->willReturn('ann');
	}//end setUp()

	/**
	 * The listener under test.
	 *
	 * @return RoleGrantLoginListener
	 */
	private function listener(): RoleGrantLoginListener {
		return new RoleGrantLoginListener(roleGrantSync: $this->sync, roleGroupMap: $this->roleGroupMap, logger: $this->logger);
	}//end listener()

	/**
	 * A real sign-in event syncs that user.
	 *
	 * @return void
	 */
	public function testASignInSyncsTheUser(): void {
		$this->roleGroupMap->method('grantsSeeded')->willReturn(true);
		$this->sync->expects($this->once())->method('syncCatalogueUser')->with(
			$this->identicalTo(value: $this->user)
		)->willReturn(['added' => [], 'removed' => []]);

		$this->listener()->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
	}//end testASignInSyncsTheUser()

	/**
	 * Before the role groups are seeded a sign-in changes nothing.
	 *
	 * @return void
	 */
	public function testNothingIsSyncedBeforeTheSeeding(): void {
		$this->roleGroupMap->method('grantsSeeded')->willReturn(false);
		$this->sync->expects($this->never())->method('syncCatalogueUser');

		$this->listener()->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
	}//end testNothingIsSyncedBeforeTheSeeding()

	/**
	 * A failing sync is logged and does not stop the sign-in.
	 *
	 * @return void
	 */
	public function testAFailingSyncIsLoggedAndSwallowed(): void {
		$this->roleGroupMap->method('grantsSeeded')->willReturn(true);
		$this->sync->method('syncCatalogueUser')->willThrowException(new RuntimeException('register down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'RoleGrantLoginListener: role groups not synced at sign-in',
			['username' => 'ann', 'error' => 'register down']
		);

		$this->listener()->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
	}//end testAFailingSyncIsLoggedAndSwallowed()

	/**
	 * Any other event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$this->roleGroupMap->expects($this->never())->method('grantsSeeded');
		$this->sync->expects($this->never())->method('syncCatalogueUser');

		$this->listener()->handle(new Event());
	}//end testAnotherEventIsIgnored()

	/**
	 * A listener that remembers sign-ins in an in-memory cache.
	 *
	 * @param IGroupManager $groupManager The group manager double.
	 * @param array         $store        The cache contents, shared between listeners.
	 *
	 * @return RoleGrantLoginListener
	 */
	private function rememberingListener(IGroupManager $groupManager, array &$store): RoleGrantLoginListener {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturnCallback(static fn (string $key) => ($store[$key] ?? null));
		$cache->method('set')->willReturnCallback(
			static function (string $key, mixed $value) use (&$store): bool {
				$store[$key] = $value;
				return true;
			}
		);
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($cache);

		return new RoleGrantLoginListener(
			roleGrantSync: $this->sync,
			roleGroupMap: $this->roleGroupMap,
			logger: $this->logger,
			groupManager: $groupManager,
			cacheFactory: $factory
		);
	}//end rememberingListener()

	/**
	 * A group manager double that answers the given group ids, one list per call.
	 *
	 * @param array<int, list<string>> $answers The group ids per call; the last one repeats.
	 *
	 * @return IGroupManager&MockObject
	 */
	private function groupManager(array $answers): IGroupManager&MockObject {
		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$call = 0;
		$groupManager->method('getUserGroups')->willReturnCallback(
			function () use (&$call, $answers): array {
				$ids = $answers[min($call, count($answers) - 1)];
				$call++;
				return array_map(
					function (string $gid): IGroup {
						$group = $this->createMock(originalClassName: IGroup::class);
						$group->method('getGID')->willReturn($gid);
						return $group;
					},
					$ids
				);
			}
		);

		return $groupManager;
	}//end groupManager()

	/**
	 * A second sign-in with the same groups within the window does not sync again.
	 *
	 * API clients sign in with basic auth on every request; each one used to
	 * look the contact person up in OpenRegister.
	 *
	 * @return void
	 */
	public function testARepeatedSignInWithTheSameGroupsSyncsOnce(): void {
		$this->roleGroupMap->method('grantsSeeded')->willReturn(true);
		$this->sync->expects($this->once())->method('syncCatalogueUser')->willReturn(null);
		$store = [];
		$groupManager = $this->groupManager(answers: [['Inkoop', 'admin']]);

		$this->rememberingListener(groupManager: $groupManager, store: $store)->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
		$this->rememberingListener(groupManager: $groupManager, store: $store)->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
	}//end testARepeatedSignInWithTheSameGroupsSyncsOnce()

	/**
	 * A sign-in after the person's groups changed syncs again.
	 *
	 * @return void
	 */
	public function testASignInAfterAGroupChangeSyncsAgain(): void {
		$this->roleGroupMap->method('grantsSeeded')->willReturn(true);
		$this->sync->expects($this->exactly(count: 2))->method('syncCatalogueUser')->willReturn(null);
		$store = [];
		// First sign-in: remembered as [inkoop]; second sign-in reads [] (left Inkoop).
		$groupManager = $this->groupManager(answers: [['Inkoop'], ['Inkoop'], []]);

		$this->rememberingListener(groupManager: $groupManager, store: $store)->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
		$this->rememberingListener(groupManager: $groupManager, store: $store)->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
	}//end testASignInAfterAGroupChangeSyncsAgain()

	/**
	 * The groups are remembered as they are after the sync, so the role groups it added count.
	 *
	 * @return void
	 */
	public function testTheGroupsAreRememberedAfterTheSync(): void {
		$this->roleGroupMap->method('grantsSeeded')->willReturn(true);
		$this->sync->expects($this->once())->method('syncCatalogueUser')->willReturn(['added' => ['gebruik-beheerder'], 'removed' => []]);
		$store = [];
		// Before the sync [inkoop]; the sync adds gebruik-beheerder; later sign-ins see both.
		$groupManager = $this->groupManager(answers: [['Inkoop'], ['Inkoop', 'gebruik-beheerder']]);

		$this->rememberingListener(groupManager: $groupManager, store: $store)->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
		$this->rememberingListener(groupManager: $groupManager, store: $store)->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
	}//end testTheGroupsAreRememberedAfterTheSync()

	/**
	 * A failed sync is not remembered, so the next sign-in tries again.
	 *
	 * @return void
	 */
	public function testAFailedSyncIsNotRemembered(): void {
		$this->roleGroupMap->method('grantsSeeded')->willReturn(true);
		$this->sync->expects($this->exactly(count: 2))->method('syncCatalogueUser')->willThrowException(new RuntimeException('register down'));
		$store = [];
		$groupManager = $this->groupManager(answers: [['Inkoop']]);

		$this->rememberingListener(groupManager: $groupManager, store: $store)->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
		$this->rememberingListener(groupManager: $groupManager, store: $store)->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
		$this->assertSame(expected: [], actual: $store);
	}//end testAFailedSyncIsNotRemembered()

	/**
	 * Without a cache every sign-in syncs, as before.
	 *
	 * @return void
	 */
	public function testWithoutACacheEverySignInSyncs(): void {
		$this->roleGroupMap->method('grantsSeeded')->willReturn(true);
		$this->sync->expects($this->exactly(count: 2))->method('syncCatalogueUser')->willReturn(null);
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(false);
		$factory->expects($this->never())->method('createDistributed');
		$listener = new RoleGrantLoginListener(
			roleGrantSync: $this->sync,
			roleGroupMap: $this->roleGroupMap,
			logger: $this->logger,
			groupManager: $this->groupManager(answers: [['Inkoop']]),
			cacheFactory: $factory
		);

		$listener->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
		$listener->handle(new UserLoggedInEvent($this->user, 'ann', null, false));
	}//end testWithoutACacheEverySignInSyncs()
}//end class
