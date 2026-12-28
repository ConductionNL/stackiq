<?php

/**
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The view services' access to the current user, organisation and OpenRegister's object service.
 */
#[CoversClass(\OCA\Stackiq\Service\ViewOpenRegisterAccess::class)]
final class ViewOpenRegisterAccessTest extends TestCase {

	/**
	 * Build the access over mocks.
	 *
	 * @param IUser|null         $user      The signed-in user.
	 * @param bool               $installed Whether OpenRegister is installed.
	 * @param ContainerInterface $container The container.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return ViewOpenRegisterAccess
	 */
	private function access(?IUser $user, bool $installed, ContainerInterface $container, LoggerInterface $logger): ViewOpenRegisterAccess {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn($installed);

		return new ViewOpenRegisterAccess($apps, $container, $session, $logger);
	}//end access()

	/**
	 * A user mock with a uid.
	 *
	 * @return IUser
	 */
	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');

		return $user;
	}//end user()

	/**
	 * The user id is empty without a session user.
	 *
	 * @return void
	 */
	public function testUserId(): void {
		$container = $this->createMock(ContainerInterface::class);
		$logger = $this->createMock(LoggerInterface::class);

		self::assertSame('', $this->access(null, true, $container, $logger)->userId());
		self::assertSame('alice', $this->access($this->user(), true, $container, $logger)->userId());
	}//end testUserId()

	/**
	 * The current organisation is null without a user, without an active organisation, and on failure.
	 *
	 * @return void
	 */
	public function testCurrentOrganisation(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$none = $this->createMock(ContainerInterface::class);
		self::assertNull($this->access(null, true, $none, $logger)->currentOrganisation());

		$service = new class (null) {
			/**
			 * Hold the organisation.
			 *
			 * @param object|null $org The active organisation.
			 */
			public function __construct(private readonly ?object $org) {
			}

			/**
			 * The active organisation.
			 *
			 * @return object|null
			 */
			public function getActiveOrganisation(): ?object {
				return $this->org;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);
		self::assertNull($this->access($this->user(), true, $container, $logger)->currentOrganisation());

		$org = new class () {
			/**
			 * The organisation uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'org-1';
			}
		};
		$withOrg = new class ($org) {
			/**
			 * Hold the organisation.
			 *
			 * @param object $org The active organisation.
			 */
			public function __construct(private readonly object $org) {
			}

			/**
			 * The active organisation.
			 *
			 * @return object
			 */
			public function getActiveOrganisation(): object {
				return $this->org;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($withOrg);
		self::assertSame('org-1', $this->access($this->user(), true, $container, $logger)->currentOrganisation());

		$failing = $this->createMock(ContainerInterface::class);
		$failing->method('get')->willThrowException(new Exception('down'));
		$warned = $this->createMock(LoggerInterface::class);
		$warned->expects(self::once())->method('warning');
		self::assertNull($this->access($this->user(), true, $failing, $warned)->currentOrganisation());
	}//end testCurrentOrganisation()

	/**
	 * The organisation summary gives uuid and name, and null without a user, an active organisation or on failure.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-response-includes-metadata-about-enrichment
	 */
	public function testCurrentOrganisationSummary(): void {
		$logger = $this->createMock(LoggerInterface::class);
		self::assertNull($this->access(null, true, $this->createMock(ContainerInterface::class), $logger)->currentOrganisationSummary());

		$org = new class () {
			/**
			 * The organisation uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'org-zeist';
			}

			/**
			 * The organisation name.
			 *
			 * @return string
			 */
			public function getName(): string {
				return 'Zeist';
			}
		};
		$service = new class ($org) {
			/**
			 * Hold the organisation.
			 *
			 * @param object|null $org The active organisation.
			 */
			public function __construct(public ?object $org) {
			}

			/**
			 * The active organisation.
			 *
			 * @return object|null
			 */
			public function getActiveOrganisation(): ?object {
				return $this->org;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);
		self::assertSame(['uuid' => 'org-zeist', 'name' => 'Zeist'], $this->access($this->user(), true, $container, $logger)->currentOrganisationSummary());

		$other = new class ($org) {
			/**
			 * Hold the organisation.
			 *
			 * @param object $org The active organisation.
			 */
			public function __construct(public object $org) {
			}

			/**
			 * The active organisation.
			 *
			 * @return object
			 */
			public function getActiveOrganisation(): object {
				return $this->org;
			}

			/**
			 * Every organisation is accessible.
			 *
			 * @param string $uuid The organisation uuid.
			 *
			 * @return bool
			 */
			public function hasAccessToOrganisation(string $uuid): bool {
				return true;
			}
		};
		$overriding = $this->createMock(ContainerInterface::class);
		$overriding->method('get')->willReturn($other);
		$access = $this->access($this->user(), true, $overriding, $logger);
		self::assertTrue($access->useOrganisation('org-elders'));
		self::assertSame(['uuid' => 'org-elders', 'name' => ''], $access->currentOrganisationSummary());

		$service->org = null;
		self::assertNull($this->access($this->user(), true, $container, $logger)->currentOrganisationSummary());

		$failing = $this->createMock(ContainerInterface::class);
		$failing->method('get')->willThrowException(new Exception('down'));
		$warned = $this->createMock(LoggerInterface::class);
		$warned->expects(self::once())->method('warning');
		self::assertNull($this->access($this->user(), true, $failing, $warned)->currentOrganisationSummary());
	}//end testCurrentOrganisationSummary()

	/**
	 * The object service is null when OpenRegister is absent or the container fails.
	 *
	 * @return void
	 */
	public function testObjectService(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		self::assertNull($this->access(null, false, $container, $logger)->objectService());

		$service = $this->createMock(ObjectServiceInterface::class);
		$ok = $this->createMock(ContainerInterface::class);
		$ok->method('get')->willReturn($service);
		self::assertSame($service, $this->access(null, true, $ok, $logger)->objectService());

		$failing = $this->createMock(ContainerInterface::class);
		$failing->method('get')->willThrowException(new Exception('down'));
		$warned = $this->createMock(LoggerInterface::class);
		$warned->expects(self::once())->method('warning');
		self::assertNull($this->access(null, true, $failing, $warned)->objectService());
	}//end testObjectService()

	/**
	 * An organisation the user may access replaces the active one for the request; any other is refused.
	 *
	 * @return void
	 */
	public function testUseOrganisationOverridesTheActiveOneOnlyWithAccess(): void {
		$organisations = new class() {
			/**
			 * @param string $uuid The organisation uuid.
			 */
			public function hasAccessToOrganisation(string $uuid): bool {
				return $uuid === 'aaaaaaaa-0000-4000-8000-000000000001';
			}

			/**
			 * @param string $uuid The organisation uuid.
			 */
			public function organisation(string $uuid): object {
				return new class() {
					public function getName(): string {
						return 'Zeist';
					}
				};
			}

			public function getActiveOrganisation(): ?object {
				return null;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($organisations);
		$access = $this->access($this->user(), true, $container, $this->createMock(LoggerInterface::class));

		$this->assertFalse($access->useOrganisation(uuid: 'bbbbbbbb-0000-4000-8000-000000000002'));
		$this->assertNull($access->currentOrganisation());

		$this->assertTrue($access->useOrganisation(uuid: 'aaaaaaaa-0000-4000-8000-000000000001'));
		$this->assertSame('aaaaaaaa-0000-4000-8000-000000000001', $access->currentOrganisation());

		$anonymous = $this->access(null, true, $container, $this->createMock(LoggerInterface::class));
		$this->assertFalse($anonymous->useOrganisation(uuid: 'aaaaaaaa-0000-4000-8000-000000000001'));
	}
}//end class
