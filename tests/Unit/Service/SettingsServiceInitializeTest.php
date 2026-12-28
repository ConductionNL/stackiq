<?php

/**
 * Tests for SettingsService::initialize(): the OpenRegister gate, the settings
 * load, the two auto-configuration attempts and the final status it reports.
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

/**
 * Pins the order and outcome reporting of initialize().
 */
#[CoversClass(\OCA\Stackiq\Service\SettingsService::class)]
final class SettingsServiceInitializeTest extends TestCase {

	/**
	 * The catalogue locator the service asks about OpenRegister.
	 *
	 * @var CatalogueLocator&MockObject
	 */
	private CatalogueLocator&MockObject $catalogue;

	/**
	 * Set up a catalogue that reports OpenRegister installed and enabled.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->catalogue = $this->createMock(CatalogueLocator::class);
	}//end setUp()

	/**
	 * The service with the collaborating public steps replaced.
	 *
	 * @return SettingsService&MockObject
	 */
	private function service(): SettingsService&MockObject {
		return $this->getMockBuilder(SettingsService::class)
			->setConstructorArgs(
				[
					$this->catalogue,
					$this->createMock(IAppConfig::class),
					$this->createMock(IRequest::class),
					$this->createMock(RoleGroupSettings::class),
					$this->createMock(ContainerInterface::class),
					$this->createMock(IAppManager::class),
					$this->createMock(LoggerInterface::class),
					$this->createMock(IGroupManager::class),
					$this->createMock(IL10N::class),
					$this->createMock(EmailSettings::class),
				]
			)
			->onlyMethods(
				[
					'loadSettings',
					'isFullyConfigured',
					'autoConfigureAfterImport',
					'autoConfigure',
					'updateSettings',
					'getConfigurationStatus',
				]
			)
			->getMock();
	}//end service()

	/**
	 * Make OpenRegister available.
	 *
	 * @return void
	 */
	private function openRegisterAvailable(): void {
		$this->catalogue->method('isOpenRegisterInstalled')->willReturn(true);
		$this->catalogue->method('isOpenRegisterEnabled')->willReturn(true);
	}//end openRegisterAvailable()

	/**
	 * Without a recent enough OpenRegister nothing else runs.
	 *
	 * @return void
	 */
	public function testAMissingOpenRegisterStopsInitialisation(): void {
		$this->catalogue->expects($this->once())->method('isOpenRegisterInstalled')->with('9.9.9')->willReturn(false);
		$service = $this->service();
		$service->expects($this->never())->method('loadSettings');

		$results = $service->initialize('9.9.9');

		$this->assertFalse($results['openRegister']);
		$this->assertFalse($results['settingsLoaded']);
		$this->assertSame(
			['OpenRegister is not installed or does not meet minimum version requirements'],
			$results['errors']
		);
	}//end testAMissingOpenRegisterStopsInitialisation()

	/**
	 * A disabled OpenRegister stops initialisation too.
	 *
	 * @return void
	 */
	public function testADisabledOpenRegisterStopsInitialisation(): void {
		$this->catalogue->method('isOpenRegisterInstalled')->willReturn(true);
		$this->catalogue->method('isOpenRegisterEnabled')->willReturn(false);
		$service = $this->service();
		$service->expects($this->never())->method('loadSettings');

		$results = $service->initialize();

		$this->assertFalse($results['openRegister']);
		$this->assertSame(['OpenRegister is not enabled'], $results['errors']);
	}//end testADisabledOpenRegisterStopsInitialisation()

	/**
	 * A fully configured app loads its settings and skips auto-configuration.
	 *
	 * @return void
	 */
	public function testAConfiguredAppLoadsSettingsAndSkipsAutoConfiguration(): void {
		$this->openRegisterAvailable();
		$service = $this->service();
		$service->expects($this->once())->method('loadSettings')->willReturn(['stackiq_imported' => ['x' => 1]]);
		$service->method('isFullyConfigured')->willReturn(true);
		$service->expects($this->never())->method('autoConfigureAfterImport');
		$service->expects($this->never())->method('autoConfigure');

		$results = $service->initialize();

		$this->assertTrue($results['openRegister']);
		$this->assertTrue($results['settingsLoaded']);
		$this->assertTrue($results['configurationImported']);
		$this->assertFalse($results['autoConfigured']);
		$this->assertTrue($results['fullyConfigured']);
		$this->assertSame([], $results['errors']);
		$this->assertSame([], $results['warnings']);
		$this->assertSame(
			['openregister_check', 'settings_load', 'auto_config', 'total'],
			array_keys($results['timing'])
		);
	}//end testAConfiguredAppLoadsSettingsAndSkipsAutoConfiguration()

	/**
	 * The post-import auto-configuration is stored when it finds something.
	 *
	 * @return void
	 */
	public function testThePostImportConfigurationIsStored(): void {
		$this->openRegisterAvailable();
		$service = $this->service();
		$service->method('loadSettings')->willReturn([]);
		$service->method('isFullyConfigured')->willReturnOnConsecutiveCalls(false, true);
		$service->method('autoConfigureAfterImport')->willReturn(['application_schema' => '5']);
		$service->expects($this->once())->method('updateSettings')->with(['application_schema' => '5'])->willReturn([]);
		$service->expects($this->never())->method('autoConfigure');

		$results = $service->initialize();

		$this->assertFalse($results['configurationImported']);
		$this->assertTrue($results['autoConfigAfterImport']);
		$this->assertTrue($results['autoConfigured']);
		$this->assertTrue($results['fullyConfigured']);
	}//end testThePostImportConfigurationIsStored()

	/**
	 * Without a post-import result the general auto-configuration is tried, and
	 * an app still not configured afterwards gets a warning.
	 *
	 * @return void
	 */
	public function testTheGeneralAutoConfigurationIsTheFallback(): void {
		$this->openRegisterAvailable();
		$service = $this->service();
		$service->method('loadSettings')->willReturn([]);
		$service->method('isFullyConfigured')->willReturn(false);
		$service->method('autoConfigureAfterImport')->willReturn([]);
		$service->expects($this->once())->method('autoConfigure')->willReturn(['register' => '3']);
		$service->expects($this->once())->method('updateSettings')->with(['register' => '3'])->willReturn([]);
		$service->expects($this->once())->method('getConfigurationStatus')->willReturn([]);

		$results = $service->initialize();

		$this->assertFalse($results['autoConfigAfterImport']);
		$this->assertTrue($results['autoConfigured']);
		$this->assertFalse($results['fullyConfigured']);
		$this->assertSame(
			['App is not fully configured after initialization. Manual configuration may be required.'],
			$results['warnings']
		);
	}//end testTheGeneralAutoConfigurationIsTheFallback()

	/**
	 * When neither auto-configuration finds anything nothing is stored.
	 *
	 * @return void
	 */
	public function testNothingIsStoredWhenNoAutoConfigurationFindsAnything(): void {
		$this->openRegisterAvailable();
		$service = $this->service();
		$service->method('loadSettings')->willReturn([]);
		$service->method('isFullyConfigured')->willReturn(false);
		$service->method('autoConfigureAfterImport')->willReturn([]);
		$service->method('autoConfigure')->willReturn([]);
		$service->expects($this->never())->method('updateSettings');

		$results = $service->initialize();

		$this->assertFalse($results['autoConfigured']);
		$this->assertCount(1, $results['warnings']);
	}//end testNothingIsStoredWhenNoAutoConfigurationFindsAnything()

	/**
	 * A failing settings load and a failing auto-configuration are both
	 * reported, and initialisation still finishes.
	 *
	 * @return void
	 */
	public function testFailingStepsAreReportedAndInitialisationFinishes(): void {
		$this->openRegisterAvailable();
		$service = $this->service();
		$service->method('loadSettings')->willThrowException(new \RuntimeException('file unreadable'));
		$service->method('isFullyConfigured')->willReturn(false);
		$service->method('autoConfigureAfterImport')->willThrowException(new \RuntimeException('no schemas'));

		$results = $service->initialize();

		$this->assertTrue($results['openRegister']);
		$this->assertFalse($results['settingsLoaded']);
		$this->assertSame(
			['Settings loading failed: file unreadable', 'Auto-configuration failed: no schemas'],
			$results['errors']
		);
		$this->assertArrayHasKey('total', $results['timing']);
	}//end testFailingStepsAreReportedAndInitialisationFinishes()

	/**
	 * A failure outside the guarded steps is reported as an initialisation failure.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureIsReported(): void {
		$this->catalogue->method('isOpenRegisterInstalled')->willThrowException(new \RuntimeException('app manager down'));
		$service = $this->service();

		$results = $service->initialize();

		$this->assertFalse($results['openRegister']);
		$this->assertSame(['Initialization failed: app manager down'], $results['errors']);
	}//end testAnUnexpectedFailureIsReported()
}//end class
