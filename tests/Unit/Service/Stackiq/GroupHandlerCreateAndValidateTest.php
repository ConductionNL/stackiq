<?php

/**
 * Tests for GroupHandler::createGroupIfNotExists() and validateGroups().
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/sc-handlers/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Stackiq;

use OCA\Stackiq\Service\Stackiq\GroupHandler;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins how GroupHandler creates a missing group and validates group names.
 */
#[CoversClass(\OCA\Stackiq\Service\Stackiq\GroupHandler::class)]
final class GroupHandlerCreateAndValidateTest extends TestCase {

	/**
	 * Every info and error message logged, as [level, message].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $logged = [];

	/**
	 * Build the handler over this group manager.
	 *
	 * @param IGroupManager $groups The group manager.
	 *
	 * @return GroupHandler
	 */
	private function handler(IGroupManager $groups): GroupHandler {
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['info', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message) use ($level): void {
					$this->logged[] = [$level, $message];
				}
			);
		}

		return new GroupHandler(
			_groupManager: $groups,
			_userManager: $this->createMock(IUserManager::class),
			_appConfig: $this->createMock(IAppConfig::class),
			_container: $this->createMock(ContainerInterface::class),
			_appManager: $this->createMock(IAppManager::class),
			_logger: $logger
		);
	}//end handler()

	/**
	 * An existing group is returned as it is, without creating one.
	 *
	 * @return void
	 */
	public function testAnExistingGroupIsReturnedWithoutCreating(): void {
		$group = $this->createMock(IGroup::class);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->with('beheerders')->willReturn($group);
		$groups->expects($this->never())->method('createGroup');

		$this->assertSame($group, $this->handler($groups)->createGroupIfNotExists('beheerders'));
		$this->assertSame([], $this->logged);
	}//end testAnExistingGroupIsReturnedWithoutCreating()

	/**
	 * A missing group is created and the creation logged.
	 *
	 * @return void
	 */
	public function testAMissingGroupIsCreatedAndLogged(): void {
		$group = $this->createMock(IGroup::class);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturn(null);
		$groups->expects($this->once())->method('createGroup')->with('beheerders')->willReturn($group);

		$this->assertSame($group, $this->handler($groups)->createGroupIfNotExists('beheerders'));
		$this->assertSame([['info', 'Created new group']], $this->logged);
	}//end testAMissingGroupIsCreatedAndLogged()

	/**
	 * A group that cannot be created answers null and the failure is logged.
	 *
	 * @return void
	 */
	public function testAGroupThatCannotBeCreatedAnswersNull(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturn(null);
		$groups->method('createGroup')->willThrowException(new \RuntimeException('backend read-only'));

		$this->assertNull($this->handler($groups)->createGroupIfNotExists('beheerders'));
		$this->assertSame([['error', 'Failed to create group: backend read-only']], $this->logged);
	}//end testAGroupThatCannotBeCreatedAnswersNull()

	/**
	 * Valid names pass; empty, non-string and names with other characters than letters, digits, dot, underscore and dash do not.
	 *
	 * @return void
	 */
	public function testValidateGroupsSortsValidFromInvalidNames(): void {
		$result = $this->handler($this->createMock(IGroupManager::class))->validateGroups(
			['admin', 'team_a.b-c', '', 42, 'Gemeente Utrecht', 'beheer/ict']
		);

		$this->assertSame(['admin', 'team_a.b-c'], $result['valid']);
		$this->assertSame(['', 42, 'Gemeente Utrecht', 'beheer/ict'], $result['invalid']);
		$this->assertSame(
			[
				'Group name cannot be empty',
				'Group name cannot be empty',
				"Group name 'Gemeente Utrecht' contains invalid characters",
				"Group name 'beheer/ict' contains invalid characters",
			],
			$result['errors']
		);
	}//end testValidateGroupsSortsValidFromInvalidNames()
}//end class
