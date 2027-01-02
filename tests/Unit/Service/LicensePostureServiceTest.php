<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use Exception;
use OCA\Stackiq\Service\LicensePosture\LicensePostureFigures;
use OCA\Stackiq\Service\LicensePosture\LicensePostureSaas;
use OCA\Stackiq\Service\LicensePosture\LicensePostureSeats;
use OCA\Stackiq\Service\LicensePosture\LicensePostureVendors;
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

		self::assertCount(3, $queries);
		foreach ($queries as $call) {
			self::assertTrue($call['rbac']);
			self::assertTrue($call['multitenancy']);
		}

		self::assertSame(['register' => 1, 'schema' => 20], $queries[0]['query']['@self']);
		self::assertSame(['register' => 1, 'schema' => 30], $queries[1]['query']['@self']);
		self::assertSame(['register' => 1, 'schema' => 40], $queries[2]['query']['@self']);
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

	public function testTheAnswerHoldsTheVendorRollupAndTheOrganisationReport(): void {
		$queries = [];
		$service = $this->service(
			results: [
				20 => [
					['id' => 'u1', 'module' => 'm1', 'consumer' => 'org-1', 'startDateInProduction' => '2025-01-01'],
					['id' => 'u2', 'module' => 'm2', 'consumer' => 'org-1', 'startDateInProduction' => '2025-01-01'],
				],
				30 => [
					['id' => 'm1', 'licentietype' => 'Open source', 'provider' => 'v1'],
					['id' => 'm2', 'licentietype' => 'Closed source', 'provider' => 'v1', 'name' => 'Closed suite'],
				],
				40 => [['usage' => 'u2', 'cost' => 100, 'costPeriod' => 'Monthly']],
			],
			queries: $queries
		);

		$posture = $service->portfolio(organisationUuid: 'org-1');

		self::assertSame(2, $posture['vendors'][0]['deployments']);
		self::assertSame(['Open source' => 1, 'Closed source' => 1, 'Unknown' => 0], $posture['vendors'][0]['mix']);
		self::assertEquals(1200, $posture['vendors'][0]['annualCost']);
		self::assertSame(['m2'], $posture['organisation']['closedContributors']);
		self::assertSame([['id' => 'm2', 'name' => 'Closed suite']], $posture['organisation']['closedModules']);
		self::assertSame(0.5, $posture['organisation']['openShare']);
	}//end testTheAnswerHoldsTheVendorRollupAndTheOrganisationReport()

	public function testAVendorCarriesItsOrganisationsName(): void {
		$queries = [];
		$service = $this->service(
			results: [
				20 => [['id' => 'u1', 'module' => 'm1', 'startDateInProduction' => '2025-01-01']],
				30 => [['id' => 'm1', 'licentietype' => 'Open source', 'provider' => 'v1']],
				50 => [['id' => 'v1', 'name' => 'Acme'], ['id' => 'v2', 'title' => 'Other']],
			],
			queries: $queries,
			config: ['register' => 1, 'gebruik_schema' => 20, 'module_schema' => 30, 'organisatie_schema' => 50]
		);

		$posture = $service->portfolio(organisationUuid: null);

		self::assertSame('v1', $posture['vendors'][0]['vendorId']);
		self::assertSame('Acme', $posture['vendors'][0]['vendorName']);
		self::assertContains(50, array_map(static fn (array $call): int => $call['query']['@self']['schema'], $queries));
	}//end testAVendorCarriesItsOrganisationsName()

	public function testASaasRowCarriesTheApplicationSupplierAndOrganisationNames(): void {
		$queries = [];
		$service = $this->service(
			results: [
				20 => [['id' => 'u1', 'module' => 'm1', 'consumer' => 'org-1', 'cloudServiceModel' => 'SaaS', 'boughtOutsideIt' => true]],
				30 => [['id' => 'm1', 'licentietype' => 'Closed source', 'provider' => 'v1', 'name' => 'Mailer']],
				50 => [['id' => 'v1', 'name' => 'Acme'], ['id' => 'org-1', 'name' => 'Gemeente Zuiddrecht']],
			],
			queries: $queries,
			config: ['register' => 1, 'gebruik_schema' => 20, 'module_schema' => 30, 'organisatie_schema' => 50]
		);

		$row = $service->portfolio(organisationUuid: null)['saas'][0];

		self::assertSame('Mailer', $row['applicationName']);
		self::assertSame('Acme', $row['supplierName']);
		self::assertSame('Gemeente Zuiddrecht', $row['organisationName']);
		self::assertTrue($row['boughtOutsideIt']);
	}//end testASaasRowCarriesTheApplicationSupplierAndOrganisationNames()

	public function testASeatRowCarriesTheApplicationAndOrganisationNamesOverUseFirst(): void {
		$queries = [];
		$service = $this->service(
			results: [
				20 => [['id' => 'u1', 'module' => 'm1', 'consumer' => 'org-1']],
				30 => [['id' => 'm1', 'licentietype' => 'Closed source', 'name' => 'Mailer']],
				40 => [
					['id' => 'c1', 'usage' => 'u1', 'contractNumber' => 'C-1', 'licenceMetric' => 'Per user', 'licencesBought' => 10, 'licencesInUse' => 8],
					['id' => 'c2', 'usage' => 'u1', 'contractNumber' => 'C-2', 'licenceMetric' => 'Per user', 'licencesBought' => 10, 'licencesInUse' => 14],
					['id' => 'c3', 'usage' => 'u1', 'contractNumber' => 'C-3', 'licenceMetric' => 'Per organisation', 'licencesBought' => 1, 'licencesInUse' => 1],
				],
				50 => [['id' => 'org-1', 'name' => 'Gemeente Zuiddrecht']],
			],
			queries: $queries,
			config: ['register' => 1, 'gebruik_schema' => 20, 'module_schema' => 30, 'contract_schema' => 40, 'organisatie_schema' => 50]
		);

		$seats = $service->portfolio(organisationUuid: null)['seats'];

		self::assertSame(['C-2', 'C-1'], array_column($seats, 'contractNumber'));
		self::assertSame('over', $seats[0]['state']);
		self::assertSame(4, $seats[0]['over']);
		self::assertSame('Mailer', $seats[0]['applicationName']);
		self::assertSame('Gemeente Zuiddrecht', $seats[0]['organisationName']);
	}//end testASeatRowCarriesTheApplicationAndOrganisationNamesOverUseFirst()

	public function testOutsideItOnlyKeepsTheSaasBoughtOutsideIt(): void {
		$queries = [];
		$service = $this->service(
			results: [
				20 => [
					['id' => 'u1', 'module' => 'm1', 'cloudServiceModel' => 'SaaS', 'boughtOutsideIt' => true],
					['id' => 'u2', 'module' => 'm1', 'cloudServiceModel' => 'SaaS'],
				],
				30 => [['id' => 'm1', 'licentietype' => 'Open source', 'provider' => 'v1']],
			],
			queries: $queries
		);

		self::assertCount(2, $service->portfolio(organisationUuid: null)['saas']);
		self::assertSame(['u1'], array_column($service->portfolio(organisationUuid: null, saasScope: 'outside-it')['saas'], 'usageId'));
	}//end testOutsideItOnlyKeepsTheSaasBoughtOutsideIt()

	public function testWithoutAnOrganisationSchemaAVendorIsNamedByItsId(): void {
		$queries = [];
		$service = $this->service(
			results: [
				20 => [['id' => 'u1', 'module' => 'm1', 'startDateInProduction' => '2025-01-01']],
				30 => [['id' => 'm1', 'licentietype' => 'Open source', 'provider' => 'v1']],
			],
			queries: $queries,
			config: ['register' => 1, 'gebruik_schema' => 20, 'module_schema' => 30]
		);

		$posture = $service->portfolio(organisationUuid: null);

		self::assertSame('v1', $posture['vendors'][0]['vendorName']);
		self::assertCount(2, $queries);
	}//end testWithoutAnOrganisationSchemaAVendorIsNamedByItsId()

	public function testWithoutAnOrganisationThereIsNoOrganisationReport(): void {
		$queries = [];
		$posture = $this->service(results: [], queries: $queries)->portfolio(organisationUuid: null);

		self::assertSame([], $posture['vendors']);
		self::assertArrayNotHasKey('organisation', $posture);
	}//end testWithoutAnOrganisationThereIsNoOrganisationReport()

	public function testWithoutAContractSchemaTheVendorsHaveNoCost(): void {
		$queries = [];
		$service = $this->service(
			results: [
				20 => [['id' => 'u1', 'module' => 'm1', 'startDateInProduction' => '2025-01-01']],
				30 => [['id' => 'm1', 'provider' => 'v1']],
			],
			queries: $queries,
			config: ['register' => 1, 'gebruik_schema' => 20, 'module_schema' => 30]
		);

		$posture = $service->portfolio(organisationUuid: null);

		self::assertCount(2, $queries);
		self::assertNull($posture['vendors'][0]['annualCost']);
	}//end testWithoutAContractSchemaTheVendorsHaveNoCost()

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
		$catalogue->method('getVoorzieningenConfig')->willReturn(($config ?? ['register' => 1, 'gebruik_schema' => 20, 'module_schema' => 30, 'contract_schema' => 40]));

		return new LicensePostureService(
			catalogue: $catalogue,
			appManager: $apps,
			container: $container,
			relations: new PortfolioReportDerivation(),
			figures: new LicensePostureFigures(),
			vendors: new LicensePostureVendors(),
			saas: new LicensePostureSaas(),
			seats: new LicensePostureSeats()
		);
	}//end service()
}//end class
