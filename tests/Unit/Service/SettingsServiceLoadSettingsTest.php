<?php

/**
 * Tests for SettingsService::loadSettings() against the shipped register: the
 * fragments merged in, the content-derived version, when the import is
 * forced, how import failures surface, and the verification it records.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-service/spec.md#requirement-the-system-shall-run-auto-configuration-import-and-configuration-maintenance-req-003
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\Stackiq\AppInfo\Application;
use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins the register import loadSettings() performs.
 */
#[CoversClass(\OCA\Stackiq\Service\SettingsService::class)]
#[UsesClass(\OCA\Stackiq\Service\OpenRegisterAppImport::class)]
#[UsesClass(\OCA\Stackiq\Service\Settings\SeedNaturalKeys::class)]
final class SettingsServiceLoadSettingsTest extends TestCase {

	/**
	 * The version OpenRegister has stored for the app.
	 *
	 * @var string|null
	 */
	private ?string $storedVersion = null;

	/**
	 * Every importFromApp() call as [data, version, force].
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: string, 2: bool}>
	 */
	private array $imports = [];

	/**
	 * The appId argument of every importFromApp() call, in order.
	 *
	 * @var array<int, string>
	 */
	private array $importAppIds = [];

	/**
	 * What importFromApp() throws, if anything.
	 *
	 * @var \Throwable|null
	 */
	private ?\Throwable $importFailure = null;

	/**
	 * The schema slugs OpenRegister knows, or null when the schema mapper is unavailable.
	 *
	 * @var array<int, string>|null
	 */
	private ?array $knownSlugs = null;

	/**
	 * The app config values written.
	 *
	 * @var array<string, string>
	 */
	private array $written = [];

	/**
	 * Build the service.
	 *
	 * @param LoggerInterface|null $logger The logger; null for a mock nobody reads.
	 *
	 * @return SettingsService
	 */
	private function service(?LoggerInterface $logger = null): SettingsService {
		$configurationService = $this->createMock(ConfigurationService::class);
		$configurationService->method('getConfiguredAppVersion')->with('stackiq')->willReturnCallback(
			function (): ?string {
				if ($this->storedVersion === 'unreadable') {
					throw new \RuntimeException('appconfig down');
				}

				return $this->storedVersion;
			}
		);
		$configurationService->method('importFromApp')->willReturnCallback(
			function (string $appId, array $data, string $version, bool $force): array {
				$this->imports[] = [$data, $version, $force];
				$this->importAppIds[] = $appId;
				if ($this->importFailure !== null) {
					throw $this->importFailure;
				}

				return ['schemas' => count($data['components']['schemas'] ?? [])];
			}
		);

		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getConfigurationService')->willReturn($configurationService);
		$catalogue->method('getSchemaIdForObjectType')->willReturnCallback(
			static fn (string $objectType): ?int => ($objectType === 'organization') ? 12 : null
		);

		$knownSlugs = $this->knownSlugs;
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($knownSlugs) {
				$this->assertSame(SchemaMapper::class, $id);
				if ($knownSlugs === null) {
					throw new \RuntimeException('no schema mapper');
				}

				return new class($knownSlugs) {
					/**
					 * @param array<int, string> $slugs The known slugs.
					 */
					public function __construct(private array $slugs) {
					}

					/**
					 * @param string $slug  The slug.
					 * @param \OCA\OpenRegister\Kernel\Contracts\ListQuery $query The query.
					 *
					 * @return array<int, string>
					 */
					public function slugMatches(string $slug, \OCA\OpenRegister\Kernel\Contracts\ListQuery $query, bool $multitenancy): array {
						return in_array($slug, $this->slugs, true) ? [$slug] : [];
					}
				};
			}
		);

		$config = $this->createMock(IAppConfig::class);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->written[$key] = $value;
				return true;
			}
		);

		return new SettingsService(
			$catalogue,
			$config,
			$this->createMock(RoleGroupSettings::class),
			$container,
			$this->createMock(IAppManager::class),
			$logger ?? $this->createMock(LoggerInterface::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(IL10N::class),
			$this->createMock(EmailSettings::class),
		);
	}//end service()

	/**
	 * The shipped monolith register.
	 *
	 * @return array<string, mixed>
	 */
	private static function monolith(): array {
		return json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json'),
			true
		);
	}//end monolith()

	/**
	 * The register imported is the monolith with every fragment merged in,
	 * under a content-derived version, forced while OpenRegister has none stored.
	 *
	 * @return void
	 */
	public function testTheMergedRegisterIsImportedUnderItsContentVersion(): void {
		$results = $this->service()->loadSettings();

		$this->assertCount(1, $this->imports);
		[$data, $version, $force] = $this->imports[0];
		$monolith = self::monolith();
		$this->assertStringStartsWith($monolith['info']['version'] . '+base.', $version);
		$this->assertStringContainsString('+frag.', $version);
		$this->assertTrue($force);
		// Every monolith schema is kept, and the fragments add their own.
		$this->assertSame([], array_diff(array_keys($monolith['components']['schemas']), array_keys($data['components']['schemas'])));
		$this->assertArrayHasKey('processStep', $data['components']['schemas']);
		$this->assertArrayNotHasKey('processStep', $monolith['components']['schemas']);

		$this->assertTrue($results['stackiq_imported']);
		$this->assertSame($data, $results['stackiq']);
		$this->assertSame(['schemas' => count($data['components']['schemas'])], $results['import_result']);
	}//end testTheMergedRegisterIsImportedUnderItsContentVersion()

	/**
	 * When OpenRegister already holds this exact version the import is not forced;
	 * an unreadable stored version forces it.
	 *
	 * @return void
	 */
	public function testTheImportIsForcedOnlyWhenTheStoredVersionDiffers(): void {
		$this->service()->loadSettings();
		$this->storedVersion = $this->imports[0][1];

		$this->service()->loadSettings();
		$this->assertFalse($this->imports[1][2]);
		$this->assertSame($this->imports[0][1], $this->imports[1][1]);

		$this->service()->loadSettings(true);
		$this->assertTrue($this->imports[2][2]);

		$this->storedVersion = 'unreadable';
		$this->service()->loadSettings();
		$this->assertTrue($this->imports[3][2]);
	}//end testTheImportIsForcedOnlyWhenTheStoredVersionDiffers()

	/**
	 * Every import, forced or not, names this app by its own constant id, so
	 * this app never varies its identity between imports.
	 *
	 * @return void
	 */
	public function testEveryImportNamesThisAppByItsConstantId(): void {
		$this->service()->loadSettings();
		$this->storedVersion = $this->imports[0][1];
		$this->service()->loadSettings();
		$this->service()->loadSettings(true);

		$this->assertCount(3, $this->importAppIds);
		$this->assertSame(
			[Application::APP_ID, Application::APP_ID, Application::APP_ID],
			$this->importAppIds
		);
		$this->assertSame('stackiq', Application::APP_ID);
	}//end testEveryImportNamesThisAppByItsConstantId()

	/**
	 * A failing unforced import is reported in the results, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingUnforcedImportIsReported(): void {
		$this->service()->loadSettings();
		$this->storedVersion = $this->imports[0][1];
		$this->importFailure = new \RuntimeException('schema conflict');

		$results = $this->service()->loadSettings();

		$this->assertSame('schema conflict', $results['stackiq_import_error']);
		$this->assertArrayNotHasKey('stackiq_imported', $results);
		$this->assertArrayHasKey('stackiq', $results);
	}//end testAFailingUnforcedImportIsReported()

	/**
	 * A failing forced import is thrown.
	 *
	 * @return void
	 */
	public function testAFailingForcedImportIsThrown(): void {
		$this->importFailure = new \RuntimeException('schema conflict');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Failed to load settings: Force import failed: schema conflict');
		$this->service()->loadSettings(true);
	}//end testAFailingForcedImportIsThrown()

	/**
	 * A failing import forced only by a stored version mismatch is thrown too.
	 *
	 * @return void
	 */
	public function testAFailingImportForcedByAVersionMismatchIsThrown(): void {
		$this->storedVersion = '0.0.1';
		$this->importFailure = new \RuntimeException('schema conflict');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Failed to load settings: Force import failed: schema conflict');
		$this->service()->loadSettings(false);
	}//end testAFailingImportForcedByAVersionMismatchIsThrown()

	/**
	 * After the import every shipped schema slug is looked up and the object
	 * types this app tracks are resolved; what is missing is recorded.
	 *
	 * @return void
	 */
	public function testTheVerificationRecordsWhatDidNotArrive(): void {
		$monolith = self::monolith();
		$slugs = array_keys($monolith['components']['schemas']);
		$this->knownSlugs = array_slice($slugs, 1);

		$results = $this->service()->loadSettings();

		$verification = $results['registerVerification'];
		$this->assertFalse($verification['ok']);
		$this->assertContains($slugs[0], $verification['missingSchemas']);
		$this->assertContains('processStep', $verification['missingSchemas']);
		$this->assertNotContains($slugs[1], $verification['missingSchemas']);
		$this->assertSame(['contactPerson'], $verification['unresolvedObjectTypes']);
		$this->assertSame($verification, json_decode($this->written['register_verification_status'], true));
	}//end testTheVerificationRecordsWhatDidNotArrive()

	/**
	 * Without a schema mapper the verification is skipped and reported as ok.
	 *
	 * @return void
	 */
	public function testWithoutASchemaMapperTheVerificationIsSkipped(): void {
		$results = $this->service()->loadSettings();

		$this->assertSame(['ok' => true, 'missingSchemas' => [], 'unresolvedObjectTypes' => []], $results['registerVerification']);
	}//end testWithoutASchemaMapperTheVerificationIsSkipped()
	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Make file_get_contents() answer $content for files with this basename; the rest read normally.
	 *
	 * @param string       $basename The file's basename.
	 * @param string|false $content  What the read answers.
	 *
	 * @return void
	 */
	private static function readAs(string $basename, string|false $content): void {
		FunctionShadow::override(
			'file_get_contents',
			static fn (array $args, callable $real): string|false => (basename((string) $args[0]) === $basename) ? $content : $real(...$args)
		);
	}//end readAs()

	/**
	 * A fragment that cannot be read is left out; the register and the other fragments still import.
	 *
	 * @return void
	 */
	public function testAnUnreadableFragmentIsLeftOut(): void {
		self::readAs(basename: 'architecture-process-mapping.json', content: false);

		$results = $this->service()->loadSettings();

		$this->assertCount(1, $this->imports);
		$this->assertArrayNotHasKey('processStep', $this->imports[0][0]['components']['schemas']);
		$this->assertTrue($results['stackiq_imported']);
		$monolith = self::monolith();
		$this->assertSame([], array_diff(array_keys($monolith['components']['schemas']), array_keys($this->imports[0][0]['components']['schemas'])));
	}//end testAnUnreadableFragmentIsLeftOut()

	/**
	 * A malformed fragment is left out with a warning naming it; the rest still imports.
	 *
	 * @return void
	 */
	public function testAMalformedFragmentIsLeftOutWithAWarning(): void {
		self::readAs(basename: 'architecture-process-mapping.json', content: '{"components": {');
		$warnings = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);
		$this->service(logger: $logger)->loadSettings();

		$this->assertCount(1, $this->imports);
		$this->assertArrayNotHasKey('processStep', $this->imports[0][0]['components']['schemas']);
		$this->assertContains(
			'SettingsService: skipping malformed register fragment architecture-process-mapping.json: Syntax error',
			$warnings
		);
	}//end testAMalformedFragmentIsLeftOutWithAWarning()

	/**
	 * A register file that is not JSON imports nothing and fails the load.
	 *
	 * @return void
	 */
	public function testARegisterFileThatIsNotJsonFailsTheLoad(): void {
		self::readAs(basename: 'softwarecatalogus_register.json', content: 'not json');

		try {
			$this->service()->loadSettings();
			$this->fail('A register file that is not JSON loaded');
		} catch (\RuntimeException $e) {
			$this->assertSame('Failed to load settings: No register configuration files found', $e->getMessage());
		}

		$this->assertSame([], $this->imports);
	}//end testARegisterFileThatIsNotJsonFailsTheLoad()
}//end class
