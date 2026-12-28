<?php

/**
 * Tests for the failure paths of FacetService the other suites leave open:
 * an object service the container cannot build, an active organisation that
 * scopes or cannot be read, and element and relationship lookups that throw.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Stackiq\Service\ArchiMateService;
use OCA\Stackiq\Service\FacetService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\ViewQueryBuilder;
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
 * Pins how FacetService answers when its collaborators fail.
 */
#[CoversClass(\OCA\Stackiq\Service\FacetService::class)]
#[UsesClass(\OCA\Stackiq\Service\ViewQueryBuilder::class)]
#[UsesClass(\OCA\Stackiq\Service\DimensionResolution::class)]
final class FacetServiceFailurePathsTest extends TestCase {

	/**
	 * Every warning and error as [level, message, error].
	 *
	 * @var array<int, array{0: string, 1: string, 2: mixed}>
	 */
	private array $logged = [];

	/**
	 * Every base query sent to the object service.
	 *
	 * @var array<int, array>
	 */
	private array $queries = [];

	/**
	 * Build the service.
	 *
	 * @param object|null          $organisationService What the container answers for the organisation service.
	 * @param ArchiMateService|null $archiMateService   The ArchiMate service, or one that finds nothing.
	 * @param \Exception|null      $objectServiceFailure Thrown by the container for the object service.
	 *
	 * @return FacetService
	 */
	private function service(
		?object $organisationService = null,
		?ArchiMateService $archiMateService = null,
		?\Exception $objectServiceFailure = null,
	): FacetService {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query): array {
				$this->queries[] = $query;
				$modules = [['id' => 'm1', 'referenceComponents' => [['identifier' => 'rc-1']], 'standardVersions' => []]];
				return ['results' => $modules, 'total' => 1, 'page' => 1, 'pages' => 1];
			}
		);

		$organisationService ??= new class {
			/**
			 * No active organisation.
			 *
			 * @return null
			 */
			public function getActiveOrganisation() {
				return null;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($objectService, $organisationService, $objectServiceFailure) {
				if ($id === ObjectService::class) {
					if ($objectServiceFailure !== null) {
						throw $objectServiceFailure;
					}

					return $objectService;
				}

				return $organisationService;
			}
		);

		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getVoorzieningenConfig')->willReturn(['register' => '10', 'module_schema' => '20', 'dienst_schema' => '21']);

		if ($archiMateService === null) {
			$archiMateService = $this->createMock(ArchiMateService::class);
			$archiMateService->method('getElementObjects')->willReturn([]);
			$archiMateService->method('getRelationshipObjects')->willReturn([]);
		}

		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturn(null);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					$this->logged[] = [$level, $message, $context['error'] ?? null];
				}
			);
		}

		return new FacetService(
			container: $container,
			catalogue: $catalogue,
			archiMateService: $archiMateService,
			queryBuilder: new ViewQueryBuilder(),
			userSession: $userSession,
			logger: $logger,
			cacheFactory: $cacheFactory
		);
	}//end service()

	/**
	 * An object service the container cannot build is logged and the facets refuse.
	 *
	 * @return void
	 */
	public function testAnObjectServiceThatCannotBeBuiltIsLoggedAndRefused(): void {
		$service = $this->service(objectServiceFailure: new \RuntimeException('container broke'));

		try {
			$service->getFacets(schema: 'module');
			$this->fail('Expected the facets to refuse without an object service.');
		} catch (\RuntimeException $e) {
			$this->assertSame('OpenRegister ObjectService not available', $e->getMessage());
		}

		$this->assertSame([['error', 'FacetService: failed to get ObjectService', 'container broke']], $this->logged);
	}//end testAnObjectServiceThatCannotBeBuiltIsLoggedAndRefused()

	/**
	 * Without an explicit organisation the caller's active organisation scopes the count.
	 *
	 * @return void
	 */
	public function testTheActiveOrganisationScopesTheBaseQuery(): void {
		$organisation = new class {
			/**
			 * The organisation's uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'org-active';
			}
		};
		$organisationService = new class ($organisation) {
			/**
			 * Constructor.
			 *
			 * @param object $organisation The active organisation.
			 */
			public function __construct(private object $organisation) {
			}

			/**
			 * The active organisation.
			 *
			 * @return object
			 */
			public function getActiveOrganisation(): object {
				return $this->organisation;
			}
		};

		$this->service(organisationService: $organisationService)->getFacets(schema: 'module');

		$this->assertSame('org-active', $this->queries[0]['@self']['organisation'] ?? null);
		$this->assertSame([], $this->logged);
	}//end testTheActiveOrganisationScopesTheBaseQuery()

	/**
	 * An organisation that cannot be read is logged and the count runs unscoped by organisation.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrganisationIsLoggedAndLeavesTheQueryUnscoped(): void {
		$organisationService = new class {
			/**
			 * Fails to read the organisation.
			 *
			 * @return never
			 */
			public function getActiveOrganisation(): never {
				throw new \RuntimeException('no organisation');
			}
		};

		$this->service(organisationService: $organisationService)->getFacets(schema: 'module');

		$this->assertArrayNotHasKey('organisation', $this->queries[0]['@self']);
		// Read once for the cache key and once for the query; each failure is logged.
		$warning = ['warning', 'FacetService: failed to get current organisation from OpenRegister', 'no organisation'];
		$this->assertSame([$warning, $warning], $this->logged);
	}//end testAnUnreadableOrganisationIsLoggedAndLeavesTheQueryUnscoped()

	/**
	 * Element and relationship lookups that throw are logged and leave those facets empty.
	 *
	 * @return void
	 */
	public function testFailingElementAndRelationshipLookupsAreLoggedAndLeaveThoseFacetsEmpty(): void {
		$archiMateService = $this->createMock(ArchiMateService::class);
		$archiMateService->method('getElementObjects')->willThrowException(new \RuntimeException('elements broke'));
		$archiMateService->method('getRelationshipObjects')->willThrowException(new \RuntimeException('relations broke'));

		$result = $this->service(archiMateService: $archiMateService)->getFacets(schema: 'module');

		$this->assertSame(1, $result['_meta']['totalMatched']);
		$this->assertSame([], $result['applicationService']);
		$this->assertSame([], $result['domain']);
		$this->assertContains(['warning', 'FacetService: failed to resolve linked elements', 'elements broke'], $this->logged);
		$this->assertContains(
			['warning', 'FacetService: failed to resolve relationships for applicationService facet', 'relations broke'],
			$this->logged
		);
	}//end testFailingElementAndRelationshipLookupsAreLoggedAndLeaveThoseFacetsEmpty()
}//end class
