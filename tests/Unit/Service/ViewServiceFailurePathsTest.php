<?php

/**
 * Tests for the failure paths of ViewService the other suites leave open:
 * OpenRegister missing or failing, an organisation that cannot be read, and
 * enrichment reads that throw.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/dashboard-views-api/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\ViewService;
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use OCA\Stackiq\Service\ViewRegisterReader;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins how ViewService answers when its collaborators fail.
 */
#[CoversClass(\OCA\Stackiq\Service\ViewService::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
#[CoversClass(\OCA\Stackiq\Service\ViewElementSources::class)]
#[CoversClass(\OCA\Stackiq\Service\ViewEnricher::class)]
#[CoversClass(\OCA\Stackiq\Service\ViewGebruikLoader::class)]
#[UsesClass(\OCA\Stackiq\Service\ViewModuleExpander::class)]
#[CoversClass(\OCA\Stackiq\Service\ViewOpenRegisterAccess::class)]
#[UsesClass(\OCA\Stackiq\Service\ViewRegisterReader::class)]
#[UsesClass(\OCA\Stackiq\Service\ViewTransformer::class)]
final class ViewServiceFailurePathsTest extends TestCase {

	/**
	 * Every log line as [level, message, error].
	 *
	 * @var array<int, array{0: string, 1: string, 2: mixed}>
	 */
	private array $logged = [];

	/**
	 * The cache keys read.
	 *
	 * @var array<int, string>
	 */
	private array $cacheKeys = [];

	/**
	 * Whether OpenRegister is installed.
	 *
	 * @var boolean
	 */
	private bool $installed = true;

	/**
	 * What the cache holds for any key.
	 *
	 * @var mixed
	 */
	private mixed $cached = null;

	/**
	 * Thrown by the container for the object service, when set.
	 *
	 * @var \Exception|null
	 */
	private ?\Exception $containerFailure = null;

	/**
	 * Thrown by the organisation service, when set.
	 *
	 * @var \Exception|null
	 */
	private ?\Exception $organisationFailure = null;

	/**
	 * Thrown by every search, when set.
	 *
	 * @var \Exception|null
	 */
	private ?\Exception $searchFailure = null;

	/**
	 * Thrown by the register config reads, when set.
	 *
	 * @var \Exception|null
	 */
	private ?\Exception $configFailure = null;

	/**
	 * Build the service.
	 *
	 * @return ViewService
	 */
	private function service(): ViewService {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(fn (): bool => $this->installed);

		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->method('getAmefConfig')->willReturnCallback(
			fn (): array => $this->config(
				['register' => 'amef', 'register_id' => 'amef', 'view_schema' => 'view', 'module_schema' => 'module', 'gebruik_schema' => 'gebruik']
			)
		);
		$settingsService->method('getVoorzieningenConfig')->willReturnCallback(
			fn (): array => $this->config(
				['register' => 'voorzieningen', 'gebruik_schema' => 'gebruik', 'module_schema' => 'module', 'dienst_schema' => 'dienst']
			)
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$organisationService = $this->createMock(OrganisationService::class);
		$organisationService->method('getActiveOrganisation')->willReturnCallback(
			function (): Organisation {
				if ($this->organisationFailure !== null) {
					throw $this->organisationFailure;
				}

				$organisation = new Organisation();
				$organisation->setUuid('org-own');
				return $organisation;
			}
		);

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturnCallback(
			function (): array {
				if ($this->searchFailure !== null) {
					throw $this->searchFailure;
				}

				return [];
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($objectService, $organisationService) {
				if ($id === ObjectServiceInterface::class) {
					if ($this->containerFailure !== null) {
						throw $this->containerFailure;
					}

					return $objectService;
				}

				return $organisationService;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					$this->logged[] = [$level, $message, $context['error'] ?? null];
				}
			);
		}

		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(
			function (string $key): mixed {
				$this->cacheKeys[] = $key;
				return $this->cached;
			}
		);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);

		return new ViewService(
			logger: $logger,
			settingsService: $settingsService,
			reader: new ViewRegisterReader(
				access: new ViewOpenRegisterAccess(
					appManager: $appManager,
					container: $container,
					userSession: $userSession,
					logger: $logger
				),
				logger: $logger,
				settingsService: $settingsService,
				viewsCache: $cacheFactory->createDistributed(prefix: 'stackiq_views')
			)
		);
	}//end service()

	/**
	 * A register config, or the config failure.
	 *
	 * @param array<string, string> $config The config.
	 *
	 * @return array<string, string>
	 */
	private function config(array $config): array {
		if ($this->configFailure !== null) {
			throw $this->configFailure;
		}

		return $config;
	}//end config()

	/**
	 * The log lines at one level, as [message, error].
	 *
	 * @param string $level The level.
	 *
	 * @return array<int, array{0: string, 1: mixed}>
	 */
	private function loggedAt(string $level): array {
		$lines = array_filter($this->logged, fn (array $line): bool => $line[0] === $level);
		return array_values(array_map(fn (array $line): array => [$line[1], $line[2]], $lines));
	}//end loggedAt()

	/**
	 * One cached imported view with a single node.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function cachedViews(): array {
		return [
			[
				'id' => 'view-1',
				'identifier' => 'id-view-1',
				'name' => 'Overzicht',
				'origin' => 'imported',
				'viewNodes' => [['identifier' => 'node-1', 'elementRef' => 'el-1']],
			],
		];
	}//end cachedViews()

	/**
	 * Without OpenRegister the list answers a failure with no views and logs it.
	 *
	 * @return void
	 */
	public function testGetAllViewsWithoutOpenRegisterAnswersAFailure(): void {
		$this->installed = false;

		$result = $this->service()->getAllViews();

		$this->assertSame(
			['success' => false, 'error' => 'OpenRegister ObjectService not available', 'views' => [], 'count' => 0],
			$result
		);
		$this->assertSame([['Failed to get all views', 'OpenRegister ObjectService not available']], $this->loggedAt('error'));
	}//end testGetAllViewsWithoutOpenRegisterAnswersAFailure()

	/**
	 * An object service the container cannot build is logged as a warning and treated as missing.
	 *
	 * @return void
	 */
	public function testAnObjectServiceThatCannotBeBuiltIsLoggedAndTreatedAsMissing(): void {
		$this->containerFailure = new \RuntimeException('container broke');

		$result = $this->service()->getAllViews();

		$this->assertFalse($result['success']);
		$this->assertSame('OpenRegister ObjectService not available', $result['error']);
		$this->assertContains(['Failed to get ObjectService', 'container broke'], $this->loggedAt('warning'));
	}//end testAnObjectServiceThatCannotBeBuiltIsLoggedAndTreatedAsMissing()

	/**
	 * Without OpenRegister one view answers a failure too.
	 *
	 * @return void
	 */
	public function testGetViewWithoutOpenRegisterAnswersAFailure(): void {
		$this->installed = false;

		$result = $this->service()->getView('view-1');

		$this->assertFalse($result['success']);
		$this->assertSame('OpenRegister ObjectService not available', $result['error']);
		$this->assertNull($result['view'] ?? null);
	}//end testGetViewWithoutOpenRegisterAnswersAFailure()

	/**
	 * An organisation that cannot be read is logged, and the cache key falls back to the user alone.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrganisationIsLoggedAndKeysTheCacheByUserOnly(): void {
		$this->organisationFailure = new \RuntimeException('no organisation');
		$this->cached = [];

		$result = $this->service()->getAllViews();

		$this->assertTrue($result['success']);
		$this->assertSame(['views_list_'.hash('sha256', "alice\n")], $this->cacheKeys);
		$this->assertContains(['Failed to get current organisation from OpenRegister', 'no organisation'], $this->loggedAt('warning'));
	}//end testAnUnreadableOrganisationIsLoggedAndKeysTheCacheByUserOnly()

	/**
	 * Enrichment reads that throw are logged one by one and leave the views unenriched but listed.
	 *
	 * @return void
	 */
	public function testFailingEnrichmentReadsAreLoggedAndTheViewsStillList(): void {
		$this->cached = $this->cachedViews();
		$this->configFailure = new \RuntimeException('config broke');

		$result = $this->service()->getAllViews(
			[
				'include_products' => true,
				'include_modules' => true,
				'include_gebruik' => true,
				'include_deelnames_gebruik' => true,
			]
		);

		$this->assertTrue($result['success']);
		$this->assertSame(1, $result['count']);
		$this->assertSame(['products', 'modules', 'usage', 'deelnames_gebruik'], $result['enrichments_applied']);
		$errors = $this->loggedAt('error');
		$this->assertContains(['Failed to get modules data', 'config broke'], $errors);
		$this->assertContains(['Failed to get gebruik data', 'config broke'], $errors);
		$this->assertContains(['Failed to get deelnames gebruik data', 'config broke'], $errors);
		$this->assertSame($this->cachedViews()[0]['name'], $result['views'][0]['name']);
	}//end testFailingEnrichmentReadsAreLoggedAndTheViewsStillList()

	/**
	 * A failing products search is logged and leaves the products empty.
	 *
	 * @return void
	 */
	public function testAFailingProductsSearchIsLogged(): void {
		$this->cached = $this->cachedViews();
		$this->searchFailure = new \RuntimeException('search broke');

		$result = $this->service()->getAllViews(['include_products' => true]);

		$this->assertTrue($result['success']);
		$this->assertSame(['products'], $result['enrichments_applied']);
		$this->assertSame([['Failed to get products data', 'search broke']], $this->loggedAt('error'));
	}//end testAFailingProductsSearchIsLogged()

	/**
	 * Without OpenRegister the usage enrichments are empty, not a failure.
	 *
	 * @return void
	 */
	public function testUsageEnrichmentsWithoutOpenRegisterAreEmpty(): void {
		$this->installed = false;
		$this->cached = $this->cachedViews();

		$result = $this->service()->getAllViews(['include_gebruik' => true, 'include_deelnames_gebruik' => true]);

		$this->assertTrue($result['success']);
		$this->assertSame([], $this->loggedAt('error'));
		$this->assertSame(['usage', 'deelnames_gebruik'], $result['enrichments_applied']);
		$this->assertSame($this->cachedViews()[0]['viewNodes'], $result['views'][0]['viewNodes']);
	}//end testUsageEnrichmentsWithoutOpenRegisterAreEmpty()
}//end class
