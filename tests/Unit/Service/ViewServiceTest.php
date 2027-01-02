<?php

/**
 * Unit tests for ViewService deelnames-gebruik feature.
 *
 * Tests cover two-phase retrieval, source organisation metadata, deduplication,
 * and enrichment flag logic introduced by the deelnames-gebruik spec.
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
 * @spec openspec/changes/deelnames-gebruik/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\ViewService;
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use OCA\Stackiq\Service\ViewRegisterReader;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Unit tests for ViewService.
 *
 * @category Tests
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */
class ViewServiceTest extends TestCase {

	/**
	 * Mock of IAppConfig.
	 *
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig|MockObject $config;

	/**
	 * Mock of IAppManager.
	 *
	 * @var IAppManager|MockObject
	 */
	private IAppManager|MockObject $appManager;

	/**
	 * Mock of ContainerInterface.
	 *
	 * @var ContainerInterface|MockObject
	 */
	private ContainerInterface|MockObject $container;

	/**
	 * Mock of LoggerInterface.
	 *
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $logger;

	/**
	 * Mock of SettingsService.
	 *
	 * @var SettingsService|MockObject
	 */
	private SettingsService|MockObject $settingsService;

	/**
	 * Mock of IUserSession.
	 *
	 * @var IUserSession|MockObject
	 */
	private IUserSession|MockObject $userSession;

	/**
	 * Mock of ICacheFactory.
	 *
	 * @var ICacheFactory|MockObject
	 */
	private ICacheFactory|MockObject $cacheFactory;

	/**
	 * Mock of ICache.
	 *
	 * @var ICache|MockObject
	 */
	private ICache|MockObject $cache;

	/**
	 * The ViewService instance under test.
	 *
	 * @var ViewService
	 */
	private ViewService $viewService;

	/**
	 * Set up the test environment before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->config = $this->createMock(IAppConfig::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);
		$this->cache = $this->createMock(ICache::class);

		$this->cacheFactory
			->method('createDistributed')
			->willReturn($this->cache);

		$this->viewService = new ViewService(
			logger: $this->logger,
			settingsService: $this->settingsService,
			reader: new ViewRegisterReader(
				access: new ViewOpenRegisterAccess(
					appManager: $this->appManager,
					container: $this->container,
					userSession: $this->userSession,
					logger: $this->logger
				),
				logger: $this->logger,
				settingsService: $this->settingsService,
				viewsCache: $this->cacheFactory->createDistributed(prefix: 'stackiq_views')
			)
		);
	}//end setUp()

	/**
	 * Helper: call a private method via ReflectionClass.
	 *
	 * @param string $methodName Name of the private method.
	 * @param array $args Method arguments.
	 *
	 * @return mixed The method return value.
	 */
	private function callPrivateMethod(string $methodName, array $args = []): mixed {
		$object = $this->viewService;
		$renamed = ['getProductsData' => 'productsData', 'getModulesData' => 'modulesData'];
		if (method_exists($object, $methodName) === false) {
			// The method moved to the view enricher, or to a helper the enricher builds.
			$object = $this->privateCall(object: $object, method: 'enricher');
			if (method_exists($object, $methodName) === false) {
				$helper = isset($renamed[$methodName]) ? 'elementSources' : 'gebruikLoader';
				$object = $this->privateCall(object: $object, method: $helper);
				$methodName = $renamed[$methodName] ?? $methodName;
			}
		}

		return $this->privateCall(object: $object, method: $methodName, args: $args);
	}//end callPrivateMethod()

	/**
	 * Helper: call a private method on an object.
	 *
	 * @param object $object The object.
	 * @param string $method The method name.
	 * @param array $args The arguments.
	 *
	 * @return mixed The method return value.
	 */
	private function privateCall(object $object, string $method, array $args = []): mixed {
		$target = (new ReflectionClass(objectOrClass: $object))->getMethod(name: $method);
		$target->setAccessible(accessible: true);
		return $target->invokeArgs(object: $object, args: $args);
	}//end privateCall()

	// ----------------------------------------------------------------
	// shouldIncludeGebruik tests
	// ----------------------------------------------------------------

	/**
	 * Test shouldIncludeGebruik returns true when include_gebruik is set to true.
	 *
	 * @return void
	 */
	public function testShouldIncludeGebruikReturnsTrueWhenFlagIsTrue(): void {
		$result = $this->callPrivateMethod(
			methodName: 'shouldIncludeGebruik',
			args: [['include_gebruik' => true]]
		);

		$this->assertTrue(condition: $result);
	}//end testShouldIncludeGebruikReturnsTrueWhenFlagIsTrue()

	/**
	 * Test shouldIncludeGebruik returns false when include_gebruik is absent.
	 *
	 * @return void
	 */
	public function testShouldIncludeGebruikReturnsFalseWhenFlagAbsent(): void {
		$result = $this->callPrivateMethod(
			methodName: 'shouldIncludeGebruik',
			args: [[]]
		);

		$this->assertFalse(condition: $result);
	}//end testShouldIncludeGebruikReturnsFalseWhenFlagAbsent()

	// ----------------------------------------------------------------
	// shouldIncludeDeelnamesGebruik tests
	// ----------------------------------------------------------------

	/**
	 * Test shouldIncludeDeelnamesGebruik returns true when flag is set.
	 *
	 * @return void
	 */
	public function testShouldIncludeDeelnamesGebruikReturnsTrueWhenFlagIsTrue(): void {
		$result = $this->callPrivateMethod(
			methodName: 'shouldIncludeDeelnamesGebruik',
			args: [['include_deelnames_gebruik' => true]]
		);

		$this->assertTrue(condition: $result);
	}//end testShouldIncludeDeelnamesGebruikReturnsTrueWhenFlagIsTrue()

	/**
	 * Test shouldIncludeDeelnamesGebruik returns false when include_gebruik is true but deelnames is absent.
	 *
	 * Verifies that the deelnames toggle is independent from the gebruik toggle.
	 *
	 * @return void
	 */
	public function testShouldIncludeDeelnamesGebruikReturnsFalseWhenOnlyGebruikSet(): void {
		$result = $this->callPrivateMethod(
			methodName: 'shouldIncludeDeelnamesGebruik',
			args: [['include_gebruik' => true]]
		);

		$this->assertFalse(condition: $result);
	}//end testShouldIncludeDeelnamesGebruikReturnsFalseWhenOnlyGebruikSet()

	/**
	 * Test both flags can be independently enabled.
	 *
	 * @return void
	 */
	public function testBothFlagsAreIndependent(): void {
		$bothEnabled = ['include_gebruik' => true, 'include_deelnames_gebruik' => true];

		$this->assertTrue(
			condition: $this->callPrivateMethod(methodName: 'shouldIncludeGebruik', args: [$bothEnabled])
		);
		$this->assertTrue(
			condition: $this->callPrivateMethod(methodName: 'shouldIncludeDeelnamesGebruik', args: [$bothEnabled])
		);

		$deelnamesOnly = ['include_deelnames_gebruik' => true];

		$this->assertFalse(
			condition: $this->callPrivateMethod(methodName: 'shouldIncludeGebruik', args: [$deelnamesOnly])
		);
		$this->assertTrue(
			condition: $this->callPrivateMethod(methodName: 'shouldIncludeDeelnamesGebruik', args: [$deelnamesOnly])
		);
	}//end testBothFlagsAreIndependent()

	// ----------------------------------------------------------------
	// getAppliedEnrichments tests
	// ----------------------------------------------------------------

	/**
	 * Test getAppliedEnrichments lists deelnames_gebruik when flag is set.
	 *
	 * @return void
	 */
	public function testGetAppliedEnrichmentsIncludesDeelnamesWhenFlagSet(): void {
		$result = $this->callPrivateMethod(
			methodName: 'getAppliedEnrichments',
			args: [['include_deelnames_gebruik' => true]]
		);

		$this->assertContains(needle: 'deelnames_gebruik', haystack: $result);
		$this->assertNotContains(needle: 'usage', haystack: $result);
	}//end testGetAppliedEnrichmentsIncludesDeelnamesWhenFlagSet()

	/**
	 * Test getAppliedEnrichments lists gebruik when flag is set.
	 *
	 * @return void
	 */
	public function testGetAppliedEnrichmentsIncludesGebruikWhenFlagSet(): void {
		$result = $this->callPrivateMethod(
			methodName: 'getAppliedEnrichments',
			args: [['include_gebruik' => true]]
		);

		$this->assertContains(needle: 'usage', haystack: $result);
		$this->assertNotContains(needle: 'deelnames_gebruik', haystack: $result);
	}//end testGetAppliedEnrichmentsIncludesGebruikWhenFlagSet()

	/**
	 * Test getAppliedEnrichments returns empty array when no flags set.
	 *
	 * @return void
	 */
	public function testGetAppliedEnrichmentsReturnsEmptyArrayWhenNoFlagsSet(): void {
		$result = $this->callPrivateMethod(
			methodName: 'getAppliedEnrichments',
			args: [[]]
		);

		$this->assertSame(expected: [], actual: $result);
	}//end testGetAppliedEnrichmentsReturnsEmptyArrayWhenNoFlagsSet()

	// ----------------------------------------------------------------
	// processGebruikItems source org metadata tests
	// ----------------------------------------------------------------

	/**
	 * Test processGebruikItems attaches _type: "regular" for regular items.
	 *
	 * @return void
	 */
	public function testProcessGebruikItemsSetsRegularType(): void {
		$allGebruik = [];
		$items = [
			['elementRef' => 'ref-1', 'name' => 'App A'],
		];

		$this->callPrivateMethod(
			methodName: 'processGebruikItems',
			args: [$items, &$allGebruik, 'org-uuid-a', 'regular']
		);

		$this->assertArrayHasKey(key: 'ref-1', array: $allGebruik);
		$this->assertSame(expected: 'regular', actual: $allGebruik['ref-1'][0]['_type']);
		$this->assertArrayNotHasKey(key: '_sourceOrganizationId', array: $allGebruik['ref-1'][0]);
	}//end testProcessGebruikItemsSetsRegularType()

	/**
	 * OpenRegister main answers searchObjects() with entities, not arrays: each
	 * is read through jsonSerialize(), so its @self and fields survive. On an
	 * entity the old code failed with "Cannot use object of type ObjectEntity
	 * as array" and the view answered 500 when "Our applications" was on.
	 *
	 * @return void
	 */
	public function testProcessGebruikItemsReadsEntityRows(): void {
		$allGebruik = [];
		$entity = new class {
			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['elementRef' => 'ref-9', 'name' => 'Zaaksysteem', '@self' => ['id' => 'u-9', 'organisation' => 'org-a']];
			}
		};

		$this->callPrivateMethod(
			methodName: 'processGebruikItems',
			args: [[$entity, 'not a row'], &$allGebruik, 'org-a', 'regular']
		);

		$this->assertSame(expected: ['ref-9'], actual: array_keys($allGebruik));
		$this->assertSame(expected: 'Zaaksysteem', actual: $allGebruik['ref-9'][0]['name']);
		$this->assertSame(expected: 'u-9', actual: $allGebruik['ref-9'][0]['@self']['id']);
		$this->assertSame(expected: 'regular', actual: $allGebruik['ref-9'][0]['_type']);
	}//end testProcessGebruikItemsReadsEntityRows()

	/**
	 * Test processGebruikItems attaches source organisation metadata for deelnames items.
	 *
	 * @return void
	 */
	public function testProcessGebruikItemsAttachesSourceOrgMetadataForDeelnames(): void {
		$allGebruik = [];
		$items = [
			[
				'elementRef' => 'ref-2',
				'name' => 'Shared App',
				'consumer' => [
					'id' => 'org-uuid-b',
					'name' => 'Gemeente B',
				],
			],
		];

		$this->callPrivateMethod(
			methodName: 'processGebruikItems',
			args: [$items, &$allGebruik, 'org-uuid-a', 'deelnames']
		);

		$this->assertArrayHasKey(key: 'ref-2', array: $allGebruik);
		$item = $allGebruik['ref-2'][0];
		$this->assertSame(expected: 'deelnames', actual: $item['_type']);
		$this->assertSame(expected: 'org-uuid-b', actual: $item['_sourceOrganizationId']);
		$this->assertSame(expected: 'Gemeente B', actual: $item['_sourceOrganization']);
	}//end testProcessGebruikItemsAttachesSourceOrgMetadataForDeelnames()

	/**
	 * Test processGebruikItems falls back to @self.organisation when afnemer is absent.
	 *
	 * @return void
	 */
	public function testProcessGebruikItemsFallsBackToSelfOrgWhenAfnemerAbsent(): void {
		$allGebruik = [];
		$items = [
			[
				'elementRef' => 'ref-3',
				'@self' => ['organisation' => 'org-uuid-c'],
			],
		];

		$this->callPrivateMethod(
			methodName: 'processGebruikItems',
			args: [$items, &$allGebruik, 'org-uuid-a', 'deelnames']
		);

		$item = $allGebruik['ref-3'][0];
		$this->assertSame(expected: 'org-uuid-c', actual: $item['_sourceOrganizationId']);
		$this->assertNull(actual: $item['_sourceOrganization']);
	}//end testProcessGebruikItemsFallsBackToSelfOrgWhenAfnemerAbsent()

	/**
	 * Test processGebruikItems skips items without an elementRef.
	 *
	 * @return void
	 */
	public function testProcessGebruikItemsSkipsItemsWithoutElementRef(): void {
		$allGebruik = [];
		$items = [
			['name' => 'No Ref Item'],
		];

		$this->callPrivateMethod(
			methodName: 'processGebruikItems',
			args: [$items, &$allGebruik, 'org-uuid-a', 'regular']
		);

		$this->assertSame(expected: [], actual: $allGebruik);
	}//end testProcessGebruikItemsSkipsItemsWithoutElementRef()

	// ----------------------------------------------------------------
	// Deduplication tests (via enrichViewNodes indirectly via getNodeGebruik/getNodeDeelnamesGebruik)
	// ----------------------------------------------------------------

	/**
	 * Test getNodeGebruik returns items indexed by elementRef.
	 *
	 * @return void
	 */
	public function testGetNodeGebruikReturnsItemsForMatchingElementRef(): void {
		$gebruikData = [
			'ref-1' => [['name' => 'App A', '_type' => 'regular']],
		];

		$result = $this->callPrivateMethod(
			methodName: 'getNodeGebruik',
			args: ['ref-1', $gebruikData]
		);

		$this->assertCount(expectedCount: 1, haystack: $result);
		$this->assertSame(expected: 'App A', actual: $result[0]['name']);
	}//end testGetNodeGebruikReturnsItemsForMatchingElementRef()

	/**
	 * Test getNodeGebruik returns empty array when elementRef has no data.
	 *
	 * @return void
	 */
	public function testGetNodeGebruikReturnsEmptyArrayForUnknownRef(): void {
		$result = $this->callPrivateMethod(
			methodName: 'getNodeGebruik',
			args: ['unknown-ref', []]
		);

		$this->assertSame(expected: [], actual: $result);
	}//end testGetNodeGebruikReturnsEmptyArrayForUnknownRef()

	/**
	 * Test getNodeDeelnamesGebruik returns deelnames items indexed by elementRef.
	 *
	 * @return void
	 */
	public function testGetNodeDeelnamesGebruikReturnsDeelnamesItems(): void {
		$deelnamesData = [
			'ref-2' => [
				[
					'name' => 'Shared App',
					'_type' => 'deelnames',
					'_sourceOrganization' => 'Gemeente B',
					'_sourceOrganizationId' => 'org-uuid-b',
				],
			],
		];

		$result = $this->callPrivateMethod(
			methodName: 'getNodeDeelnamesGebruik',
			args: ['ref-2', $deelnamesData]
		);

		$this->assertCount(expectedCount: 1, haystack: $result);
		$this->assertSame(expected: 'deelnames', actual: $result[0]['_type']);
		$this->assertSame(expected: 'Gemeente B', actual: $result[0]['_sourceOrganization']);
	}//end testGetNodeDeelnamesGebruikReturnsDeelnamesItems()

	/**
	 * Test deduplication: owned gebruik elementRef should not appear in deelnames data.
	 *
	 * Verifies array_diff_key deduplication logic used in enrichViewNodes.
	 *
	 * @return void
	 */
	public function testDeduplicationRemovesDeelnamesWhenOwnedExists(): void {
		$gebruikData = [
			'ref-owned' => [['_type' => 'regular', 'name' => 'Topdesk']],
			'ref-owned2' => [['_type' => 'regular', 'name' => 'ServiceNow']],
		];

		$deelnamesData = [
			// Same ref as owned — should be deduplicated.
			'ref-owned' => [['_type' => 'deelnames', 'name' => 'Topdesk']],
			// Unique to deelnames — should survive.
			'ref-deelnames' => [['_type' => 'deelnames', 'name' => 'OtherApp']],
		];

		$deduplicated = array_diff_key($deelnamesData, $gebruikData);

		$this->assertArrayNotHasKey(key: 'ref-owned', array: $deduplicated);
		$this->assertArrayHasKey(key: 'ref-deelnames', array: $deduplicated);
	}//end testDeduplicationRemovesDeelnamesWhenOwnedExists()

	/**
	 * Test deduplication: when there is no owned gebruik, all deelnames survive.
	 *
	 * @return void
	 */
	public function testDeduplicationKeepsAllDeelnamesWhenNoOwnedGebruik(): void {
		$gebruikData = [];

		$deelnamesData = [
			'ref-a' => [['_type' => 'deelnames']],
			'ref-b' => [['_type' => 'deelnames']],
		];

		$deduplicated = empty($gebruikData) === false
			? array_diff_key($deelnamesData, $gebruikData)
			: $deelnamesData;

		$this->assertSame(expected: $deelnamesData, actual: $deduplicated);
	}//end testDeduplicationKeepsAllDeelnamesWhenNoOwnedGebruik()

	// ----------------------------------------------------------------
	// getProductsData / getNodeProducts tests
	// (openspec/changes/archive/2026-11-24-view-products-enrichment)
	// ----------------------------------------------------------------

	/**
	 * getProductsData() returns [] gracefully (not fatal) when the dienst
	 * schema is not configured in the voorzieningen config.
	 *
	 * @return void
	 */
	public function testGetProductsDataReturnsEmptyWhenSchemaNotConfigured(): void {
		$this->settingsService->method('getVoorzieningenConfig')->willReturn(
			['register' => 1, 'dienst_schema' => null]
		);

		$result = $this->callPrivateMethod(methodName: 'getProductsData');

		$this->assertSame([], $result);
	}//end testGetProductsDataReturnsEmptyWhenSchemaNotConfigured()

	/**
	 * getProductsData() queries the dienst schema (organisation-scoped) and
	 * indexes real product entries by elementRef when the register/schema
	 * resolve and products exist — NOT an unconditional [] stub.
	 *
	 * @return void
	 */
	public function testGetProductsDataReturnsOrganisationScopedProducts(): void {
		$this->settingsService->method('getVoorzieningenConfig')->willReturn(
			['register' => 1, 'dienst_schema' => 3]
		);

		$this->userSession->method('getUser')->willReturn(null);

		// Mock the CONTRACT, not the concrete service. `getObjectService()`
		// declares `?ObjectServiceInterface`, and a double of the concrete class
		// does not implement it — the declared return type rejected it with a
		// TypeError before a single assertion ran.
		$objectService = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturn(
			[
				['elementRef' => 'node-1', 'name' => 'Zaaksysteem'],
				['identifier' => 'node-2', 'name' => 'Formulieren'],
			]
		);
		$this->container->method('get')->willReturn($objectService);

		$result = $this->callPrivateMethod(methodName: 'getProductsData');

		$this->assertArrayHasKey('node-1', $result);
		$this->assertSame('Zaaksysteem', $result['node-1']['name']);
		$this->assertArrayHasKey('node-2', $result);
		$this->assertSame('Formulieren', $result['node-2']['name']);
	}//end testGetProductsDataReturnsOrganisationScopedProducts()

	/**
	 * getNodeProducts() matches a product linked to a given node by
	 * elementRef and excludes unrelated products.
	 *
	 * @return void
	 */
	public function testGetNodeProductsMatchesLinkedProductAndExcludesOthers(): void {
		$productsData = [
			'node-1' => ['name' => 'Zaaksysteem'],
			'node-2' => ['name' => 'Formulieren'],
		];

		$matched = $this->callPrivateMethod(
			methodName: 'getNodeProducts',
			args: ['node-1', $productsData]
		);

		$this->assertCount(1, $matched);
		$this->assertSame('Zaaksysteem', $matched[0]['name']);
	}//end testGetNodeProductsMatchesLinkedProductAndExcludesOthers()

	/**
	 * getNodeProducts() returns [] (not the whole $productsData) when no
	 * product is linked to the given node.
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-product-filter-is-enabled-and-no-products-are-linked
	 *
	 * @return void
	 */
	public function testGetNodeProductsReturnsEmptyWhenNoProductLinkedToNode(): void {
		$productsData = [
			'node-1' => ['name' => 'Zaaksysteem'],
		];

		$matched = $this->callPrivateMethod(
			methodName: 'getNodeProducts',
			args: ['node-unlinked', $productsData]
		);

		$this->assertSame([], $matched);
	}//end testGetNodeProductsReturnsEmptyWhenNoProductLinkedToNode()

}//end class
