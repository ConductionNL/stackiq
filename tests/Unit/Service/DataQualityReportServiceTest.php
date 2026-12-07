<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\DataQualityDerivation;
use OCA\Stackiq\Service\DataQualityReportService;
use OCA\Stackiq\Service\PortfolioReportDerivation;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * REQ-CDQ-003: the report reads the declared rules and one bounded, organisation-scoped query.
 */
final class DataQualityReportServiceTest extends TestCase {
	public function testReportCountsTheDeclaredRulesOverTheOrganisationsUsages(): void {
		$queries = [];
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			static function (array $query) use (&$queries): array {
				$queries[] = $query;
				return [
					'results' => [
						['id' => 'u-1', 'module' => 'm-1', 'businessOwner' => 'marloes'],
						['id' => 'u-2', 'module' => 'm-2', 'businessOwner' => ''],
					],
					'total' => 2,
				];
			}
		);
		$objectService->method('find')->willReturnCallback(
			function (string|int $id): ObjectEntityInterface {
				$entity = $this->createMock(ObjectEntityInterface::class);
				$entity->method('getObject')->willReturn(['name' => ['m-1' => 'Mozard', 'm-2' => 'Djuma'][$id]]);
				return $entity;
			}
		);

		$schemaMapper = new class {
			public function find(int $id, bool $_rbac = true, bool $_multitenancy = true): object {
				return new class {
					public function getConfiguration(): array {
						return ['x-openregister-quality' => ['rules' => [['type' => 'required', 'field' => 'businessOwner']]]];
					}

					public function getProperties(): array {
						return ['businessOwner' => ['title' => 'Business owner']];
					}
				};
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $name) => str_ends_with($name, 'SchemaMapper') ? $schemaMapper : $objectService
		);
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister']);
		$settings = $this->createMock(CatalogueLocator::class);
		$settings->method('getVoorzieningenConfig')->willReturn(['register' => '1', 'gebruik_schema' => '20']);

		$report = (new DataQualityReportService(
			catalogue: $settings,
			appManager: $appManager,
			container: $container,
			logger: new NullLogger(),
			derivation: new DataQualityDerivation(),
			relations: new PortfolioReportDerivation()
		))->build(organisationUuid: 'zuiddrecht');

		self::assertSame('zuiddrecht', $queries[0]['consumer']);
		self::assertSame(['register' => 1, 'schema' => 20], $queries[0]['@self']);
		self::assertArrayHasKey('_limit', $queries[0]);
		self::assertSame([['type' => 'required', 'field' => 'businessOwner', 'weight' => 1.0, 'met' => 1, 'total' => 2, 'title' => 'Business owner']], $report['rules']);
		self::assertSame('Djuma', $report['lowest'][0]['name']);
		self::assertSame(['Business owner'], $report['lowest'][0]['missing']);
		self::assertSame(50, $report['summary']['completeness']);
		self::assertFalse($report['truncated']);
	}//end testReportCountsTheDeclaredRulesOverTheOrganisationsUsages()

	/**
	 * The report over stored usages; the schema mapper and module lookups can be made to fail.
	 *
	 * @param array<int, array<string, mixed>> $usages     The organisation's usages.
	 * @param bool                             $schemaFails Whether the usage schema cannot be read.
	 * @param list<string>                     $unreadable  Module ids whose lookup throws.
	 * @param LoggerInterface|null             $logger      The logger.
	 *
	 * @return array<string, mixed>
	 */
	private function reportOver(array $usages, bool $schemaFails = false, array $unreadable = [], ?LoggerInterface $logger = null): array {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjectsPaginated')->willReturn(['results' => $usages, 'total' => count($usages)]);
		$objectService->method('find')->willReturnCallback(
			function (string|int $id) use ($unreadable): ObjectEntityInterface {
				if (in_array((string) $id, $unreadable, true) === true) {
					throw new \RuntimeException('module locked');
				}

				$entity = $this->createMock(ObjectEntityInterface::class);
				$entity->method('getObject')->willReturn(['name' => 'Module ' . $id]);
				return $entity;
			}
		);

		$schemaMapper = new class($schemaFails) {
			/**
			 * Constructor.
			 *
			 * @param bool $fails Whether find throws.
			 */
			public function __construct(private bool $fails) {
			}

			/**
			 * The usage schema, declaring one rule.
			 *
			 * @param int  $id            The schema id.
			 * @param bool $_rbac         RBAC.
			 * @param bool $_multitenancy Multitenancy.
			 *
			 * @return object
			 */
			public function find(int $id, bool $_rbac = true, bool $_multitenancy = true): object {
				if ($this->fails === true) {
					throw new \RuntimeException('schema table locked');
				}

				return new class {
					/**
					 * The configuration.
					 *
					 * @return array<string, mixed>
					 */
					public function getConfiguration(): array {
						return ['x-openregister-quality' => ['rules' => [['type' => 'required', 'field' => 'businessOwner']]]];
					}

					/**
					 * The properties, without titles.
					 *
					 * @return array<string, mixed>
					 */
					public function getProperties(): array {
						return ['businessOwner' => []];
					}
				};
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $name) => str_ends_with($name, 'SchemaMapper') ? $schemaMapper : $objectService
		);
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister']);
		$settings = $this->createMock(CatalogueLocator::class);
		$settings->method('getVoorzieningenConfig')->willReturn(['register' => '1', 'gebruik_schema' => '20']);

		return (new DataQualityReportService(
			catalogue: $settings,
			appManager: $appManager,
			container: $container,
			logger: $logger ?? new NullLogger(),
			derivation: new DataQualityDerivation(),
			relations: new PortfolioReportDerivation()
		))->build(organisationUuid: 'zuiddrecht');
	}//end reportOver()

	/**
	 * An unreadable usage schema is a warning and the report holds no rules, rather than failing.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaGivesAReportWithoutRules(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('DataQualityReportService: usage schema not readable', ['error' => 'schema table locked']);

		$report = $this->reportOver(usages: [['id' => 'u-1', 'module' => 'm-1']], schemaFails: true, logger: $logger);

		self::assertSame([], $report['rules']);
		self::assertSame('zuiddrecht', $report['organisation']);
	}//end testAnUnreadableSchemaGivesAReportWithoutRules()

	/**
	 * A usage whose module cannot be read is listed without a name; a field without a title is named by its key.
	 *
	 * @return void
	 */
	public function testAnUnreadableModuleLeavesTheNameEmpty(): void {
		$report = $this->reportOver(
			usages: [['id' => 'u-1', 'module' => 'm-x'], ['id' => 'u-2', 'module' => 'm-x']],
			unreadable: ['m-x']
		);

		self::assertSame(['', ''], array_column($report['lowest'], 'name'));
		self::assertSame(['businessOwner'], $report['lowest'][0]['missing']);
		self::assertSame('businessOwner', $report['rules'][0]['title']);
	}//end testAnUnreadableModuleLeavesTheNameEmpty()

	/**
	 * A usage without an application gets no name, and no module is looked up for it.
	 *
	 * @return void
	 */
	public function testAUsageWithoutAModuleIsNotNamed(): void {
		$report = $this->reportOver(usages: [['id' => 'u-1'], ['id' => 'u-2', 'module' => 'm-2']]);

		$names = array_column($report['lowest'], 'name', 'id');
		self::assertArrayNotHasKey('u-1', array_filter($names));
		self::assertSame('Module m-2', $names['u-2']);
	}//end testAUsageWithoutAModuleIsNotNamed()
}//end class
