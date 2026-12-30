<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Contactpersoon;

use Closure;
use OCA\Stackiq\Service\Contactpersoon\BulkUserInfo;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests that the bulk lookup answers one entry per contact person, and keeps going when one fails.
 *
 * @spec openspec/specs/contactpersoon-sync/spec.md
 */
class BulkUserInfoTest extends TestCase {
	/**
	 * The users the user manager knows, by username.
	 *
	 * @var array<string, IUser>
	 */
	private array $users = [];

	/**
	 * The reader over the given contact person objects.
	 *
	 * @param array<string, array|\Throwable> $objects   Contact person data, or the exception a find raises, by id.
	 * @param object|null|false               $service   A custom object service; false builds one over $objects, null is "unavailable".
	 * @param array|\Throwable                $config    The register config, or the exception reading it raises.
	 *
	 * @return BulkUserInfo
	 */
	private function reader(array $objects, object|null|false $service = false, array|\Throwable $config = ['register' => 5, 'contactpersoon_schema' => 7]): BulkUserInfo {
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(fn (string $uid) => ($this->users[$uid] ?? null));

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroups')->willReturn(['staff' => 1, 'beheer' => 2]);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => ($id === 'OCP\IUserManager' ? $userManager : $groupManager)
		);

		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		if ($config instanceof \Throwable) {
			$settings->method('getVoorzieningenConfig')->willThrowException($config);
		} else {
			$settings->method('getVoorzieningenConfig')->willReturn($config);
		}

		if ($service === false) {
			$service = new class($objects) {
				public function __construct(private array $objects) {
				}

				public function findSilent(string $id, object $options): object {
					$found = ($this->objects[$id] ?? null);
					if ($found instanceof \Throwable) {
						throw $found;
					}

					if ($found === null) {
						throw new DoesNotExistException('missing');
					}

					return new class($found) {
						public function __construct(private array $data) {
						}

						public function getObject(): array {
							return $this->data;
						}
					};
				}
			};
		}

		return new BulkUserInfo(
			$this->createMock(LoggerInterface::class),
			$container,
			$settings,
			Closure::fromCallable(fn () => $service)
		);
	}//end reader()

	/**
	 * A Nextcloud user with fixed account details.
	 *
	 * @return IUser
	 */
	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn(true);
		$user->method('getDisplayName')->willReturn('Anna Jansen');
		$user->method('getLastLogin')->willReturn(1700000000);
		return $user;
	}//end user()

	/**
	 * A contact person with an account answers its groups, state, name and last login.
	 *
	 * @return void
	 */
	public function testAContactWithAnAccountAnswersItsDetails(): void {
		$this->users = ['anna' => $this->user()];
		$result      = $this->reader(['c1' => ['username' => 'anna']])->read(['c1']);
		$this->assertSame(
			['c1' => ['hasUser' => true, 'username' => 'anna', 'groups' => ['staff', 'beheer'], 'enabled' => true, 'displayName' => 'Anna Jansen', 'lastLogin' => 1700000000]],
			$result
		);
	}//end testAContactWithAnAccountAnswersItsDetails()

	/**
	 * A contact person without a username, or with a username no account matches, has no user.
	 *
	 * @return void
	 */
	public function testAContactWithoutAUsernameOrAccountHasNoUser(): void {
		$result = $this->reader(['c1' => ['username' => ''], 'c2' => ['username' => 'ghost']])->read(['c1', 'c2']);
		$this->assertSame(['hasUser' => false, 'username' => '', 'groups' => []], $result['c1']);
		$this->assertSame(['hasUser' => true, 'username' => 'ghost', 'groups' => []], $result['c2']);
	}//end testAContactWithoutAUsernameOrAccountHasNoUser()

	/**
	 * A contact person that does not exist is answered as not found and the lookup goes on.
	 *
	 * @return void
	 */
	public function testAMissingContactIsAnsweredAndTheLookupContinues(): void {
		$this->users = ['anna' => $this->user()];
		$result      = $this->reader(['c2' => ['username' => 'anna']])->read(['c1', 'c2']);
		$this->assertSame(['hasUser' => false, 'username' => null, 'groups' => []], $result['c1']);
		$this->assertTrue($result['c2']['hasUser']);
	}//end testAMissingContactIsAnsweredAndTheLookupContinues()

	/**
	 * Any other failure becomes an entry carrying the error, and the lookup goes on.
	 *
	 * @return void
	 */
	public function testAFailureBecomesAnEntryWithTheError(): void {
		$this->users = ['anna' => $this->user()];
		$result      = $this->reader(['c1' => new \RuntimeException('register down'), 'c2' => ['username' => 'anna']])->read(['c1', 'c2']);
		$this->assertSame(['hasUser' => false, 'username' => null, 'groups' => [], 'error' => 'register down'], $result['c1']);
		$this->assertTrue($result['c2']['hasUser']);
	}//end testAFailureBecomesAnEntryWithTheError()

	/**
	 * Without an object service no entries are answered.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectServiceNothingIsAnswered(): void {
		$this->assertSame([], $this->reader([], null)->read(['c1', 'c2']));
	}//end testWithoutAnObjectServiceNothingIsAnswered()

	/**
	 * A register config that cannot be read falls back to the default register and schema without failing.
	 *
	 * @return void
	 */
	public function testAnUnreadableConfigFallsBackToDefaults(): void {
		$this->users = ['anna' => $this->user()];
		$result      = $this->reader(['c1' => ['username' => 'anna']], false, new \RuntimeException('no config'))->read(['c1']);
		$this->assertTrue($result['c1']['hasUser']);
	}//end testAnUnreadableConfigFallsBackToDefaults()
}//end class
