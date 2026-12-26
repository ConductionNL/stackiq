<?php

/**
 * Unit tests for the user-account operations of ContactpersoonService.
 *
 * Covers the group update and delegations to the handlers, disabling the
 * user of a deleted contact person, enabling and disabling the user of a
 * contact person by id, the bulk user info lookup, and the update handler's
 * role-change path.
 *
 * @category Tests
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Exception\ContactPersonWithoutAccountException;
use OCA\Stackiq\Service\ContactpersoonService;
use OCA\Stackiq\Service\Contactpersoon\BulkUserInfo;
use OCA\Stackiq\Service\Contactpersoon\ContactNameSync;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCA\Stackiq\Service\Stackiq\GroupHandler;
use OCA\Stackiq\Service\Stackiq\HierarchyHandler;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Stackiq\Tests\Support\LegacyObjectArgs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for the user-account operations of ContactpersoonService.
 */
#[CoversClass(ContactpersoonService::class)]
#[CoversClass(BulkUserInfo::class)]
#[UsesClass(ContactNameSync::class)]
class ContactpersoonServiceUserAccountTest extends TestCase {

	/**
	 * Log calls as [level, message, context].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array}>
	 */
	private array $logs = [];

	/**
	 * Users the user manager knows, by uid.
	 *
	 * @var array<string, IUser>
	 */
	private array $users = [];

	/**
	 * Whether OpenRegister is enabled.
	 *
	 * @var boolean
	 */
	private bool $openRegisterEnabled = true;

	/**
	 * The contact person handler mock.
	 *
	 * @var ContactPersonHandler&MockObject
	 */
	private ContactPersonHandler&MockObject $contactPersonHandler;

	/**
	 * The hierarchy handler mock.
	 *
	 * @var HierarchyHandler&MockObject
	 */
	private HierarchyHandler&MockObject $hierarchyHandler;

	/**
	 * The object service mock.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * The config reader mock.
	 *
	 * @var RegisterConfigReaderInterface&MockObject
	 */
	private RegisterConfigReaderInterface&MockObject $settings;

	/**
	 * The group manager mock.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->contactPersonHandler = $this->createMock(ContactPersonHandler::class);
		$this->hierarchyHandler     = $this->createMock(HierarchyHandler::class);
		$this->objectService        = $this->createMock(ObjectServiceInterface::class);
		$this->settings             = $this->createMock(RegisterConfigReaderInterface::class);
		$this->groupManager         = $this->createMock(IGroupManager::class);
	}//end setUp()

	/**
	 * A user the user manager knows.
	 *
	 * @param string $uid     The uid.
	 * @param bool   $enabled Whether the account is enabled.
	 *
	 * @return IUser&MockObject
	 */
	private function addUser(string $uid, bool $enabled = true): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('isEnabled')->willReturn($enabled);
		$user->method('getDisplayName')->willReturn('Display ' . $uid);
		$user->method('getLastLogin')->willReturn(1700000000);
		$this->users[$uid] = $user;
		return $user;
	}//end addUser()

	/**
	 * A contact person object as the event listeners pass it.
	 *
	 * @param string|int $id   The id.
	 * @param array      $data The object data.
	 *
	 * @return object
	 */
	private function contactPerson(string|int $id, array $data): object {
		return new class($id, $data) {
			/**
			 * @param string|int $id   The id.
			 * @param array      $data The data.
			 */
			public function __construct(private string|int $id, private array $data) {
			}

			/**
			 * @return string|int
			 */
			public function getId(): string|int {
				return $this->id;
			}

			/**
			 * @return array
			 */
			public function getObject(): array {
				return $this->data;
			}
		};
	}//end contactPerson()

	/**
	 * An OpenRegister object entity holding contact data.
	 *
	 * @param array $data The object data.
	 *
	 * @return ObjectEntityInterface&MockObject
	 */
	private function entity(array $data): ObjectEntityInterface&MockObject {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * Build the service under test.
	 *
	 * @return ContactpersoonService
	 */
	private function service(): ContactpersoonService {
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(fn (string $uid): ?IUser => ($this->users[$uid] ?? null));

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id) => match ($id) {
				'OCP\IUserManager' => $userManager,
				'OCP\IGroupManager' => $this->groupManager,
				'OCA\OpenRegister\Service\ObjectService' => $this->objectService,
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->willReturnCallback(
			fn (string $app): bool => ($app === 'openregister' && $this->openRegisterEnabled)
		);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					unset($context['trace']);
					$this->logs[] = [$level, $message, $context];
				}
			);
		}

		return new ContactpersoonService(
			contactPersonHandler: $this->contactPersonHandler,
			groupHandler: $this->createMock(GroupHandler::class),
			hierarchyHandler: $this->hierarchyHandler,
			logger: $logger,
			container: $container,
			appManager: $appManager,
			config: $this->createMock(IAppConfig::class),
			settingsService: $this->settings
		);
	}//end service()

	/**
	 * The messages logged at one level.
	 *
	 * @param string $level The level.
	 *
	 * @return array<int, string>
	 */
	private function messages(string $level): array {
		return array_values(
			array_map(
				fn (array $log): string => $log[1],
				array_filter($this->logs, fn (array $log): bool => $log[0] === $level)
			)
		);
	}//end messages()

	/**
	 * The groups of a known user are updated from the contact data.
	 *
	 * @return void
	 */
	public function testUpdateUserGroupsPassesTheContactDataToTheHandler(): void {
		$user = $this->addUser('anna@example.nl');
		$this->contactPersonHandler->expects($this->once())
			->method('updateUserGroupsFromContactData')
			->with($user, ['roles' => ['beheerder']]);

		$this->service()->updateUserGroups($this->contactPerson(1, ['roles' => ['beheerder']]), 'anna@example.nl');
	}//end testUpdateUserGroupsPassesTheContactDataToTheHandler()

	/**
	 * An unknown user gets no group update and a warning.
	 *
	 * @return void
	 */
	public function testUpdateUserGroupsSkipsAnUnknownUser(): void {
		$this->contactPersonHandler->expects($this->never())->method('updateUserGroupsFromContactData');

		$this->service()->updateUserGroups($this->contactPerson(1, []), 'ghost@example.nl');

		$this->assertSame(['User not found for group update'], $this->messages('warning'));
		$this->assertSame(['username' => 'ghost@example.nl'], $this->logs[0][2]);
	}//end testUpdateUserGroupsSkipsAnUnknownUser()

	/**
	 * The beheerder check and the manager lookup go to their handlers.
	 *
	 * @return void
	 */
	public function testBeheerderAndManagerLookupsDelegate(): void {
		$contact = $this->contactPerson(3, ['organisation' => 'org-1']);
		$this->hierarchyHandler->expects($this->once())
			->method('ensureOrganizationBeheerder')
			->with($contact, 'anna@example.nl');
		$this->contactPersonHandler->expects($this->once())
			->method('getUserManager')
			->with('anna@example.nl')
			->willReturn('boss@example.nl');

		$service = $this->service();
		$service->ensureOrganizationBeheerder($contact, 'anna@example.nl');

		$this->assertSame('boss@example.nl', $service->getUserManager('anna@example.nl'));
	}//end testBeheerderAndManagerLookupsDelegate()

	/**
	 * Deleting a contact person disables, never deletes, its user; the
	 * username comes from email, then e-mailadres, then username.
	 *
	 * @return void
	 */
	public function testContactDeletionDisablesTheUser(): void {
		$byEmail    = $this->addUser('a@example.nl');
		$byMailadres = $this->addUser('b@example.nl');
		$byUsername = $this->addUser('c-user');
		$byEmail->expects($this->once())->method('setEnabled')->with(false);
		$byMailadres->expects($this->once())->method('setEnabled')->with(false);
		$byUsername->expects($this->once())->method('setEnabled')->with(false);

		$service = $this->service();
		$service->handleContactDeletion($this->contactPerson(1, ['email' => 'a@example.nl', 'username' => 'c-user']));
		$service->handleContactDeletion($this->contactPerson(2, ['e-mailadres' => 'b@example.nl']));
		$service->handleContactDeletion($this->contactPerson(3, ['username' => 'c-user']));

		$this->assertCount(3, array_keys($this->messages('info'), 'ContactpersoonService: Disabled user for deleted contact', true));
		$this->assertSame([], $this->messages('warning'));
	}//end testContactDeletionDisablesTheUser()

	/**
	 * A deleted contact person without a username, or whose user is gone,
	 * only logs a warning.
	 *
	 * @return void
	 */
	public function testContactDeletionWithoutAUserOnlyWarns(): void {
		$service = $this->service();
		$service->handleContactDeletion($this->contactPerson(1, []));
		$service->handleContactDeletion($this->contactPerson(2, ['email' => 'gone@example.nl']));

		$this->assertSame(
			[
				'ContactpersoonService: Contact deletion - no username found',
				'ContactpersoonService: User not found for deleted contact',
			],
			$this->messages('warning')
		);
		$this->assertSame(['contactId' => 2, 'username' => 'gone@example.nl'], $this->logs[2][2]);
	}//end testContactDeletionWithoutAUserOnlyWarns()

	/**
	 * A failure while disabling is logged, not thrown.
	 *
	 * @return void
	 */
	public function testContactDeletionLogsAFailure(): void {
		$user = $this->addUser('a@example.nl');
		$user->method('setEnabled')->willThrowException(new \RuntimeException('backend down'));

		$this->service()->handleContactDeletion($this->contactPerson(7, ['email' => 'a@example.nl']));

		$this->assertSame(['ContactpersoonService: Failed to handle contact deletion'], $this->messages('error'));
		$this->assertSame(['contactId' => 7, 'error' => 'backend down'], end($this->logs)[2]);
	}//end testContactDeletionLogsAFailure()

	/**
	 * Enabling and disabling find the contact person in the stackiq register
	 * without RBAC and switch its user.
	 *
	 * @return void
	 */
	public function testEnableAndDisableSwitchTheUser(): void {
		$user = $this->addUser('anna@example.nl');
		$this->objectService->expects($this->exactly(2))
			->method('find')
			->with(...LegacyObjectArgs::with(method: 'find', expected: [
					'id' => 'cp-1',
					'_extend' => [],
					'files' => false,
					'register' => 'stackiq',
					'schema' => 'contactPerson',
					'_rbac' => false,
					'_multitenancy' => false,
				]))
			->willReturn($this->entity(['username' => 'anna@example.nl']));
		$switched = [];
		$user->method('setEnabled')->willReturnCallback(
			function (bool $enabled) use (&$switched): void {
				$switched[] = $enabled;
			}
		);

		$service = $this->service();
		$service->enableUserForContactpersoon('cp-1');
		$service->disableUserForContactpersoon('cp-1');

		$this->assertSame([true, false], $switched);
		$this->assertContains('ContactpersoonService: User enabled successfully', $this->messages('info'));
		$this->assertContains('ContactpersoonService: User disabled successfully', $this->messages('info'));
		$this->assertSame(
			[
				'ContactpersoonService: Enabling user for contactpersoon',
				'ContactpersoonService: User enabled successfully',
				'ContactpersoonService: Disabling user for contactpersoon',
				'ContactpersoonService: User disabled successfully',
			],
			array_values(array_filter($this->messages('info'), static fn (string $message): bool => str_contains($message, 'ing user for') || str_contains($message, ' successfully')))
		);
	}//end testEnableAndDisableSwitchTheUser()

	/**
	 * Each missing piece stops enabling with its own message.
	 *
	 * @return void
	 */
	public function testEnableRefusesWhatItCannotResolve(): void {
		$this->objectService->method('find')->willReturnCallback(
			fn (string $id): ?ObjectEntityInterface => match ($id) {
				'missing' => null,
				'no-username' => $this->entity(['email' => 'x@example.nl']),
				'unknown-user' => $this->entity(['username' => 'ghost@example.nl']),
			}
		);
		$service = $this->service();

		$failures = [];
		$classes  = [];
		foreach (['missing', 'no-username', 'unknown-user'] as $id) {
			try {
				$service->enableUserForContactpersoon($id);
				$failures[] = 'no exception';
			} catch (\Exception $e) {
				$failures[] = $e->getMessage();
				$classes[]  = get_class($e);
			}
		}

		$this->assertSame(['Contactpersoon not found', 'No username found for contactpersoon', 'User not found in Nextcloud'], $failures);
		// Unknown id is not-found (404); a contact without account is its own refusal (409).
		$this->assertSame(
			[DoesNotExistException::class, ContactPersonWithoutAccountException::class, ContactPersonWithoutAccountException::class],
			$classes
		);
		$this->assertCount(3, $this->messages('error'));
	}//end testEnableRefusesWhatItCannotResolve()

	/**
	 * Without OpenRegister nothing can be disabled.
	 *
	 * @return void
	 */
	public function testDisableWithoutOpenRegisterThrows(): void {
		$this->openRegisterEnabled = false;
		$this->objectService->expects($this->never())->method('find');

		$this->expectExceptionMessage('ObjectService not available');
		try {
			$this->service()->disableUserForContactpersoon('cp-1');
		} finally {
			$this->assertSame(['ContactpersoonService: Failed to disable user for contactpersoon'], $this->messages('error'));
		}
	}//end testDisableWithoutOpenRegisterThrows()

	/**
	 * Disabling a contact person without a username throws.
	 *
	 * @return void
	 */
	public function testDisableWithoutUsernameThrows(): void {
		$this->objectService->method('find')->willReturn($this->entity(['username' => '']));

		$this->expectException(ContactPersonWithoutAccountException::class);
		$this->expectExceptionMessage('No username found for contactpersoon');
		$this->service()->disableUserForContactpersoon('cp-2');
	}//end testDisableWithoutUsernameThrows()

	/**
	 * Without OpenRegister nothing can be enabled either.
	 *
	 * @return void
	 */
	public function testEnableWithoutOpenRegisterThrows(): void {
		$this->openRegisterEnabled = false;
		$this->objectService->expects($this->never())->method('find');

		$this->expectExceptionMessage('ObjectService not available');
		try {
			$this->service()->enableUserForContactpersoon('cp-1');
		} finally {
			$this->assertSame(['ContactpersoonService: Failed to enable user for contactpersoon'], $this->messages('error'));
		}
	}//end testEnableWithoutOpenRegisterThrows()

	/**
	 * Disabling stops with its own message on a missing contact person or an unknown user.
	 *
	 * @return void
	 */
	public function testDisableRefusesWhatItCannotResolve(): void {
		$this->objectService->method('find')->willReturnCallback(
			fn (string $id): ?ObjectEntityInterface => match ($id) {
				'missing' => null,
				'unknown-user' => $this->entity(['username' => 'ghost@example.nl']),
			}
		);
		$service = $this->service();

		$failures = [];
		$classes  = [];
		foreach (['missing', 'unknown-user'] as $id) {
			try {
				$service->disableUserForContactpersoon($id);
				$failures[] = 'no exception';
			} catch (\Exception $e) {
				$failures[] = $e->getMessage();
				$classes[]  = get_class($e);
			}
		}

		$this->assertSame(['Contactpersoon not found', 'User not found in Nextcloud'], $failures);
		$this->assertSame([DoesNotExistException::class, ContactPersonWithoutAccountException::class], $classes);
		$this->assertSame(
			['ContactpersoonService: Failed to disable user for contactpersoon', 'ContactpersoonService: Failed to disable user for contactpersoon'],
			$this->messages('error')
		);
	}//end testDisableRefusesWhatItCannotResolve()

	/**
	 * Bulk user info reads each contact person from the configured register
	 * and reports its user, groups, state and last login.
	 *
	 * @return void
	 */
	public function testBulkUserInfoReportsEachContactPerson(): void {
		$this->settings->method('getVoorzieningenConfig')->willReturn(['register' => '4', 'contactpersoon_schema' => '9']);
		$anna = $this->addUser('anna@example.nl', false);
		$group = $this->createMock(IGroup::class);
		$this->groupManager->method('getUserGroups')->with($anna)->willReturn(['stackiq-beheerder' => $group, 'admin' => $group]);

		$found = [];
		$this->objectService->method('findSilent')->willReturnCallback(
			function (string|int $id, ?ObjectFindOptions $options = null) use (&$found): ObjectEntityInterface {
				$_extend = $options?->extend;
				$files = $options?->files;
				$register = $options?->register;
				$schema = $options?->schema;
				$found[] = [$id, $register, $schema];
				return match ($id) {
					'with-user' => $this->entity(['username' => 'anna@example.nl']),
					'no-user' => $this->entity([]),
					'gone-user' => $this->entity(['username' => 'ghost@example.nl']),
					'deleted' => throw new DoesNotExistException('gone'),
					'broken' => throw new \RuntimeException('read failed'),
				};
			}
		);

		$info = $this->service()->getBulkUserInfo(['with-user', 'no-user', 'gone-user', 'deleted', 'broken']);

		$this->assertSame([['with-user', 4, 9], ['no-user', 4, 9], ['gone-user', 4, 9], ['deleted', 4, 9], ['broken', 4, 9]], $found);
		$this->assertSame(
			[
				'with-user' => [
					'hasUser' => true,
					'username' => 'anna@example.nl',
					'groups' => ['stackiq-beheerder', 'admin'],
					'enabled' => false,
					'displayName' => 'Display anna@example.nl',
					'lastLogin' => 1700000000,
				],
				'no-user' => ['hasUser' => false, 'username' => null, 'groups' => []],
				'gone-user' => ['hasUser' => true, 'username' => 'ghost@example.nl', 'groups' => []],
				'deleted' => ['hasUser' => false, 'username' => null, 'groups' => []],
				'broken' => ['hasUser' => false, 'username' => null, 'groups' => [], 'error' => 'read failed'],
			],
			$info
		);
		$summary = end($this->logs);
		$this->assertSame('ContactpersoonService: Successfully retrieved bulk user info', $summary[1]);
		$this->assertSame(['totalContactpersonen' => 5, 'successfulRetrievals' => 4], $summary[2]);
	}//end testBulkUserInfoReportsEachContactPerson()

	/**
	 * Without a readable config the bulk lookup falls back to register 2,
	 * schema 25.
	 *
	 * @return void
	 */
	public function testBulkUserInfoFallsBackToDefaultRegisterAndSchema(): void {
		$this->settings->method('getVoorzieningenConfig')->willThrowException(new \RuntimeException('no config'));
		$this->objectService->expects($this->once())
			->method('findSilent')
			->with(...LegacyObjectArgs::with(method: 'findSilent', expected: [
					'id' => 'cp-1',
					'_extend' => [],
					'files' => false,
					'register' => 2,
					'schema' => 25,
				]))
			->willReturn($this->entity([]));

		$info = $this->service()->getBulkUserInfo(['cp-1']);

		$this->assertSame(['cp-1' => ['hasUser' => false, 'username' => null, 'groups' => []]], $info);
		$this->assertContains('Could not get contact person schema config, using defaults', $this->messages('warning'));
	}//end testBulkUserInfoFallsBackToDefaultRegisterAndSchema()

	/**
	 * Without OpenRegister every contact person is skipped.
	 *
	 * @return void
	 */
	public function testBulkUserInfoWithoutOpenRegisterSkipsEveryone(): void {
		$this->openRegisterEnabled = false;
		$this->settings->method('getVoorzieningenConfig')->willReturn([]);

		$this->assertSame([], $this->service()->getBulkUserInfo(['a', 'b']));
		$this->assertCount(2, array_keys($this->messages('warning'), 'ContactpersoonService: ObjectService not available for bulk user info', true));
	}//end testBulkUserInfoWithoutOpenRegisterSkipsEveryone()

	/**
	 * An update whose roles changed refreshes the user's groups, and an
	 * update without an old object or with the same roles does not.
	 *
	 * @return void
	 */
	public function testContactUpdateRefreshesGroupsOnlyWhenRolesChange(): void {
		$user = $this->addUser('anna');
		$this->contactPersonHandler->expects($this->once())
			->method('updateUserGroupsFromContactData')
			->with($user, ['username' => 'anna', 'roles' => ['beheerder']]);

		$service = $this->service();
		$new     = $this->contactPerson(5, ['username' => 'anna', 'roles' => ['beheerder']]);
		$service->handleContactpersoonUpdate($new, $this->contactPerson(5, ['username' => 'anna', 'roles' => []]));
		$service->handleContactpersoonUpdate($new, $this->contactPerson(5, ['username' => 'anna', 'roles' => ['beheerder']]));
		$service->handleContactpersoonUpdate($new);

		$this->assertCount(3, array_keys($this->messages('info'), 'ContactpersoonService: Successfully handled contactpersoon update', true));
		$this->assertCount(1, array_keys($this->messages('info'), 'ContactpersoonService: Roles changed, updating user groups', true));
	}//end testContactUpdateRefreshesGroupsOnlyWhenRolesChange()

	/**
	 * A failure during an update is logged, not thrown.
	 *
	 * @return void
	 */
	public function testContactUpdateLogsAFailure(): void {
		$this->addUser('anna');
		$this->contactPersonHandler->method('updateUserGroupsFromContactData')->willThrowException(new \RuntimeException('group backend down'));

		$this->service()->handleContactpersoonUpdate(
			$this->contactPerson(6, ['username' => 'anna', 'roles' => ['x']]),
			$this->contactPerson(6, ['username' => 'anna'])
		);

		$this->assertSame(['ContactpersoonService: Failed to handle contactpersoon update'], $this->messages('error'));
		$this->assertSame(['contactId' => 6, 'error' => 'group backend down'], end($this->logs)[2]);
	}//end testContactUpdateLogsAFailure()
	/**
	 * The contactPerson schema lets only an admin write username through the object API, so the sync,
	 * which runs in whoever's session triggered the event, writes it as the system.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
	 */
	public function testTheUsernameIsWrittenAsTheSystem(): void {
		$contactPerson = new class {
			private array $data = ['email' => 'anna@example.nl', 'roles' => ['beheerder']];

			/**
			 * @return int
			 */
			public function getId(): int {
				return 7;
			}

			/**
			 * @return string
			 */
			public function getUuid(): string {
				return 'cp-7';
			}

			/**
			 * @return string
			 */
			public function getRegister(): string {
				return '3';
			}

			/**
			 * @return string
			 */
			public function getSchema(): string {
				return '12';
			}

			/**
			 * @return array
			 */
			public function getObject(): array {
				return $this->data;
			}

			/**
			 * @param array $data The new data.
			 *
			 * @return void
			 */
			public function setObject(array $data): void {
				$this->data = $data;
			}
		};

		$this->objectService->expects($this->once())
			->method('saveObject')
			->with(
				$this->callback(fn (array $object): bool => $object['username'] === 'anna@example.nl' && $object['roles'] === ['beheerder']),
				$this->callback(
					fn (ObjectSaveOptions $options): bool => $options->uuid === 'cp-7'
						&& $options->target->register === '3'
						&& $options->target->schema === '12'
						&& $options->policy->silent === true
				),
				false,
				false
			);

		$update = new \ReflectionMethod(ContactpersoonService::class, 'updateContactPersonUsername');
		$update->invoke($this->service(), $contactPerson, 'anna@example.nl');

		$this->assertContains('ContactpersoonService: Updated contactpersoon with username', $this->messages('info'));
		$this->assertSame([], $this->messages('error'));
	}//end testTheUsernameIsWrittenAsTheSystem()
}//end class
