<?php

/**
 * Unit tests for ClaimedUsageService::answerAsMember().
 *
 * @category Test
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\Stackiq\Service\ClaimedUsageService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A supplier's member answers a claimed usage from the portal, where there is
 * no Nextcloud session and no active organisation.
 *
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-supplier-answers-a-claimed-usage-from-the-portal-req-port-006
 */
#[CoversClass(\OCA\Stackiq\Service\ClaimedUsageService::class)]
#[UsesClass(\OCA\Stackiq\Service\OpenRegisterLookup::class)]
#[UsesClass(\OCA\Stackiq\Service\ObjectSaver::class)]
#[UsesClass(\OCA\Stackiq\Service\SaveTarget::class)]
class ClaimedUsagePortalAnswerTest extends TestCase {

	private const SUPPLIER = 'org-centric';

	private const CLAIMANT = 'org-zuiddrecht';

	/**
	 * The object service double.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * The members of each organisation, as OpenRegister records them.
	 *
	 * @var array<string, list<string>>
	 */
	private array $members = [self::SUPPLIER => ['carla'], self::CLAIMANT => ['zara']];

	/**
	 * The service under test.
	 *
	 * @var ClaimedUsageService
	 */
	private ClaimedUsageService $service;

	/**
	 * Set up the service with no session user and mocked OpenRegister services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$settings = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenConfig')->willReturn(['register' => 2, 'gebruik_schema' => 10]);

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister']);

		$mapper = $this->createMock(originalClassName: OrganisationMapper::class);
		$mapper->method('findByUuid')->willReturnCallback(
			function (string $uuid): Organisation {
				if (isset($this->members[$uuid]) === false) {
					throw new RuntimeException('not found');
				}

				$organisation = new Organisation();
				$organisation->setUuid($uuid);
				$organisation->setUsers($this->members[$uuid]);
				return $organisation;
			}
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				'OCA\OpenRegister\Service\ObjectService' => $this->objectService,
				'OCA\OpenRegister\Db\OrganisationMapper' => $mapper,
			}
		);

		$this->service = new ClaimedUsageService(
			appManager: $appManager,
			container: $container,
			userSession: $session,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			settings: $settings
		);

	}//end setUp()

	/**
	 * A usage entity owned by an organisation.
	 *
	 * @param array<string, mixed> $data         The usage data.
	 * @param string               $organisation The owning organisation.
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function usage(array $data, string $organisation): ObjectEntity&MockObject {
		$usage = $this->createMock(originalClassName: ObjectEntity::class);
		$usage->method('getObject')->willReturn($data);
		$usage->method('getUuid')->willReturn('usage-1');
		$usage->method('getRegister')->willReturn('2');
		$usage->method('getSchema')->willReturn('10');
		$usage->method('getOrganisation')->willReturn($organisation);
		$usage->method('getOwner')->willReturn('zara');
		return $usage;

	}//end usage()

	/**
	 * A member of the provider accepts; the answer names that user.
	 *
	 * @return void
	 */
	public function testAMemberOfTheProviderAnswers(): void {
		$usage = $this->usage(data: ['provider' => ['id' => self::SUPPLIER]], organisation: self::CLAIMANT);
		$this->objectService->method('find')->willReturn($usage);
		$this->objectService->expects($this->never())->method('deleteObject');
		$this->objectService->expects($this->once())->method('saveObject')
			->with(
				$this->callback(callback: 
					static fn (array $object): bool => $object['providerResponse'] === 'accepted'
						&& $object['providerResponseBy'] === 'carla'
						&& $object['@self'] === ['organisation' => self::CLAIMANT, 'owner' => 'zara']
				)
			)
			->willReturn($usage);

		self::assertSame(expected: 'ok', actual: $this->service->answerAsMember(uuid: 'usage-1', answer: 'accepted', userId: 'carla')['status']);

	}//end testAMemberOfTheProviderAnswers()

	/**
	 * Someone outside the provider, the provider on its own usage, or a
	 * provider that cannot be read: refused before any write.
	 *
	 * @return void
	 */
	public function testAnyoneElseIsRefusedBeforeAWrite(): void {
		$this->objectService->expects($this->never())->method('saveObject');

		$claim = $this->usage(data: ['provider' => self::SUPPLIER], organisation: self::CLAIMANT);
		$own = $this->usage(data: ['provider' => self::SUPPLIER], organisation: self::SUPPLIER);
		$unknown = $this->usage(data: ['provider' => 'org-gone'], organisation: self::CLAIMANT);
		$this->objectService->method('find')->willReturnOnConsecutiveCalls($claim, $own, $unknown, $claim);

		self::assertSame(expected: 'forbidden', actual: $this->service->answerAsMember(uuid: 'usage-1', answer: 'declined', userId: 'zara')['status']);
		self::assertSame(expected: 'forbidden', actual: $this->service->answerAsMember(uuid: 'usage-1', answer: 'declined', userId: 'carla')['status']);
		self::assertSame(expected: 'forbidden', actual: $this->service->answerAsMember(uuid: 'usage-1', answer: 'declined', userId: 'carla')['status']);
		self::assertSame(expected: 'forbidden', actual: $this->service->answerAsMember(uuid: 'usage-1', answer: 'declined', userId: 'mallory')['status']);

	}//end testAnyoneElseIsRefusedBeforeAWrite()

	/**
	 * A wrong answer, a missing user or usage, and a usage that is not found.
	 *
	 * @return void
	 */
	public function testInvalidAndMissingRequests(): void {
		$this->objectService->expects($this->never())->method('saveObject');
		$this->objectService->method('find')->willThrowException(new RuntimeException('gone'));

		self::assertSame(expected: 'invalid', actual: $this->service->answerAsMember(uuid: 'usage-1', answer: 'maybe', userId: 'carla')['status']);
		self::assertSame(expected: 'invalid', actual: $this->service->answerAsMember(uuid: 'usage-1', answer: 'accepted', userId: '')['status']);
		self::assertSame(expected: 'invalid', actual: $this->service->answerAsMember(uuid: ' ', answer: 'accepted', userId: 'carla')['status']);
		self::assertSame(expected: 'not_found', actual: $this->service->answerAsMember(uuid: 'usage-9', answer: 'accepted', userId: 'carla')['status']);

	}//end testInvalidAndMissingRequests()

	/**
	 * Without a configured usage register or without OpenRegister the answer is
	 * unavailable and nothing is read.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredOrMissingRegisterIsUnavailable(): void {
		$cases = [
			'no usage schema configured' => [['register' => 2, 'gebruik_schema' => ''], ['openregister']],
			'OpenRegister not installed' => [['register' => 2, 'gebruik_schema' => 10], ['files']],
		];
		foreach ($cases as $name => [$config, $apps]) {
			$settings = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
			$settings->method('getVoorzieningenConfig')->willReturn($config);
			$appManager = $this->createMock(originalClassName: IAppManager::class);
			$appManager->method('getInstalledApps')->willReturn($apps);
			$container = $this->createMock(originalClassName: ContainerInterface::class);
			$container->expects($this->never())->method('get');

			$service = new ClaimedUsageService(
				appManager: $appManager,
				container: $container,
				userSession: $this->createMock(originalClassName: IUserSession::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				settings: $settings
			);

			self::assertSame(expected: ['status' => 'unavailable'], actual: $service->answerAsMember(uuid: 'usage-1', answer: 'accepted', userId: 'carla'), message: $name);
		}

	}//end testAnUnconfiguredOrMissingRegisterIsUnavailable()
}//end class
