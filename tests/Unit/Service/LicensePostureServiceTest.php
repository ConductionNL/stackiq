<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use Exception;
use OCA\Stackiq\Service\LicensePosture\LicensePostureFigures;
use OCA\Stackiq\Service\LicensePostureService;
use OCA\Stackiq\Service\PortfolioReportDerivation;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use stdClass;

/**
 * The posture is read with the caller's rights and answers what it read.
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#scenario-a-reader-who-may-not-read-a-schema-gets-the-rest
 */
final class LicensePostureServiceTest extends TestCase {
	public function testBothReadsUseTheCallersRights(): void {
		$queries = [];
		$service = $this->service(results: [], queries: $queries);

		$service->portfolio(organisationUuid: null);

		self::assertCount(2, $queries);
		foreach ($queries as $call) {
			self::assertTrue($call['rbac']);
			self::assertTrue($call['multitenancy']);
		}

		self::assertSame(['register' => 1, 'schema' => 20], $queries[0]['query']['@self']);
		self::assertSame(['register' => 1, 'schema' => 30], $queries[1]['query']['@self']);
	}//end testBothReadsUseTheCallersRights()

	public function testAnOrganisationFiltersTheUsagesOnly(): void {
		$queries = [];
		$service = $this->service(results: [], queries: $queries);

		$service->portfolio(organisationUuid: 'org-1');

		self::assertSame('org-1', $queries[0]['query']['consumer']);
		self::assertArrayNotHasKey('consumer', $queries[1]['query']);
	}//end testAnOrganisationFiltersTheUsagesOnly()

	public function testAnUnreadableSchemaLeavesItsPartOut(): void {
		$queries = [];
		// The usages are readable, the modules answer nothing: the usages are counted as Unknown.
		$service = $this->service(
			results: [20 => [['module' => 'm1', 'startDateInProduction' => '2025-01-01']], 30 => []],
			queries: $queries
		);

		$posture = $service->portfolio(organisationUuid: null);

		self::assertSame(1, $posture['total']);
		self::assertSame(1, $posture['unknown']);
		self::assertNull($posture['openShare']);
	}//end testAnUnreadableSchemaLeavesItsPartOut()

	public function testAnEmptyLicenceMixIsAnObject(): void {
		$queries = [];
		$posture = $this->service(results: [], queries: $queries)->portfolio(organisationUuid: null);

		self::assertInstanceOf(stdClass::class, $posture['byLicense']);
	}//end testAnEmptyLicenceMixIsAnObject()

	public function testMissingSchemaConfigurationIsRefused(): void {
		$queries = [];
		$service = $this->service(results: [], queries: $queries, config: ['register' => 1]);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Voorzieningen configuration not found');

		$service->portfolio(organisationUuid: null);
	}//end testMissingSchemaConfigurationIsRefused()

	/**
	 * The service over a fake ObjectService answering per schema id.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $results Results by schema id.
	 * @param array<int, array<string, mixed>>             $queries Receives every search call.
	 * @param array<string, mixed>|null                    $config  The catalogue configuration.
	 *
	 * @return LicensePostureService The service.
	 */
	private function service(array $results, array &$queries, ?array $config = null): LicensePostureService {
		$objects = new class ($results, $queries) {
			/**
			 * @param array<int, array<int, array<string, mixed>>> $results Results by schema id.
			 * @param array<int, array<string, mixed>>             $queries Receives every call.
			 */
			public function __construct(private array $results, private array &$queries) {
			}

			/**
			 * @param array<string, mixed> $query The search.
			 * @param boolean $_rbac Whether rights apply.
			 * @param boolean $_multitenancy Whether tenancy applies.
			 *
			 * @return array<string, mixed> The page.
			 */
			public function searchObjectsPaginated(array $query, bool $_rbac, bool $_multitenancy): array {
				$this->queries[] = ['query' => $query, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];

				return ['results' => ($this->results[$query['@self']['schema']] ?? [])];
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getVoorzieningenConfig')->willReturn(($config ?? ['register' => 1, 'gebruik_schema' => 20, 'module_schema' => 30]));

		return new LicensePostureService(
			catalogue: $catalogue,
			appManager: $apps,
			container: $container,
			relations: new PortfolioReportDerivation(),
			figures: new LicensePostureFigures()
		);
	}//end service()
}//end class
