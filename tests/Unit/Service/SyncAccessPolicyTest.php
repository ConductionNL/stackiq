<?php

/**
 * Unit tests for SyncAccessPolicy.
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
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\SyncAccessPolicy;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SyncAccessPolicy::class)]
final class SyncAccessPolicyTest extends TestCase
{
    public function testAnonymousAndEmptyUsersAreNotAdministrators(): void
    {
        $groups = $this->createMock(IGroupManager::class);
        $groups->expects($this->never())->method('isAdmin');
        $policy = new SyncAccessPolicy($groups);
        $this->assertFalse($policy->isAdministrator(null));
        $this->assertFalse($policy->isAdministrator(''));
    }

    public function testNextcloudAdminMayViewSync(): void
    {
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('isAdmin')->with('root')->willReturn(true);
        $groups->expects($this->never())->method('isInGroup');
        $this->assertTrue((new SyncAccessPolicy($groups))->mayViewSync('root'));
    }

    public function testFunctionalAdminGroupMemberMayViewSync(): void
    {
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('isAdmin')->willReturn(false);
        $groups->expects($this->once())->method('isInGroup')
            ->with('anna', SyncAccessPolicy::FUNCTIONAL_ADMIN_GROUP)->willReturn(true);
        $this->assertTrue((new SyncAccessPolicy($groups))->mayViewSync('anna'));
    }

    public function testOrdinaryUserMayNotViewSync(): void
    {
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('isAdmin')->willReturn(false);
        $groups->method('isInGroup')->willReturn(false);
        $this->assertFalse((new SyncAccessPolicy($groups))->mayViewSync('bob'));
    }
}
