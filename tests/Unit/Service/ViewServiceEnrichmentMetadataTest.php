<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\ViewEnricher;
use OCA\Stackiq\Service\ViewService;
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use OCA\Stackiq\Service\ViewRegisterReader;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The `_enrichment` block of one enriched view, and the organisation it names.
 *
 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-must-support-organization-context
 */
final class ViewServiceEnrichmentMetadataTest extends TestCase {

	/**
	 * The signed-in user, null for nobody.
	 *
	 * @var string|null
	 */
	private ?string $currentUserId = null;

	/**
	 * The organisation OpenRegister reports as active.
	 *
	 * @var string|null
	 */
	private ?string $activeOrganisation = null;

	/**
	 * Organisation names by uuid.
	 *
	 * @var array<string, string>
	 */
	private array $organisationNames = [];

	/**
	 * The distributed cache.
	 *
	 * @var array<string, mixed>
	 */
	private array $cacheStore = [];

	/**
	 * OpenRegister's object service.
	 *
	 * @var ObjectServiceInterface
	 */
	private ObjectServiceInterface $objectService;

	/**
	 * The access the service reads through.
	 *
	 * @var ViewOpenRegisterAccess|null
	 */
	private ?ViewOpenRegisterAccess $access = null;

	/**
	 * The service under test.
	 *
	 * @var ViewService
	 */
	private ViewService $viewService;

	/**
	 * Build the service over mocked OpenRegister services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);

		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->method('getAmefConfig')->willReturn(
			['register_id' => 'amef', 'view_schema' => 'view']
		);

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturnCallback(
			function (): ?IUser {
				if ($this->currentUserId === null) {
					return null;
				}

				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($this->currentUserId);
				return $user;
			}
		);

		$organisationService = $this->createMock(OrganisationService::class);
		$organisationService->method('getActiveOrganisation')->willReturnCallback(
			function (): ?Organisation {
				if ($this->activeOrganisation === null) {
					return null;
				}

				$organisation = new Organisation();
				$organisation->setUuid($this->activeOrganisation);
				return $organisation;
			}
		);
		$organisationService->method('organisation')->willReturnCallback(
			function (string $uuid): Organisation {
				$organisation = new Organisation();
				$organisation->setUuid($uuid);
				$organisation->setName($this->organisationNames[$uuid] ?? '');
				return $organisation;
			}
		);
		$organisationService->method('hasAccessToOrganisation')->willReturn(true);
		$this->access = null;

		$this->objectService = $this->createMock(ObjectServiceInterface::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($organisationService) {
				if ($id === ObjectServiceInterface::class) {
					return $this->objectService;
				}

				if ($id === OrganisationService::class) {
					return $organisationService;
				}

				throw new \RuntimeException('Unexpected container id ' . $id);
			}
		);

		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(
			fn (string $key) => $this->cacheStore[$key] ?? null
		);
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value, int $ttl = 0): bool {
				$this->cacheStore[$key] = $value;
				return true;
			}
		);

		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);

		$this->viewService = new ViewService(
			logger: $this->createMock(LoggerInterface::class),
			settingsService: $settingsService,
			reader: new ViewRegisterReader(
				access: $this->access = new ViewOpenRegisterAccess(
					appManager: $appManager,
					container: $container,
					userSession: $userSession,
					logger: $this->createMock(LoggerInterface::class)
				),
				logger: $this->createMock(LoggerInterface::class),
				settingsService: $settingsService,
				viewsCache: $cacheFactory->createDistributed(prefix: 'stackiq_views')
			)
		);
	}//end setUp()

	/**
	 * A view read from the register.
	 *
	 * @param array<string, mixed> $data Its data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * Answer one stored view with a referentiecomponent of the given id.
	 *
	 * @return void
	 */
	private function storeView(): void {
		$view = [
			'id' => 'view-1',
			'name' => 'GEMMA view',
			'origin' => 'imported',
			'viewNodes' => [
				['viewNodeId' => 'vn-r1', 'modelNodeId' => 'rc-1', 'name' => 'Zaakregistratie', 'x' => 100, 'y' => 200, 'width' => 300, 'height' => 150],
			],
		];
		$this->objectService->method('find')->willReturnCallback(
			fn (int|string $id): ?ObjectEntityInterface => $id === 'view-1' ? $this->entity($view) : null
		);
	}//end storeView()

	/**
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-response-includes-metadata-about-enrichment
	 */
	public function testAnEnrichedViewSaysWhatWasAddedForWhichOrganisationAndWhen(): void {
		$this->currentUserId = 'alice';
		$this->activeOrganisation = 'org-a';
		$this->organisationNames = ['org-a' => 'Gemeente Aa'];
		$this->storeView();

		$before = time();
		$result = $this->viewService->getView(viewId: 'view-1', options: ['include_modules' => true]);

		$this->assertTrue($result['success']);
		$this->assertArrayHasKey('_enrichment', $result);
		$meta = $result['_enrichment'];
		// No module register is configured here, so nothing is added; the counts are tested on the enricher below.
		$this->assertSame(0, $meta['modules_count']);
		$this->assertSame(0, $meta['deelnames_count']);
		$this->assertSame(['uuid' => 'org-a', 'name' => 'Gemeente Aa'], $meta['organization']);
		$stamp = \DateTimeImmutable::createFromFormat(DATE_ATOM, $meta['timestamp']);
		$this->assertNotFalse($stamp, 'the timestamp is ISO 8601');
		$this->assertGreaterThanOrEqual($before, $stamp->getTimestamp());
	}

	/**
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-response-includes-metadata-about-enrichment
	 */
	public function testAPlainViewHasNoEnrichmentBlock(): void {
		$this->currentUserId = 'alice';
		$this->activeOrganisation = 'org-a';
		$this->storeView();

		$result = $this->viewService->getView(viewId: 'view-1');

		$this->assertTrue($result['success']);
		$this->assertArrayNotHasKey('_enrichment', $result);
	}

	/**
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-active-organization-is-used-by-default
	 */
	public function testTheActiveOrganisationIsUsedWithoutAParameter(): void {
		$this->currentUserId = 'alice';
		$this->activeOrganisation = 'org-a';
		$this->organisationNames = ['org-a' => 'Gemeente Aa', 'org-b' => 'Gemeente Bee'];
		$this->storeView();

		$result = $this->viewService->getView(viewId: 'view-1', options: ['include_modules' => true]);

		$this->assertSame('org-a', $this->access->currentOrganisation());
		$this->assertSame('org-a', $result['_enrichment']['organization']['uuid']);
	}

	/**
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-organization-parameter-overrides-active-organization
	 */
	public function testAnOverriddenOrganisationIsNamedInsteadOfTheActiveOne(): void {
		$this->currentUserId = 'alice';
		$this->activeOrganisation = 'org-a';
		$this->organisationNames = ['org-a' => 'Gemeente Aa', 'org-b' => 'Gemeente Bee'];
		$this->storeView();

		$this->assertTrue($this->access->useOrganisation(uuid: 'org-b'));
		$result = $this->viewService->getView(viewId: 'view-1', options: ['include_modules' => true]);

		$this->assertSame(['uuid' => 'org-b', 'name' => 'Gemeente Bee'], $result['_enrichment']['organization']);
	}

	/**
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-response-includes-metadata-about-enrichment
	 */
	public function testAnOrganisationWithoutANameIsStillNamedByItsUuid(): void {
		$this->currentUserId = 'alice';
		$this->activeOrganisation = 'org-c';
		$this->storeView();

		$result = $this->viewService->getView(viewId: 'view-1', options: ['include_modules' => true]);

		$this->assertSame(['uuid' => 'org-c', 'name' => null], $result['_enrichment']['organization']);
	}

	/**
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-response-includes-metadata-about-enrichment
	 */
	public function testTheCountsAreTheModuleNodesAndDeelnamesRowsOfTheView(): void {
		$this->currentUserId = 'alice';
		$this->activeOrganisation = 'org-a';
		$enricher = new ViewEnricher(
			logger: $this->createMock(LoggerInterface::class),
			settingsService: $this->createMock(SettingsService::class),
			access: $this->access
		);
		$view = [
			'viewNodes' => [
				['viewNodeId' => 'r1', 'modelNodeId' => 'rc-1', 'deelnamesGebruik' => [['id' => 'd1'], ['id' => 'd2']]],
				['viewNodeId' => 'r2', 'modelNodeId' => 'rc-2', 'deelnamesGebruik' => [['id' => 'd3']]],
				['viewNodeId' => 'm1', 'modelNodeId' => 'mod-1', '_isModuleExpansion' => true],
				['viewNodeId' => 'm2', 'modelNodeId' => 'mod-2', '_isModuleExpansion' => true],
				['viewNodeId' => 'm3', 'modelNodeId' => 'mod-3', '_isModuleExpansion' => true],
				['viewNodeId' => 'plain'],
			],
		];

		$meta = $enricher->enrichmentMetadata(view: $view);

		$this->assertSame(3, $meta['modules_count']);
		$this->assertSame(3, $meta['deelnames_count']);
		$this->assertSame('org-a', $meta['organization']['uuid']);
	}
}
