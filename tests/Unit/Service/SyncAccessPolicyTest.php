<?php

/**
 * SyncAccessPolicyTest
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\SyncAccessPolicy;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

/**
 * Tests that only Nextcloud administrators and functional administrators may see the sync.
 *
 * @spec openspec/specs/sync-status-and-progress/spec.md
 */
class SyncAccessPolicyTest extends TestCase {

	/**
	 * A policy over a group manager that answers the given admin and group membership.
	 *
	 * @param bool $isAdmin          Whether the user is a Nextcloud administrator.
	 * @param bool $isFunctionalAdmin Whether the user is in the functional administrator group.
	 *
	 * @return SyncAccessPolicy
	 */
	private function policy(bool $isAdmin, bool $isFunctionalAdmin): SyncAccessPolicy {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn($isAdmin);
		$groups->method('isInGroup')->willReturnCallback(
			fn (string $uid, string $group): bool => ($isFunctionalAdmin === true && $group === SyncAccessPolicy::FUNCTIONAL_ADMIN_GROUP)
		);

		return new SyncAccessPolicy(groupManager: $groups);
	}//end policy()

	/**
	 * A Nextcloud administrator is an administrator.
	 *
	 * @return void
	 */
	public function testANextcloudAdministratorMayViewTheSync(): void {
		$policy = $this->policy(isAdmin: true, isFunctionalAdmin: false);
		$this->assertTrue(condition: $policy->isAdministrator(uid: 'ruben'));
		$this->assertTrue(condition: $policy->mayViewSync(uid: 'ruben'));
	}//end testANextcloudAdministratorMayViewTheSync()

	/**
	 * A member of the functional administrator group is an administrator too.
	 *
	 * @return void
	 */
	public function testAFunctionalAdministratorMayViewTheSync(): void {
		$policy = $this->policy(isAdmin: false, isFunctionalAdmin: true);
		$this->assertTrue(condition: $policy->mayViewSync(uid: 'anna'));
	}//end testAFunctionalAdministratorMayViewTheSync()

	/**
	 * Someone in neither group may not view the sync.
	 *
	 * @return void
	 */
	public function testAnOrdinaryUserMayNotViewTheSync(): void {
		$policy = $this->policy(isAdmin: false, isFunctionalAdmin: false);
		$this->assertFalse(condition: $policy->mayViewSync(uid: 'jan'));
	}//end testAnOrdinaryUserMayNotViewTheSync()

	/**
	 * No user, or an empty user id, is never an administrator, whatever the group manager says.
	 *
	 * @return void
	 */
	public function testNoUserIsNeverAnAdministrator(): void {
		$policy = $this->policy(isAdmin: true, isFunctionalAdmin: true);
		$this->assertFalse(condition: $policy->isAdministrator(uid: null));
		$this->assertFalse(condition: $policy->isAdministrator(uid: ''));
		$this->assertFalse(condition: $policy->mayViewSync(uid: null));
	}//end testNoUserIsNeverAnAdministrator()
}//end class
