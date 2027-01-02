<?php

/**
 * Unit tests for the TogglesContactUser trait: username lookup, the enable and
 * disable flow with its log lines, and the failures it raises.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Contactpersoon
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Contactpersoon;

use Exception;
use OCA\Stackiq\Exception\ContactPersonWithoutAccountException;
use OCA\Stackiq\Service\Contactpersoon\TogglesContactUser;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests for TogglesContactUser.
 */
#[CoversTrait(\OCA\Stackiq\Service\Contactpersoon\TogglesContactUser::class)]
final class TogglesContactUserTest extends TestCase {

	/**
	 * Build a host service around a contactpersoon record and a user directory.
	 *
	 * @param array|null $record Object data of the contactpersoon, null when it does not exist.
	 * @param array      $users  Map of username to user double.
	 * @param bool       $noSvc  True when the object service is unavailable.
	 *
	 * @return object The host with public wrappers around the trait's methods.
	 */
	private function host(?array $record, array $users=[], bool $noSvc=false): object {
		return new class($record, $users, $noSvc) {
			use TogglesContactUser {
				findContactpersoonUsername as public;
				findContactpersoonData as public;
				setContactpersoonUserEnabled as public;
				toggleWords as public;
				requireNextcloudUser as public;
			}

			public array $logs = [];
			public object $logger;
			public object $container;

			public function __construct(private ?array $record, array $users, private bool $noSvc) {
				$host            = $this;
				$this->logger    = new class($host) {
					public function __construct(private object $host) {
					}

					public function info(string $m, array $c=[]): void {
						$this->host->logs[] = ['info', $m, $c];
					}

					public function error(string $m, array $c=[]): void {
						$this->host->logs[] = ['error', $m, $c];
					}
				};
				$this->container = new class($users) {
					public function __construct(private array $users) {
					}

					public function get(string $name): object {
						$users = $this->users;
						return new class($users) {
							public function __construct(private array $users) {
							}

							public function get(string $name): ?object {
								return ($this->users[$name] ?? null);
							}
						};
					}
				};
			}

			public function getObjectService(): ?object {
				if ($this->noSvc === true) {
					return null;
				}

				$record = $this->record;
				return new class($record) {
					public function __construct(private ?array $record) {
					}

					public function find(mixed ...$args): ?object {
						if ($this->record === null) {
							return null;
						}

						$data = $this->record;
						return new class($data) {
							public function __construct(private array $data) {
							}

							public function getObject(): array {
								return $this->data;
							}
						};
					}
				};
			}
		};
	}

	/**
	 * The stored username is returned.
	 *
	 * @return void
	 */
	public function testFindsTheStoredUsername(): void {
		self::assertSame('jan', $this->host(['username' => 'jan'])->findContactpersoonUsername('c1'));
	}

	/**
	 * A contactpersoon with an empty or missing username has no account.
	 *
	 * @return void
	 */
	public function testMissingUsernameRaisesWithoutAccount(): void {
		$this->expectException(ContactPersonWithoutAccountException::class);
		$this->host(['username' => ''])->findContactpersoonUsername('c1');
	}

	/**
	 * An unknown contactpersoon raises DoesNotExist.
	 *
	 * @return void
	 */
	public function testUnknownContactpersoonRaisesDoesNotExist(): void {
		$this->expectException(DoesNotExistException::class);
		$this->host(null)->findContactpersoonData('c1');
	}

	/**
	 * Without an object service the lookup fails with a clear message.
	 *
	 * @return void
	 */
	public function testWithoutObjectServiceTheLookupFails(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('ObjectService not available');
		$this->host(['username' => 'jan'], [], true)->findContactpersoonData('c1');
	}

	/**
	 * Enabling sets the flag on the user and logs start and success.
	 *
	 * @return void
	 */
	public function testEnableSetsTheFlagAndLogsBothLines(): void {
		$user = $this->createMock(IUser::class);
		$user->expects(self::once())->method('setEnabled')->with(true);
		$host = $this->host(['username' => 'jan'], ['jan' => $user]);
		$host->setContactpersoonUserEnabled('c1', true);

		self::assertSame('ContactpersoonService: Enabling user for contactpersoon', $host->logs[0][1]);
		self::assertSame('ContactpersoonService: User enabled successfully', $host->logs[1][1]);
		self::assertSame('jan', $host->logs[1][2]['username']);
	}

	/**
	 * Disabling clears the flag on the user.
	 *
	 * @return void
	 */
	public function testDisableClearsTheFlag(): void {
		$user = $this->createMock(IUser::class);
		$user->expects(self::once())->method('setEnabled')->with(false);
		$host = $this->host(['username' => 'jan'], ['jan' => $user]);
		$host->setContactpersoonUserEnabled('c1', false);

		self::assertSame('ContactpersoonService: User disabled successfully', $host->logs[1][1]);
	}

	/**
	 * A username without a Nextcloud user is logged as an error and rethrown.
	 *
	 * @return void
	 */
	public function testMissingNextcloudUserIsLoggedAndRethrown(): void {
		$host = $this->host(['username' => 'ghost']);
		try {
			$host->setContactpersoonUserEnabled('c1', true);
			self::fail('Expected an exception');
		} catch (ContactPersonWithoutAccountException $e) {
			self::assertSame('User not found in Nextcloud', $e->getMessage());
		}

		self::assertSame('error', $host->logs[1][0]);
		self::assertSame('ContactpersoonService: Failed to enable user for contactpersoon', $host->logs[1][1]);
		self::assertSame('User not found in Nextcloud', $host->logs[1][2]['error']);
	}

	/**
	 * The log words follow the direction.
	 *
	 * @return void
	 */
	public function testToggleWordsFollowTheDirection(): void {
		$host = $this->host(null);
		self::assertSame(['Enabling', 'enable', 'enabled'], $host->toggleWords(true));
		self::assertSame(['Disabling', 'disable', 'disabled'], $host->toggleWords(false));
	}
}
