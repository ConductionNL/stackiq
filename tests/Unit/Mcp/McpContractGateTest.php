<?php

/**
 * Unit tests for McpContractGate.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Mcp
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Mcp;

use OCA\Stackiq\Kernel\Contracts\ContractApprovalServiceInterface;
use OCA\Stackiq\Mcp\McpAdminGate;
use OCA\Stackiq\Mcp\McpContractGate;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(McpContractGate::class)]
final class McpContractGateTest extends TestCase
{
    private function gate(?IUser $user, ContractApprovalServiceInterface $approvals, IGroupManager $groups, IConfig $config): McpContractGate
    {
        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturn($user);

        return new McpContractGate(new McpAdminGate($session, $groups), $approvals, $groups, $config);
    }

    public function testSignedOutCallerIsRefusedWithoutAskingTheApprovalService(): void
    {
        $approvals = $this->createMock(ContractApprovalServiceInterface::class);
        $approvals->expects($this->never())->method('authorizeSubmit');

        $result = $this->gate(null, $approvals, $this->createMock(IGroupManager::class), $this->createMock(IConfig::class))->authorise('c-1');

        $this->assertSame('unauthenticated', $result['error']);
        $this->assertTrue($result['isError']);
    }

    public function testApprovalServiceGetsTheCallersGroupsAndActiveOrganisation(): void
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('anna');
        $groupA = $this->createMock(IGroup::class);
        $groupA->method('getGID')->willReturn('sales');
        $groupB = $this->createMock(IGroup::class);
        $groupB->method('getGID')->willReturn('legal');
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('getUserGroups')->with($user)->willReturn(['k1' => $groupA, 'k2' => $groupB]);
        $config = $this->createMock(IConfig::class);
        $config->method('getUserValue')->with('anna', 'core', 'organisation')->willReturn('org-9');
        $approvals = $this->createMock(ContractApprovalServiceInterface::class);
        $approvals->expects($this->once())->method('authorizeSubmit')
            ->with('c-1', ['sales', 'legal'], 'org-9')
            ->willReturn(true);

        $this->assertNull($this->gate($user, $approvals, $groups, $config)->authorise('c-1'));
    }

    public function testCallerWithoutPermissionIsRefusedAsForbidden(): void
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('bob');
        $groups = $this->createMock(IGroupManager::class);
        $groups->method('getUserGroups')->willReturn([]);
        $config = $this->createMock(IConfig::class);
        $config->method('getUserValue')->willReturn('');
        $approvals = $this->createMock(ContractApprovalServiceInterface::class);
        $approvals->method('authorizeSubmit')->willReturn(false);

        $result = $this->gate($user, $approvals, $groups, $config)->authorise('c-2');

        $this->assertSame('forbidden', $result['error']);
    }
}
