<?php

/**
 * SettingsService::autoConfigureAfterImport() once the voorzieningen register
 * is found: AMEF and OpenCatalogi run after it, their outcome is returned, and
 * the run is marked completed whether or not those two optional steps succeed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @spec openspec/specs/settings-service/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\RegisterService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCA\Stackiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\DB\IResult;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The successful auto-configuration run.
 */
#[CoversClass(SettingsService::class)]
final class SettingsServiceAutoConfigureAfterImportSuccessTest extends TestCase {

	/**
	 * The stackiq (voorzieningen) register, with inline schemas.
	 *
	 * @var array<string, mixed>
	 */
	private const STACKIQ_REGISTER = [
		'id' => 12,
		'slug' => 'stackiq',
		'schemas' => [
			['id' => 1, 'slug' => 'organization'],
			['id' => 7, 'slug' => 'sector'],
		],
	];

	/**
	 * A register carrying the AMEF core schemas.
	 *
	 * @var array<string, mixed>
	 */
	private const AMEF_REGISTER = [
		'id' => 30,
		'slug' => 'amef',
		'schemas' => [
			['id' => 40, 'slug' => 'model'],
			['id' => 41, 'slug' => 'element'],
			['id' => 42, 'slug' => 'relation'],
			['id' => 43, 'slug' => 'view'],
			['id' => 44, 'slug' => 'organization'],
		],
	];

	/**
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $config;

	/**
	 * Values written to the app config, as [app, key, value].
	 *
	 * @var list<array{0: string, 1: string, 2: string}>
	 */
	private array $written = [];

	/**
	 * The voorzieningen config the run persisted.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $voorzieningen = null;

	/**
	 * The AMEF config the run persisted.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $amef = null;

	/**
	 * Build the service.
	 *
	 * @param list<array<string, mixed>> $registers     What OpenRegister's register service returns.
	 * @param list<string>               $installedApps The installed apps.
	 *
	 * @return SettingsService
	 */
	private function service(array $registers, array $installedApps): SettingsService {
		$this->config = $this->createMock(IAppConfig::class);
		$this->config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === 'auto_config_completed' ? 'false' : $default
		);
		$this->config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->written[] = [$app, $key, $value];
				return true;
			}
		);

		// Every role group already exists, so none is created.
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('groupExists')->willReturn(true);
		$groupManager->expects($this->never())->method('createGroup');

		$registerService = $this->createMock(RegisterService::class);
		$registerService->method('findAll')->willReturn($registers);

		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getObjectService')->willReturn($this->createMock(ObjectServiceInterface::class));
		$catalogue->method('getRegisterService')->willReturn($registerService);
		$catalogue->method('setVoorzieningenConfig')->willReturnCallback(
			function (array $config): void {
				$this->voorzieningen = $config;
			}
		);
		$catalogue->method('setAmefConfig')->willReturnCallback(
			function (array $config): void {
				$this->amef = $config;
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn($installedApps);

		return new SettingsService(
			catalogue: $catalogue,
			config: $this->config,
			roleGroupSettings: $this->createMock(RoleGroupSettings::class),
			container: $this->openCatalogiContainer(),
			appManager: $appManager,
			logger: $this->createMock(LoggerInterface::class),
			groupManager: $groupManager,
			l10n: $this->createMock(IL10N::class),
			emailSettings: $this->createMock(EmailSettings::class)
		);
	}//end service()

	/**
	 * A container with OpenRegister's publication register and one theme schema
	 * holding data, and no schema-id lookups (every register schema is inline).
	 *
	 * @return ContainerInterface
	 */
	private function openCatalogiContainer(): ContainerInterface {
		$entity = static fn (int $id, string $slug): object => new class($id, $slug) {
			/**
			 * @param int    $id   The id.
			 * @param string $slug The slug.
			 */
			public function __construct(private int $id, private string $slug) {
			}

			/**
			 * @return int The id.
			 */
			public function getId(): int {
				return $this->id;
			}

			/**
			 * @return string The slug.
			 */
			public function getSlug(): string {
				return $this->slug;
			}
		};

		$registerMapper = new class([$entity(5, 'publication')]) {
			/**
			 * @param list<object> $rows The registers.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * @return list<object> The registers.
			 */
			public function findAll(): array {
				return $this->rows;
			}
		};
		$schemaMapper = new class([$entity(11, 'theme')]) {
			/**
			 * @param list<object> $rows The schemas.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * @param \OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions $search The search conditions.
			 * @param \OCA\OpenRegister\Db\SchemaListing\SchemaPage $page The page.
			 *
			 * @return list<object> The schemas.
			 */
			public function listSchemas(\OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions $search, \OCA\OpenRegister\Db\SchemaListing\SchemaPage $page): array {
				return $this->rows;
			}

			/**
			 * @param array<int, int> $ids The schema ids.
			 *
			 * @return array<int, object> Nothing: every schema in these tests is inline.
			 */
			public function findMultipleOptimized(array $ids): array {
				return [];
			}

			/**
			 * @param int $id The schema id.
			 *
			 * @return object Never.
			 */
			public function find(int $id): object {
				throw new \RuntimeException('Schema not found');
			}
		};

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn(['cnt' => '3']);
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('executeQuery')->willReturn($result);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => match ($id) {
				'OCA\OpenRegister\Db\SchemaMapper' => $schemaMapper,
				'OCA\OpenRegister\Db\RegisterMapper' => $registerMapper,
				'OCP\IDBConnection' => $connection,
				default => throw new \RuntimeException("No {$id}"),
			}
		);

		return $container;
	}//end openCatalogiContainer()

	/**
	 * With the voorzieningen register, an AMEF register and OpenCatalogi installed,
	 * all three steps configure, their results are returned and the run is marked
	 * completed after OpenCatalogi's settings were written.
	 *
	 * @return void
	 */
	public function testEveryStepConfiguresAndTheRunIsMarkedCompleted(): void {
		$result = $this->service(
			registers: [self::STACKIQ_REGISTER, self::AMEF_REGISTER],
			installedApps: ['openregister', 'opencatalogi']
		)->autoConfigureAfterImport();

		$voorzieningen = ['register' => '12', 'organisatie_schema' => '1', 'sector_schema' => '7'];
		$amef = [
			'register' => '30',
			'organization_schema' => '44',
			'element_schema' => '41',
			'relation_schema' => '42',
			'view_schema' => '43',
			'model_schema' => '40',
			'property_definition_schema' => '',
		];

		$this->assertSame(
			[
				'voorzieningen' => ['success' => true, 'message' => 'Voorzieningen configured successfully', 'configured' => $voorzieningen],
				'amef' => ['success' => true, 'message' => 'AMEF configuration completed successfully', 'configured' => $amef, 'errors' => []],
				'opencatalogi' => [
					'success' => true,
					'message' => 'OpenCatalogi configured successfully',
					'configured' => ['theme_schema' => '11', 'theme_register' => '5'],
				],
				'user_groups_created' => true,
			],
			$result
		);
		$this->assertSame($voorzieningen, $this->voorzieningen);
		$this->assertSame($amef, $this->amef);
		$this->assertSame(
			[
				['opencatalogi', 'theme_schema', '11'],
				['opencatalogi', 'theme_register', '5'],
				['stackiq', 'auto_config_completed', 'true'],
			],
			$this->written
		);
	}//end testEveryStepConfiguresAndTheRunIsMarkedCompleted()

	/**
	 * Without an AMEF register and without OpenCatalogi the run still completes:
	 * both optional steps report why they did nothing, and only the completion
	 * flag is written.
	 *
	 * @return void
	 */
	public function testMissingAmefAndOpenCatalogiDoNotStopTheRun(): void {
		$result = $this->service(registers: [self::STACKIQ_REGISTER], installedApps: ['openregister'])->autoConfigureAfterImport();

		$this->assertTrue($result['voorzieningen']['success']);
		$this->assertFalse($result['amef']['success']);
		$this->assertNull($this->amef, 'No AMEF config is persisted without an AMEF register.');
		$this->assertSame(
			['success' => false, 'message' => 'OpenCatalogi app is not installed', 'configured' => []],
			$result['opencatalogi']
		);
		$this->assertTrue($result['user_groups_created']);
		$this->assertSame([['stackiq', 'auto_config_completed', 'true']], $this->written);
	}//end testMissingAmefAndOpenCatalogiDoNotStopTheRun()
}//end class
