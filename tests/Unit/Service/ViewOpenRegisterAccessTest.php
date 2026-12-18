<?php

/**
 * Unit tests for ViewOpenRegisterAccess
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The caller and OpenRegister handles of the view service.
 *
 * @covers \OCA\Stackiq\Service\ViewOpenRegisterAccess
 */
final class ViewOpenRegisterAccessTest extends TestCase {

	/**
	 * Build the access over the given collaborators.
	 *
	 * @param IUser|null           $user      The signed-in user, if any.
	 * @param bool                 $installed Whether OpenRegister is installed.
	 * @param ContainerInterface   $container The DI container.
	 * @param LoggerInterface|null $logger    The logger.
	 *
	 * @return ViewOpenRegisterAccess The access.
	 */
	private function access(?IUser $user, bool $installed, ContainerInterface $container, ?LoggerInterface $logger=null): ViewOpenRegisterAccess {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->with('openregister')->willReturn($installed);

		return new ViewOpenRegisterAccess($apps, $container, $session, $logger ?? $this->createMock(LoggerInterface::class));
	}//end access()

	/**
	 * A user object with the given uid.
	 *
	 * @param string $uid The uid.
	 *
	 * @return IUser The user.
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * The caller's uid, or an empty string without a session.
	 *
	 * @return void
	 */
	public function testUserIdIsTheSignedInUidOrEmpty(): void {
		$container = $this->createMock(ContainerInterface::class);

		self::assertSame('alice', $this->access($this->user('alice'), true, $container)->userId());
		self::assertSame('', $this->access(null, true, $container)->userId());
	}//end testUserIdIsTheSignedInUidOrEmpty()

	/**
	 * The organisation is the active one's uuid; none without a session or an active organisation.
	 *
	 * @return void
	 */
	public function testCurrentOrganisationFollowsTheActiveOrganisation(): void {
		$organisation = new class () {
			/**
			 * The uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'org-uuid';
			}//end getUuid()
		};
		$service      = new class ($organisation) {
			/**
			 * @param object|null $active The active organisation.
			 */
			public function __construct(private readonly ?object $active) {
			}//end __construct()

			/**
			 * The active organisation.
			 *
			 * @return object|null
			 */
			public function getActiveOrganisation(): ?object {
				return $this->active;
			}//end getActiveOrganisation()
		};
		$container    = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);

		self::assertSame('org-uuid', $this->access($this->user('alice'), true, $container)->currentOrganisation());
		self::assertNull($this->access(null, true, $container)->currentOrganisation());

		$empty = $this->createMock(ContainerInterface::class);
		$empty->method('get')->willReturn(new class () {
			/**
			 * No active organisation.
			 *
			 * @return null
			 */
			public function getActiveOrganisation() {
				return null;
			}//end getActiveOrganisation()
		});
		self::assertNull($this->access($this->user('alice'), true, $empty)->currentOrganisation());
	}//end testCurrentOrganisationFollowsTheActiveOrganisation()

	/**
	 * A failing organisation lookup warns and yields null.
	 *
	 * @return void
	 */
	public function testCurrentOrganisationWarnsAndYieldsNullOnFailure(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new Exception('gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');

		self::assertNull($this->access($this->user('alice'), true, $container, $logger)->currentOrganisation());
	}//end testCurrentOrganisationWarnsAndYieldsNullOnFailure()

	/**
	 * The object service needs OpenRegister installed and resolvable.
	 *
	 * @return void
	 */
	public function testObjectServiceNeedsOpenRegisterAndAWorkingContainer(): void {
		$service   = $this->createMock(ObjectServiceInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectServiceInterface::class)->willReturn($service);

		self::assertSame($service, $this->access(null, true, $container)->objectService());
		self::assertNull($this->access(null, false, $container)->objectService());

		$broken = $this->createMock(ContainerInterface::class);
		$broken->method('get')->willThrowException(new Exception('boom'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');
		self::assertNull($this->access(null, true, $broken, $logger)->objectService());
	}//end testObjectServiceNeedsOpenRegisterAndAWorkingContainer()
}//end class
