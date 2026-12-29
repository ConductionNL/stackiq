<?php

/**
 * Tests for the small private units of SettingsService that keep the
 * auto-configuration, the OpenRegister check and the schema slug log short.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The auto-configuration falls back to the general one, OpenRegister's
 * problem is named, and the slug log reports each slug's mapping.
 */
#[CoversClass(SettingsService::class)]
final class SettingsServiceSmallUnitsTest extends TestCase {

	/**
	 * @var CatalogueLocator&MockObject
	 */
	private CatalogueLocator $catalogue;

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Create the shared doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->catalogue = $this->createMock(CatalogueLocator::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A service whose given public methods are stubbed.
	 *
	 * @param array<int, string> $methods The public methods to stub.
	 *
	 * @return SettingsService&MockObject
	 */
	private function service(array $methods): SettingsService {
		return $this->getMockBuilder(SettingsService::class)
			->setConstructorArgs(
				[
					$this->catalogue,
					$this->createMock(IAppConfig::class),
					$this->createMock(IRequest::class),
					$this->createMock(RoleGroupSettings::class),
					$this->createMock(ContainerInterface::class),
					$this->createMock(IAppManager::class),
					$this->logger,
					$this->createMock(IGroupManager::class),
					$this->createMock(IL10N::class),
					$this->createMock(EmailSettings::class),
				]
			)
			->onlyMethods($methods)
			->getMock();
	}//end service()

	/**
	 * Call a private method of the service.
	 *
	 * @param SettingsService   $service The service.
	 * @param string            $name    The method name.
	 * @param array<int, mixed> $args    The arguments, by reference where the method takes them so.
	 *
	 * @return mixed
	 */
	private function call(SettingsService $service, string $name, array &$args): mixed {
		return (new ReflectionMethod(SettingsService::class, $name))->invokeArgs($service, $args);
	}//end call()

	/**
	 * When the post-import configuration finds nothing, the general one is
	 * saved and the result says auto-configured, not after import.
	 *
	 * @return void
	 */
	public function testGeneralConfigurationIsSavedWhenTheImportYieldsNothing(): void {
		$service = $this->service(['autoConfigureAfterImport', 'autoConfigure', 'updateSettings']);
		$service->method('autoConfigureAfterImport')->willReturn([]);
		$service->method('autoConfigure')->willReturn(['register' => 'r1']);
		$service->expects($this->once())->method('updateSettings')->with(['register' => 'r1'])->willReturn([]);

		$messages = [];
		$this->logger->method('info')->willReturnCallback(
			function (string $message, array $context = []) use (&$messages): void {
				$messages[] = [$message, $context];
			}
		);

		$results = [];
		$args    = [&$results];
		$this->call($service, 'runAutoConfiguration', $args);

		$this->assertSame(['autoConfigured' => true], $results);
		$this->assertSame(
			[
				['SettingsService: Post-import auto-config yielded no results, trying general auto-config', []],
				['SettingsService: General auto-configuration successful', ['configuration' => ['register']]],
			],
			$messages
		);
	}//end testGeneralConfigurationIsSavedWhenTheImportYieldsNothing()

	/**
	 * A post-import configuration is saved on its own and marks both flags.
	 *
	 * @return void
	 */
	public function testImportConfigurationWinsOverTheGeneralOne(): void {
		$service = $this->service(['autoConfigureAfterImport', 'autoConfigure', 'updateSettings']);
		$service->method('autoConfigureAfterImport')->willReturn(['schema' => 's1']);
		$service->expects($this->never())->method('autoConfigure');
		$service->expects($this->once())->method('updateSettings')->with(['schema' => 's1'])->willReturn([]);

		$results = [];
		$args    = [&$results];
		$this->call($service, 'runAutoConfiguration', $args);

		$this->assertSame(['autoConfigAfterImport' => true, 'autoConfigured' => true], $results);
	}//end testImportConfigurationWinsOverTheGeneralOne()

	/**
	 * Nothing found by either leaves the results untouched and saves nothing.
	 *
	 * @return void
	 */
	public function testNothingIsSavedWhenNoConfigurationIsFound(): void {
		$service = $this->service(['autoConfigureAfterImport', 'autoConfigure', 'updateSettings']);
		$service->method('autoConfigureAfterImport')->willReturn([]);
		$service->method('autoConfigure')->willReturn([]);
		$service->expects($this->never())->method('updateSettings');

		$results = [];
		$args    = [&$results];
		$this->call($service, 'runAutoConfiguration', $args);

		$this->assertSame([], $results);
	}//end testNothingIsSavedWhenNoConfigurationIsFound()

	/**
	 * The OpenRegister problem names a missing install before a disabled app,
	 * and is null when OpenRegister is installed and enabled.
	 *
	 * @return void
	 */
	public function testOpenRegisterProblemNamesWhatIsMissing(): void {
		$service = $this->service([]);
		$this->catalogue->method('isOpenRegisterInstalled')->willReturnOnConsecutiveCalls(false, true, true);
		$this->catalogue->method('isOpenRegisterEnabled')->willReturnOnConsecutiveCalls(false, true);

		$args = ['1.0.0'];
		$this->assertSame(
			'OpenRegister is not installed or does not meet minimum version requirements',
			$this->call($service, 'openRegisterProblem', $args)
		);
		$this->assertSame('OpenRegister is not enabled', $this->call($service, 'openRegisterProblem', $args));
		$this->assertNull($this->call($service, 'openRegisterProblem', $args));
	}//end testOpenRegisterProblemNamesWhatIsMissing()

	/**
	 * The slug log reports, per slug, whether it has a configuration key.
	 *
	 * @return void
	 */
	public function testSlugLogReportsEachSlugsMapping(): void {
		$service = $this->service([]);
		$this->logger->expects($this->once())->method('info')->with(
			'DEBUG: Processing schema',
			[
				'original_slug' => 'Module',
				'lowercase_slug' => 'module',
				'schema_id' => 7,
				'has_mapping_original' => 'NO',
				'has_mapping_lowercase' => 'YES',
			]
		);

		$args = [['id' => 7], [['Module', false], ['module', true]]];
		$this->call($service, 'logSchemaSlugs', $args);
	}//end testSlugLogReportsEachSlugsMapping()

	/**
	 * A transport that cannot be built is logged with its class and message,
	 * and the failure is rethrown.
	 *
	 * @return void
	 */
	public function testTransportFailureIsLoggedAndRethrown(): void {
		$service = $this->service([]);
		$this->logger->expects($this->once())->method('error')->with(
			'Stackiq: Failed to create SMTP transport',
			$this->callback(
				fn (array $context): bool => $context['exception_class'] !== ''
					&& is_string($context['exception_message'])
			)
		);

		$this->expectException(\Exception::class);
		$args = ['not-a-dsn', 'SMTP'];
		$this->call($service, 'buildTransport', $args);
	}//end testTransportFailureIsLoggedAndRethrown()
}//end class
