<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Stackiq\EventListener\StackiqEventListener;
use OCA\Stackiq\Service\Stackiq\OrganisationAccountAccess;
use OCA\Stackiq\Service\Stackiq\OrganizationHandler;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The organisation update event switches its contact persons' accounts only when the status crosses `actief`.
 *
 * @spec openspec/specs/softwarecatalogue-orchestration/spec.md#requirement-req-003
 */
#[CoversClass(StackiqEventListener::class)]
class StackiqEventListenerContactAccountsTest extends TestCase {

	/**
	 * Run the listener's switch step for one status change.
	 *
	 * @param string $status    The new status.
	 * @param string $oldStatus The status before the update.
	 *
	 * @return array<string, bool> The accounts switched, as uid => enabled.
	 */
	private function switchFor(string $status, string $oldStatus): array {
		$switched = [];
		$anna     = $this->createMock(IUser::class);
		$anna->method('setEnabled')->willReturnCallback(
			static function (bool $enabled) use (&$switched): void {
				$switched['anna'] = $enabled;
			}
		);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ($uid === 'anna' ? $anna : null));

		$organisation = $this->createMock(ObjectEntity::class);
		$organisation->method('getObject')->willReturn(['contactpersonen' => [['username' => 'anna'], ['username' => 'bram']]]);
		$objects = new class($organisation) {
			public function __construct(private ObjectEntity $organisation) {
			}

			public function find(mixed ...$arguments): ObjectEntity {
				return $this->organisation;
			}
		};

		$handler = $this->createMock(OrganizationHandler::class);
		$handler->method('getOrganizationBeheerders')->willReturn(['bram']);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				'OCA\OpenRegister\Service\ObjectService' => $objects,
				OrganizationHandler::class => $handler,
				OrganisationAccountAccess::class => new OrganisationAccountAccess($users, $this->createMock(LoggerInterface::class)),
			}
		);

		$settings = new class {
			public function getVoorzieningenConfig(): array {
				return ['register' => 'r', 'organisatie_schema' => 's'];
			}
		};

		$method = new ReflectionMethod(StackiqEventListener::class, 'switchContactAccounts');
		$method->invoke(
			new StackiqEventListener($container),
			['objectId' => 'org-1', 'settings' => $settings, 'logger' => $this->createMock(LoggerInterface::class)],
			$status,
			$oldStatus
		);

		return $switched;
	}//end switchFor()

	/**
	 * Leaving `actief` disables the contact persons' accounts, and a beheerder keeps theirs.
	 *
	 * @return void
	 */
	public function testLeavingActiefDisablesTheContactAccounts(): void {
		$this->assertSame(['anna' => false], $this->switchFor(status: 'inactief', oldStatus: 'actief'));
	}//end testLeavingActiefDisablesTheContactAccounts()

	/**
	 * Returning to `actief` enables them again.
	 *
	 * @return void
	 */
	public function testReturningToActiefEnablesTheContactAccounts(): void {
		$this->assertSame(['anna' => true], $this->switchFor(status: 'actief', oldStatus: 'inactief'));
	}//end testReturningToActiefEnablesTheContactAccounts()

	/**
	 * A change that does not cross `actief`, or has no known earlier status, switches nothing.
	 *
	 * @return void
	 */
	public function testAChangeThatDoesNotCrossActiefSwitchesNothing(): void {
		$this->assertSame([], $this->switchFor(status: 'actief', oldStatus: 'actief'));
		$this->assertSame([], $this->switchFor(status: 'inactief', oldStatus: 'concept'));
		$this->assertSame([], $this->switchFor(status: 'inactief', oldStatus: ''));
	}//end testAChangeThatDoesNotCrossActiefSwitchesNothing()
}//end class
