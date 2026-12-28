<?php

/**
 * Unit tests for the SettingsService branches the other suites leave out:
 * opaque schema payloads, a failing settings read, the retired-organisation
 * import filter, a Mailjet transport failure and OpenRegister Register
 * entities in the Voorzieningen and AMEF detection.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-service/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\RegisterService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCA\Stackiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use ReflectionMethod;
use RuntimeException;

/**
 * Pins the edge branches of SettingsService that need an unusual
 * collaborator: a schema that does not serialise to an array, a config
 * store that fails, a logger that fails on one line, a retired
 * organisation, and real Register entities.
 */
#[CoversClass(\OCA\Stackiq\Service\SettingsService::class)]
final class SettingsServiceUnreachedBranchesTest extends TestCase {

	/**
	 * Every line the logger wrote, as [level, message].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $logged = [];

	/**
	 * Locator mock, configured per test.
	 *
	 * @var CatalogueLocator&MockObject
	 */
	private CatalogueLocator&MockObject $catalogue;

	/**
	 * Container mock, configured per test.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * App config mock, configured per test.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $config;

	/**
	 * Create the shared doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logged    = [];
		$this->catalogue = $this->createMock(CatalogueLocator::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->config    = $this->createMock(IAppConfig::class);

	}//end setUp()

	/**
	 * The service over a recording logger that throws on any message
	 * starting with one of $failingPrefixes.
	 *
	 * @param list<string> $failingPrefixes Message prefixes the logger refuses.
	 *
	 * @return SettingsService
	 */
	private function service(array $failingPrefixes=[]): SettingsService {
		$logged = &$this->logged;
		$logger = new class($logged, $failingPrefixes) extends AbstractLogger {
			/**
			 * Build the logger.
			 *
			 * @param array $logged          The shared log.
			 * @param array $failingPrefixes Message prefixes that throw.
			 */
			public function __construct(private array &$logged, private array $failingPrefixes) {
			}

			/**
			 * Record a line, or fail.
			 *
			 * @param mixed              $level   The level.
			 * @param string|\Stringable $message The message.
			 * @param array              $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context=[]): void {
				foreach ($this->failingPrefixes as $prefix) {
					if (str_starts_with((string) $message, $prefix) === true) {
						throw new RuntimeException('log down');
					}
				}

				$this->logged[] = [(string) $level, (string) $message];
			}
		};

		return new SettingsService(
			catalogue: $this->catalogue,
			config: $this->config,
			request: $this->createMock(IRequest::class),
			roleGroupSettings: $this->createMock(RoleGroupSettings::class),
			container: $this->container,
			appManager: $this->createMock(IAppManager::class),
			logger: $logger,
			groupManager: $this->createMock(IGroupManager::class),
			l10n: $this->createMock(IL10N::class),
			emailSettings: $this->createMock(EmailSettings::class)
		);

	}//end service()

	/**
	 * Invoke a private method of the service.
	 *
	 * @param SettingsService $service The service.
	 * @param string          $name    The method name.
	 * @param array           $args    Named arguments.
	 *
	 * @return mixed
	 */
	private function invoke(SettingsService $service, string $name, array $args): mixed {
		$method = new ReflectionMethod($service, $name);
		$method->setAccessible(true);
		return $method->invokeArgs($service, $args);

	}//end invoke()

	/**
	 * Wire OpenRegister as available with the given registers.
	 *
	 * @param array $registers What RegisterService::findAll() returns.
	 *
	 * @return void
	 */
	private function openRegisterWith(array $registers): void {
		$this->catalogue->method('getObjectService')->willReturn($this->createMock(ObjectServiceInterface::class));
		$registerService = $this->createMock(RegisterService::class);
		$registerService->method('findAll')->willReturn($registers);
		$this->catalogue->method('getRegisterService')->willReturn($registerService);

	}//end openRegisterWith()

	/**
	 * A schema the mapper serialises to something other than an array is
	 * passed through untouched instead of having its properties stripped.
	 *
	 * @return void
	 */
	public function testANonArraySchemaPayloadIsPassedThrough(): void {
		$this->openRegisterWith([['id' => 1, 'schemas' => [10]]]);
		$schema = new class {
			/**
			 * @return int
			 */
			public function getId(): int {
				return 10;
			}

			/**
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'opaque-schema';
			}
		};
		$mapper = new class([$schema]) {
			/**
			 * @param array $schemas Schemas to return.
			 */
			public function __construct(private array $schemas) {
			}

			/**
			 * @param array $ids Requested ids.
			 *
			 * @return array
			 */
			public function findMultipleOptimized(array $ids): array {
				return $this->schemas;
			}
		};
		$this->container->method('get')->willReturn($mapper);
		$this->config->method('getValueString')->willReturnArgument(2);

		$data = $this->service()->getSettings();

		$this->assertSame(['opaque-schema'], $data['availableRegisters'][0]['schemas']);

	}//end testANonArraySchemaPayloadIsPassedThrough()

	/**
	 * A config store that fails while reading the stored values is reported
	 * as a settings retrieval failure.
	 *
	 * @return void
	 */
	public function testAFailingConfigReadIsWrapped(): void {
		$this->catalogue->method('getObjectService')->willReturn(null);
		$this->config->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default=''): string {
				if ($key === 'catalog_location') {
					throw new RuntimeException('store gone');
				}

				return $default;
			}
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Failed to retrieve settings: store gone');

		$this->service()->getSettings();

	}//end testAFailingConfigReadIsWrapped()

	/**
	 * On an instance whose organisations are retired to the shared
	 * projection, the import leaves the shipped organisation seeds out.
	 *
	 * @return void
	 */
	public function testARetiredOrganisationImportDropsTheOrganisationSeeds(): void {
		$this->catalogue->method('organisationRetired')->willReturn(true);
		$settings = [
			'components' => [
				'objects' => [
					['@self' => ['schema' => 'organization', 'slug' => 'vng']],
					['@self' => ['schema' => 'module', 'slug' => 'zaak']],
				],
			],
		];

		$result = $this->invoke($this->service(), 'importData', ['settings' => $settings]);

		$this->assertSame([['@self' => ['schema' => 'module', 'slug' => 'zaak']]], $result['components']['objects']);

	}//end testARetiredOrganisationImportDropsTheOrganisationSeeds()

	/**
	 * A Mailjet transport that fails after Symfony built it is logged with
	 * its exception and rethrown, failing the connection test.
	 *
	 * @return void
	 */
	public function testAMailjetTransportFailureIsLoggedAndRethrown(): void {
		$result = $this->service(['Stackiq: Mailjet transport created successfully'])->testEmailConnection(
			[
				'enabled' => true,
				'transportType' => 'mailjet',
				'senderEmail' => 'a@example.org',
				'mailjetApiKey' => 'public-key',
				'mailjetSecretKey' => 'secret-key',
			]
		);

		$this->assertFalse($result['success']);
		$this->assertSame('Email connection test failed: log down', $result['message']);
		$this->assertContains(['error', 'Stackiq: Failed to create Mailjet transport'], $this->logged);

	}//end testAMailjetTransportFailureIsLoggedAndRethrown()

	/**
	 * A Register entity is serialised before the Voorzieningen detection
	 * reads its slug and schemas.
	 *
	 * @return void
	 */
	public function testARegisterEntityIsFoundAsTheVoorzieningenRegister(): void {
		$register = new Register(['id' => 4, 'slug' => 'StackIQ', 'schemas' => [['id' => 9, 'slug' => 'module'], 77]]);

		$result = $this->invoke(
			$this->service(),
			'findVoorzieningenRegister',
			['registers' => [$register], 'schemaMapper' => null]
		);

		$this->assertSame(['id' => 4, 'slug' => 'StackIQ', 'schemas' => [['id' => 9, 'slug' => 'module']]], $result);

	}//end testARegisterEntityIsFoundAsTheVoorzieningenRegister()

	/**
	 * A Register entity is serialised before the AMEF detection counts its
	 * core schemas.
	 *
	 * @return void
	 */
	public function testARegisterEntityIsDetectedAsTheAmefRegister(): void {
		$this->openRegisterWith(
			[
				new Register(
					[
						'id' => 7,
						'schemas' => [
							['id' => 20, 'slug' => 'model'],
							['id' => 21, 'slug' => 'element'],
							['id' => 22, 'slug' => 'relation'],
						],
					]
				),
			]
		);
		$this->config->method('getValueString')->willReturnArgument(2);

		$result = $this->invoke($this->service(), 'configureAmef', []);

		$this->assertTrue($result['success'], $result['message']);
		$this->assertSame('7', $result['configured']['register']);
		$this->assertSame('20', $result['configured']['model_schema']);

	}//end testARegisterEntityIsDetectedAsTheAmefRegister()

}//end class
