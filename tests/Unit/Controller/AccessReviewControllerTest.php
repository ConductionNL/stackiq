<?php

/**
 * Who may review whom, what a review lists, and how Keep access and Remove role are recorded.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-003-a-functional-administrator-shall-review-the-access-of-their-organisations-people
 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-004-a-reviewer-shall-confirm-or-withdraw-a-persons-access-and-the-decision-shall-be-recorded
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\Stackiq\Controller\AccessReviewController;
use OCA\Stackiq\Service\RoleGrantSync;
use OCA\Stackiq\Service\RoleGroupMap;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Drives the controller with the real role sync and role map; Nextcloud and OpenRegister are doubles.
 *
 * Gemeente Voorbeeld (ORG) has a functional administrator `fa`, a colleague
 * who signed in fourteen months ago and was never reviewed, and a newcomer.
 * Gemeente Anders (OTHER) has one person, whom the contact person search
 * also returns, to prove the listing re-checks the organisation.
 *
 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-003-a-functional-administrator-shall-review-the-access-of-their-organisations-people
 */
final class AccessReviewControllerTest extends TestCase {

	/**
	 * Gemeente Voorbeeld.
	 *
	 * @var string
	 */
	private const ORG = '5d0c7e3a-1b2f-4c6d-8e9f-0a1b2c3d4e5f';

	/**
	 * Gemeente Anders.
	 *
	 * @var string
	 */
	private const OTHER = '9e8d7c6b-5a49-4382-a1b0-c9d8e7f6a5b4';

	/**
	 * Now: 14 November 2026, noon UTC.
	 *
	 * @var int
	 */
	private const NOW = 1794657600;

	/**
	 * The group memberships, by group id.
	 *
	 * @var array<string, list<string>>
	 */
	private array $groups = [
		'admin' => ['root'],
		'functioneel-beheerder' => ['fa', 'colleague'],
		'gebruik-beheerder' => ['joe', 'colleague'],
		'aanbod-beheerder' => [],
		'gebruik-raadpleger' => ['colleague'],
		'organisatie-beheerder' => [],
		'vng-raadpleger' => [],
		'Inkoop' => ['colleague'],
	];

	/**
	 * Each user's active organisation.
	 *
	 * @var array<string, string>
	 */
	private array $activeOrganisation = [
		'fa' => self::ORG,
		'joe' => self::ORG,
		'root' => self::OTHER,
	];

	/**
	 * The contact persons, by UUID.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $contactPersons = [];

	/**
	 * The patches written to OpenRegister, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $patches = [];

	/**
	 * Whether the contact person register is configured.
	 *
	 * @var bool
	 */
	private bool $configured = true;

	/**
	 * Whether reading the caller's groups fails.
	 *
	 * @var bool
	 */
	private bool $groupsFail = false;

	/**
	 * Whether reading the caller's groups answers something other than a list.
	 *
	 * @var bool
	 */
	private bool $groupsNotAList = false;

	/**
	 * A count the contact person search answers instead of rows, if set.
	 *
	 * @var int|null
	 */
	private ?int $searchCount = null;

	/**
	 * Object types whose schema is not configured while the rest is.
	 *
	 * @var list<string>
	 */
	private array $unconfiguredTypes = [];

	/**
	 * Whether OpenRegister hands out an object service.
	 *
	 * @var boolean
	 */
	private bool $hasObjectService = true;

	/**
	 * The stored type of the reviewed organisation.
	 *
	 * @var mixed
	 */
	private mixed $organisationType = 'Municipality';

	/**
	 * OpenRegister's object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Fill Gemeente Voorbeeld and Gemeente Anders.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->contactPersons = [
			'cp-colleague' => ['username' => 'colleague', 'organisation' => self::ORG, 'roles' => ['Gebruik-beheerder', 'Functioneel-beheerder']],
			'cp-fa' => [
				'username' => 'fa',
				'organization' => self::ORG,
				'roles' => ['Functioneel-beheerder'],
				'accessReviewedAt' => '2026-11-07T09:00:00+00:00',
				'accessReviewedBy' => 'root',
			],
			'cp-newcomer' => ['username' => 'newcomer', 'organisation' => self::ORG, 'roles' => []],
			'cp-no-account' => ['organisation' => self::ORG, 'roles' => ['Gebruik-beheerder']],
			'cp-anders' => ['username' => 'anders', 'organisation' => self::OTHER, 'roles' => []],
		];
	}//end setUp()

	/**
	 * The controller for a signed-in user, or none.
	 *
	 * @param string|null          $uid    The caller.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return AccessReviewController
	 */
	private function controller(?string $uid, array $params = []): AccessReviewController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$current = null;
		if ($uid !== null) {
			$current = $this->user(uid: $uid);
		}

		$session->method('getUser')->willReturn($current);

		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$groupManager->method('isAdmin')->willReturnCallback(fn (string $uid): bool => in_array($uid, $this->groups['admin'], true));
		$groupManager->method('get')->willReturnCallback(fn (string $gid): ?IGroup => $this->group(gid: $gid));
		$groupManager->method('getUserGroups')->willReturnCallback(
			function (IUser $user): ?array {
				if ($this->groupsFail === true) {
					throw new RuntimeException('directory down');
				}

				if ($this->groupsNotAList === true) {
					return null;
				}

				$mine = [];
				foreach ($this->groups as $gid => $members) {
					if (in_array($user->getUID(), $members, true) === true) {
						$mine[$gid] = $this->group(gid: $gid);
					}
				}

				return $mine;
			}
		);

		$userManager = $this->createMock(originalClassName: IUserManager::class);
		$userManager->method('get')->willReturnCallback(
			fn (string $uid): ?IUser => $this->knownUser(uid: $uid)
		);

		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			fn (string $uid, string $app, string $key, $default = ''): string => $this->userValue(
				uid: $uid,
				key: $app . '.' . $key,
				default: (string) $default
			)
		);

		$this->objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->objectService->method('searchObjects')->willReturnCallback(
			fn (): array|int => $this->searchCount ?? array_map(
				fn (string $id): ObjectEntityInterface => $this->entity(id: $id, data: $this->contactPersons[$id]),
				array_keys($this->contactPersons)
			)
		);
		$this->objectService->method('find')->willReturnCallback(
			function (int|string $id, ...$rest): ?ObjectEntityInterface {
				if ($id === self::ORG) {
					return $this->entity(id: self::ORG, data: ['type' => $this->organisationType]);
				}

				if (isset($this->contactPersons[$id]) === true) {
					return $this->entity(id: (string) $id, data: $this->contactPersons[$id]);
				}

				if ($id === 'cp-unknown-to-openregister') {
					throw new \OCP\AppFramework\Db\DoesNotExistException('Object not found');
				}

				return null;
			}
		);
		$this->objectService->method('patchObject')->willReturnCallback(
			function (ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): ObjectEntityInterface {
				$objectId = $patch->objectId;
				$data = $patch->data;
				$this->patches[] = [
					'id' => $objectId,
					'data' => $data,
					'register' => $patch->target->register,
					'schema' => $patch->target->schema,
					'rbac' => $_rbac,
				];
				$this->contactPersons[$objectId] = array_merge($this->contactPersons[$objectId], $data);
				return $this->entity(id: $objectId, data: $this->contactPersons[$objectId]);
			}
		);

		$registerConfig = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$registerConfig->method('getObjectService')->willReturnCallback(
			fn (): ?ObjectServiceInterface => $this->hasObjectService === true ? $this->objectService : null
		);
		$registerConfig->method('getRegisterIdForObjectType')->willReturnCallback(fn (): ?int => $this->whenConfigured(id: 1));
		$registerConfig->method('getSchemaIdForObjectType')->willReturnCallback(
			fn (string $type): ?int => in_array($type, $this->unconfiguredTypes, true) === true ? null : $this->whenConfigured(id: ['organization' => 2, 'contactPerson' => 3][$type])
		);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => match ($key) {
				'role_mapping' => (string) json_encode(['Gebruik-raadpleger' => ['Inkoop']]),
				default => $default,
			}
		);
		$roleGroupMap = new RoleGroupMap(appConfig: $appConfig);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);

		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => $params[$key] ?? $default);

		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(self::NOW);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		return new AccessReviewController(
			appName: 'stackiq',
			request: $request,
			userSession: $session,
			groupManager: $groupManager,
			userManager: $userManager,
			config: $config,
			registerConfig: $registerConfig,
			roleGrantSync: new RoleGrantSync(
				roleGroupMap: $roleGroupMap,
				groupManager: $groupManager,
				registerConfig: $registerConfig,
				logger: $logger
			),
			roleGroupMap: $roleGroupMap,
			timeFactory: $time,
			l10n: $l10n,
			logger: $logger
		);
	}//end controller()

	/**
	 * A user double; the colleague last signed in fourteen months ago.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn(ucfirst($uid));
		$user->method('isEnabled')->willReturn($uid !== 'newcomer');
		$user->method('getLastLogin')->willReturn(match ($uid) {
			'colleague' => strtotime('2025-09-14T08:00:00Z'),
			'fa' => self::NOW - 3600,
			default => 0,
		});
		return $user;
	}//end user()

	/**
	 * A group double over $this->groups.
	 *
	 * @param string $gid The group id.
	 *
	 * @return IGroup|null
	 */
	private function group(string $gid): ?IGroup {
		if (array_key_exists($gid, $this->groups) === false) {
			return null;
		}

		$group = $this->createMock(originalClassName: IGroup::class);
		$group->method('getGID')->willReturn($gid);
		$group->method('inGroup')->willReturnCallback(fn (IUser $user): bool => in_array($user->getUID(), $this->groups[$gid], true));
		$group->method('removeUser')->willReturnCallback(
			function (IUser $user) use ($gid): void {
				$this->groups[$gid] = array_values(array_diff($this->groups[$gid], [$user->getUID()]));
			}
		);
		$group->method('addUser')->willReturnCallback(
			function (IUser $user) use ($gid): void {
				$this->groups[$gid][] = $user->getUID();
			}
		);
		return $group;
	}//end group()

	/**
	 * An OpenRegister object double.
	 *
	 * @param string               $id   The UUID.
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(string $id, array $data): ObjectEntityInterface {
		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn($id);
		$entity->method('getObject')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * A functional administrator lists their own organisation: every person with an account,
	 * their roles and sources, last sign-in, enabled, reviewed at and by, and due.
	 *
	 * @return void
	 */
	public function testAFunctionalAdministratorListsTheirOwnOrganisation(): void {
		$response = $this->controller(uid: 'fa')->index(self::ORG);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$data = $response->getData();
		$this->assertSame(expected: 365, actual: $data['reviewIntervalDays']);
		$this->assertSame(
			expected: ['cp-colleague', 'cp-fa', 'cp-newcomer'],
			actual: array_column($data['results'], 'id'),
			message: 'No person without an account, nor of another organisation.'
		);

		[$colleague, $self, $newcomer] = $data['results'];
		$this->assertSame(expected: 'colleague', actual: $colleague['username']);
		$this->assertSame(expected: '2025-09-14T08:00:00+00:00', actual: $colleague['lastLogin']);
		$this->assertTrue(condition: $colleague['enabled']);
		$this->assertNull(actual: $colleague['accessReviewedAt']);
		$this->assertNull(actual: $colleague['accessReviewedBy']);
		$this->assertTrue(condition: $colleague['due'], message: 'Never reviewed is due.');
		$this->assertFalse(condition: $colleague['self']);
		$this->assertSame(
			expected: [
				[
					'role' => 'Gebruik-beheerder',
					'group' => 'gebruik-beheerder',
					'sources' => [['type' => 'contactPerson'], ['type' => 'organisationType', 'organisationType' => 'Municipality']],
					'removable' => true,
				],
				[
					'role' => 'Gebruik-raadpleger',
					'group' => 'gebruik-raadpleger',
					'sources' => [['type' => 'group', 'group' => 'Inkoop']],
					'removable' => false,
				],
				[
					'role' => 'Functioneel-beheerder',
					'group' => 'functioneel-beheerder',
					'sources' => [['type' => 'contactPerson']],
					'removable' => true,
				],
			],
			actual: $colleague['roles']
		);

		$this->assertTrue(condition: $self['self']);
		$this->assertFalse(condition: $self['due'], message: 'Reviewed a week ago is not due under a year.');
		$this->assertSame(expected: '2026-11-07T09:00:00+00:00', actual: $self['accessReviewedAt']);
		$this->assertSame(expected: 'root', actual: $self['accessReviewedBy']);

		$this->assertFalse(condition: $newcomer['enabled']);
		$this->assertNull(actual: $newcomer['lastLogin'], message: 'Never signed in is null, not 1970.');
	}//end testAFunctionalAdministratorListsTheirOwnOrganisation()

	/**
	 * A review older than the interval is due again.
	 *
	 * @spec openspec/specs/role-mapping-and-access-review/spec.md#scenario-an-information-manager-finds-who-has-not-signed-in-for-a-year
	 * @return void
	 */
	public function testAnOldReviewIsDue(): void {
		$this->contactPersons['cp-colleague']['accessReviewedAt'] = '2025-09-01T00:00:00+00:00';
		$this->contactPersons['cp-colleague']['accessReviewedBy'] = 'fa';

		$rows = $this->controller(uid: 'fa')->index(self::ORG)->getData()['results'];

		$this->assertTrue(condition: $rows[0]['due']);
		$this->assertSame(expected: 'fa', actual: $rows[0]['accessReviewedBy']);
	}//end testAnOldReviewIsDue()

	/**
	 * Another organisation's list is refused before any read; a Nextcloud admin gets it.
	 *
	 * @spec openspec/specs/role-mapping-and-access-review/spec.md#scenario-another-organisations-list-is-refused
	 * @return void
	 */
	public function testAnotherOrganisationIsRefusedAndAnAdminIsServed(): void {
		$controller = $this->controller(uid: 'fa');
		$this->objectService->expects($this->never())->method('searchObjects');
		$refused = $controller->index(self::OTHER);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $refused->getStatus());
		$this->assertArrayNotHasKey(key: 'results', array: $refused->getData());

		$admin = $this->controller(uid: 'root')->index(self::ORG);
		$this->assertSame(expected: Http::STATUS_OK, actual: $admin->getStatus());
		$this->assertCount(expectedCount: 3, haystack: $admin->getData()['results']);
	}//end testAnotherOrganisationIsRefusedAndAnAdminIsServed()

	/**
	 * Only admins and reviewer group members of the organisation may list it; anonymous gets 401.
	 *
	 * @return void
	 */
	public function testEveryoneElseIsRefused(): void {
		$this->assertSame(
			expected: Http::STATUS_FORBIDDEN,
			actual: $this->controller(uid: 'joe')->index(self::ORG)->getStatus(),
			message: 'A gebruik-beheerder is no reviewer.'
		);
		$this->assertSame(
			expected: Http::STATUS_FORBIDDEN,
			actual: $this->controller(uid: 'colleague')->index(self::ORG)->getStatus(),
			message: 'A reviewer without an active organisation reviews none.'
		);
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller(uid: 'fa')->index('')->getStatus());
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller(uid: null)->index(self::ORG)->getStatus());
	}//end testEveryoneElseIsRefused()

	/**
	 * A failing group lookup refuses rather than lets the caller through.
	 *
	 * @return void
	 */
	public function testAFailingCheckRefuses(): void {
		$this->groupsFail = true;

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller(uid: 'fa')->index(self::ORG)->getStatus());
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller(uid: 'fa')->confirm('cp-colleague')->getStatus());
		$this->assertSame(expected: [], actual: $this->patches);
	}//end testAFailingCheckRefuses()

	/**
	 * Without a configured register the list fails with 500, never with an empty success.
	 *
	 * @return void
	 */
	public function testAMissingRegisterIsAnError(): void {
		$this->configured = false;

		$response = $this->controller(uid: 'fa')->index(self::ORG);

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: 'The access review could not be read.', actual: $response->getData()['message']);
	}//end testAMissingRegisterIsAnError()

	/**
	 * Keep access records today and the reviewer on the contact person through OpenRegister.
	 *
	 * @spec openspec/specs/role-mapping-and-access-review/spec.md#scenario-a-reviewer-confirms-a-colleague
	 * @return void
	 */
	public function testKeepAccessRecordsTheReview(): void {
		$response = $this->controller(uid: 'fa')->confirm('cp-colleague');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(
			expected: ['id' => 'cp-colleague', 'accessReviewedAt' => '2026-11-14T12:00:00+00:00', 'accessReviewedBy' => 'fa', 'due' => false],
			actual: $response->getData()
		);
		$this->assertSame(
			expected: [
				[
					'id' => 'cp-colleague',
					'data' => ['accessReviewedAt' => '2026-11-14T12:00:00+00:00', 'accessReviewedBy' => 'fa'],
					'register' => 1,
					'schema' => 3,
					'rbac' => false,
				],
			],
			actual: $this->patches
		);

		$row = $this->controller(uid: 'fa')->index(self::ORG)->getData()['results'][0];
		$this->assertFalse(condition: $row['due'], message: 'After Keep access the row is no longer due.');
		$this->assertSame(expected: 'fa', actual: $row['accessReviewedBy']);
	}//end testKeepAccessRecordsTheReview()

	/**
	 * A reviewer cannot confirm, nor change, their own access.
	 *
	 * @spec openspec/specs/role-mapping-and-access-review/spec.md#scenario-a-reviewer-cannot-confirm-themselves
	 * @return void
	 */
	public function testAReviewerCannotReviewThemselves(): void {
		$confirm = $this->controller(uid: 'fa')->confirm('cp-fa');
		$withdraw = $this->controller(uid: 'fa', params: ['role' => 'Functioneel-beheerder'])->withdraw('cp-fa');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $confirm->getStatus());
		$this->assertSame(expected: 'You cannot review your own access.', actual: $confirm->getData()['message']);
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $withdraw->getStatus());
		$this->assertSame(expected: [], actual: $this->patches);
	}//end testAReviewerCannotReviewThemselves()

	/**
	 * A reviewer cannot confirm someone of another organisation; an admin can.
	 *
	 * @return void
	 */
	public function testConfirmingAnotherOrganisationIsRefused(): void {
		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller(uid: 'fa')->confirm('cp-anders')->getStatus());
		$this->assertSame(expected: [], actual: $this->patches);

		$this->assertSame(expected: Http::STATUS_OK, actual: $this->controller(uid: 'root')->confirm('cp-anders')->getStatus());
		$this->assertSame(expected: 'root', actual: $this->patches[0]['data']['accessReviewedBy']);
	}//end testConfirmingAnotherOrganisationIsRefused()

	/**
	 * A caller who reviews nothing is refused before the contact person is even read.
	 *
	 * @return void
	 */
	public function testANonReviewerIsRefusedBeforeAnyRead(): void {
		$controller = $this->controller(uid: 'joe');
		$this->objectService->expects($this->never())->method('find');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $controller->confirm('cp-colleague')->getStatus());
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $this->controller(uid: null)->confirm('cp-colleague')->getStatus());
	}//end testANonReviewerIsRefusedBeforeAnyRead()

	/**
	 * An unknown contact person is 404.
	 *
	 * @return void
	 */
	public function testAnUnknownContactPersonIsNotFound(): void {
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller(uid: 'fa')->confirm('cp-missing')->getStatus());
	}//end testAnUnknownContactPersonIsNotFound()

	/**
	 * An id OpenRegister answers with DoesNotExistException is 404 for confirm and withdraw, not a failed save (500).
	 *
	 * @return void
	 */
	public function testAnIdOpenRegisterDoesNotKnowIsNotFound(): void {
		$confirm  = $this->controller(uid: 'root')->confirm('cp-unknown-to-openregister');
		$withdraw = $this->controller(uid: 'root')->withdraw('cp-unknown-to-openregister');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $confirm->getStatus());
		$this->assertSame(expected: 'Contact person not found.', actual: $confirm->getData()['message']);
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $withdraw->getStatus());
		$this->assertSame(expected: [], actual: $this->patches);
	}//end testAnIdOpenRegisterDoesNotKnowIsNotFound()

	/**
	 * Remove role takes the role off the contact person, records the review and empties its group.
	 *
	 * @spec openspec/specs/role-mapping-and-access-review/spec.md#scenario-a-reviewer-withdraws-a-role
	 * @return void
	 */
	public function testRemoveRoleWithdrawsTheRoleAndItsGroup(): void {
		$response = $this->controller(uid: 'fa', params: ['role' => 'functioneel-beheerder'])->withdraw('cp-colleague');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus(), message: json_encode($response->getData()));
		$this->assertSame(expected: 'Functioneel-beheerder', actual: $response->getData()['role']);
		$this->assertTrue(condition: $response->getData()['removedFromGroup']);
		$this->assertSame(
			expected: ['roles' => ['Gebruik-beheerder'], 'accessReviewedAt' => '2026-11-14T12:00:00+00:00', 'accessReviewedBy' => 'fa'],
			actual: $this->patches[0]['data']
		);
		$this->assertSame(expected: ['fa'], actual: $this->groups['functioneel-beheerder']);
		$this->assertSame(
			expected: ['joe', 'colleague'],
			actual: $this->groups['gebruik-beheerder'],
			message: 'Another role group is left as it was.'
		);
	}//end testRemoveRoleWithdrawsTheRoleAndItsGroup()

	/**
	 * A role still granted by the organisation type leaves the contact person but the group stays.
	 *
	 * @return void
	 */
	public function testARoleStillDerivedKeepsItsGroup(): void {
		$response = $this->controller(uid: 'fa', params: ['role' => 'Gebruik-beheerder'])->withdraw('cp-colleague');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertFalse(condition: $response->getData()['removedFromGroup']);
		$this->assertSame(expected: ['Functioneel-beheerder'], actual: $this->patches[0]['data']['roles']);
		$this->assertContains(needle: 'colleague', haystack: $this->groups['gebruik-beheerder']);
	}//end testARoleStillDerivedKeepsItsGroup()

	/**
	 * A role from a mapped group is refused with the group named, and nothing is written.
	 *
	 * @return void
	 */
	public function testARoleFromAMappedGroupNamesTheGroup(): void {
		$response = $this->controller(uid: 'fa', params: ['role' => 'Gebruik-raadpleger'])->withdraw('cp-colleague');

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		$this->assertSame(expected: 'This role comes from the group Inkoop. Change that group instead.', actual: $response->getData()['message']);
		$this->assertSame(expected: [['type' => 'group', 'group' => 'Inkoop']], actual: $response->getData()['sources']);
		$this->assertSame(expected: [], actual: $this->patches);
	}//end testARoleFromAMappedGroupNamesTheGroup()

	/**
	 * A role from the organisation type alone is refused with the type named; an unheld role is 404; no role is 400.
	 *
	 * @return void
	 */
	public function testOtherWithdrawalsAreRefused(): void {
		$fromType = $this->controller(uid: 'fa', params: ['role' => 'Gebruik-beheerder'])->withdraw('cp-newcomer');
		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $fromType->getStatus());
		$this->assertSame(
			expected: 'This role comes from the organisation type Municipality. Change the role mapping instead.',
			actual: $fromType->getData()['message']
		);

		$this->assertSame(
			expected: Http::STATUS_NOT_FOUND,
			actual: $this->controller(uid: 'fa', params: ['role' => 'Aanbod-beheerder'])->withdraw('cp-newcomer')->getStatus()
		);
		$this->assertSame(
			expected: Http::STATUS_BAD_REQUEST,
			actual: $this->controller(uid: 'fa', params: ['role' => 'Ambtenaar'])->withdraw('cp-colleague')->getStatus()
		);
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $this->controller(uid: 'fa')->withdraw('cp-colleague')->getStatus());
		$this->assertSame(expected: [], actual: $this->patches);
	}//end testOtherWithdrawalsAreRefused()

	/**
	 * Every endpoint is open to non-admins and does its own check; each has a route.
	 *
	 * @return void
	 */
	public function testTheAuthPostureAndRoutes(): void {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$names = array_column($routes['routes'], 'url', 'name');

		foreach (['index' => 'GET', 'confirm' => 'POST', 'withdraw' => 'POST'] as $method => $verb) {
			$attributes = (new ReflectionMethod(AccessReviewController::class, $method))->getAttributes(NoAdminRequired::class);
			$this->assertCount(expectedCount: 1, haystack: $attributes, message: $method);
			$this->assertArrayHasKey(key: 'accessReview#' . $method, array: $names);
		}

		$this->assertSame(expected: '/api/access-review/{organisationUuid}', actual: $names['accessReview#index']);
		$this->assertSame(expected: '/api/access-review/{contactPersonId}/confirm', actual: $names['accessReview#confirm']);
		$this->assertSame(expected: '/api/access-review/{contactPersonId}/withdraw', actual: $names['accessReview#withdraw']);
	}//end testTheAuthPostureAndRoutes()

	/**
	 * A blank contact person id is not found, and nothing is read or written.
	 *
	 * @return void
	 */
	public function testABlankContactPersonIdIsNotFound(): void {
		$controller = $this->controller(uid: 'fa');
		$this->objectService->expects($this->never())->method('find');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $controller->confirm('   ')->getStatus());
		$this->assertSame(expected: [], actual: $this->patches);
	}//end testABlankContactPersonIdIsNotFound()

	/**
	 * Without OpenRegister a decision fails with 500 and says it was not saved.
	 *
	 * @return void
	 */
	public function testADecisionWithoutOpenRegisterIsAnError(): void {
		$this->hasObjectService = false;

		$response = $this->controller(uid: 'fa')->confirm('cp-colleague');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: 'The access review could not be saved.', actual: $response->getData()['message']);
		$this->assertSame(expected: [], actual: $this->patches);
	}//end testADecisionWithoutOpenRegisterIsAnError()

	/**
	 * A missing contact person schema, or a missing organisation schema, fails the list with 500.
	 *
	 * @return void
	 */
	public function testAMissingSchemaIsAnError(): void {
		foreach (['contactPerson', 'organization'] as $type) {
			$this->unconfiguredTypes = [$type];

			$response = $this->controller(uid: 'fa')->index(self::ORG);

			$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus(), message: $type);
			$this->assertSame(expected: 'The access review could not be read.', actual: $response->getData()['message']);
		}
	}//end testAMissingSchemaIsAnError()

	/**
	 * An organisation type that is not a string derives no organisation-type role.
	 *
	 * @return void
	 */
	public function testAnOddOrganisationTypeDerivesNoRole(): void {
		$this->organisationType = ['Municipality'];

		$rows = $this->controller(uid: 'fa')->index(self::ORG)->getData()['results'];

		$this->assertSame(
			expected: [['type' => 'contactPerson']],
			actual: $rows[0]['roles'][0]['sources'],
			message: 'Gebruik-beheerder comes only from the contact person.'
		);
	}//end testAnOddOrganisationTypeDerivesNoRole()

	/**
	 * A review date that cannot be read counts as due.
	 *
	 * @return void
	 */
	public function testAnUnreadableReviewDateIsDue(): void {
		$this->contactPersons['cp-fa']['accessReviewedAt'] = 'not a date';

		$rows = $this->controller(uid: 'fa')->index(self::ORG)->getData()['results'];

		$this->assertSame(expected: 'cp-fa', actual: $rows[1]['id']);
		$this->assertTrue(condition: $rows[1]['due']);
	}//end testAnUnreadableReviewDateIsDue()

	/**
	 * The given id while the register is configured, otherwise none.
	 *
	 * @param int|null $id The register or schema id.
	 *
	 * @return int|null The id, or null when nothing is configured.
	 */
	private function whenConfigured(?int $id): ?int {
		if ($this->configured === true) {
			return $id;
		}

		return null;

	}//end whenConfigured()

	/**
	 * A user the test instance knows, or null.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser|null The user.
	 */
	private function knownUser(string $uid): ?IUser {
		if (in_array($uid, ['fa', 'colleague', 'newcomer', 'anders', 'joe', 'root'], true) === false) {
			return null;
		}

		return $this->user(uid: $uid);

	}//end knownUser()

	/**
	 * A user preference: the active organisation for `core.organisation`,
	 * the default for anything else.
	 *
	 * @param string $uid     The user id.
	 * @param string $key     The app and key, joined by a dot.
	 * @param string $default The default value.
	 *
	 * @return string The value.
	 */
	private function userValue(string $uid, string $key, string $default): string {
		if ($key === 'core.organisation') {
			return ($this->activeOrganisation[$uid] ?? '');
		}

		return $default;

	}//end userValue()

	/**
	 * A group lookup that answers no list makes the caller no reviewer.
	 *
	 * @return void
	 */
	public function testGroupsThatAreNotAListRefuse(): void {
		$this->groupsNotAList = true;

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $this->controller(uid: 'fa')->index(self::ORG)->getStatus());
	}//end testGroupsThatAreNotAListRefuse()

	/**
	 * A search that answers a count instead of rows lists nobody.
	 *
	 * @return void
	 */
	public function testASearchAnsweringACountListsNobody(): void {
		$this->searchCount = 5;

		$response = $this->controller(uid: 'fa')->index(self::ORG);

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: [], actual: $response->getData()['results']);
	}//end testASearchAnsweringACountListsNobody()
}//end class
