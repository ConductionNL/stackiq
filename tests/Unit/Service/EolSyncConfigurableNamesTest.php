<?php

/**
 * The EOL sync reads its register and schemas under the names the admin
 * saved, and a change takes effect on the next run, with no code change.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/eol-feed-integration/spec.md#scenario-register-and-schema-names-are-configurable-not-hardcoded
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\EolMatcherService;
use OCA\Stackiq\Service\EolSyncService;
use OCA\Stackiq\Service\Settings\EolSyncSettings;
use OCA\Stackiq\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A real EolSyncSettings on an in-memory app config, and an ObjectService
 * double that records which register and schema each read is made in.
 */
class EolSyncConfigurableNamesTest extends TestCase {

	/**
	 * The register and schema each findAll() was made in.
	 *
	 * @var array<int, array{string, string}>
	 */
	private array $reads = [];

	/**
	 * Every register and schema the sync selected, in order.
	 *
	 * @var array<int, string>
	 */
	private array $selected = [];

	/**
	 * Run the sync once against the given stored settings.
	 *
	 * @param EolSyncSettings $settings The EOL sync settings.
	 *
	 * @return array The run status.
	 */
	private function runSync(EolSyncSettings $settings): array {
		$this->reads = [];
		$this->selected = [];
		$register = '';
		$schema = '';

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnCallback(
			function ($value) use (&$register, $objectService) {
				$register = (string) $value;
				$this->selected[] = 'register:'.$register;
				return $objectService;
			}
		);
		$objectService->method('setSchema')->willReturnCallback(
			function ($value) use (&$schema, $objectService) {
				$schema = (string) $value;
				$this->selected[] = 'schema:'.$schema;
				return $objectService;
			}
		);
		$objectService->method('searchObjects')->willReturnCallback(
			function (array $query): array {
				if (($query['@self']['schema'] ?? null) === 20) {
					return [['id' => 'm1', 'eolProductSlug' => 'postgresql']];
				}
				return [];
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			function () use (&$register, &$schema): array {
				$this->reads[] = [$register, $schema];
				return [];
			}
		);

		$settingsService = $this->createMock(SettingsService::class);
		$settingsService->method('isOpenRegisterInstalled')->willReturn(true);
		$settingsService->method('getObjectService')->willReturn($objectService);
		$settingsService->method('getRegisterIdForObjectType')->willReturn(10);
		$settingsService->method('getSchemaIdForObjectType')->willReturnMap([['module', 20], ['moduleVersion', 21]]);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-12-19T12:00:00+00:00'));

		$service = new EolSyncService(
			settingsService: $settingsService,
			eolSyncSettings: $settings,
			matcher: new EolMatcherService(),
			timeFactory: $time,
			logger: $this->createMock(LoggerInterface::class)
		);

		return $service->run();
	}//end runSync()

	/**
	 * Settings that keep their values in memory.
	 *
	 * @return EolSyncSettings
	 */
	private function settings(): EolSyncSettings {
		$store = [];
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') use (&$store): string {
				return $store[$key] ?? $default;
			}
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$store): bool {
				$store[$key] = $value;
				return true;
			}
		);
		return new EolSyncSettings(config: $config);
	}//end settings()

	/**
	 * The run uses the shipped defaults, then the names the admin saved, on
	 * the very next run.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#scenario-register-and-schema-names-are-configurable-not-hardcoded
	 * @return void
	 */
	public function testASavedNameTakesEffectOnTheNextRun(): void {
		$settings = $this->settings();
		$settings->updateEolSyncConfig(['enabled' => true]);

		$status = $this->runSync($settings);
		$this->assertTrue($status['available']);
		$this->assertSame([['integriq', 'eol_cycle']], $this->reads);
		$this->assertSame(
			['register:integriq', 'schema:eol_product', 'schema:eol_cycle', 'register:integriq', 'schema:eol_cycle'],
			$this->selected
		);

		$settings->updateEolSyncConfig(
			['register' => 'lifecycle', 'productSchema' => 'lc_product', 'cycleSchema' => 'lc_cycle']
		);

		$status = $this->runSync($settings);
		$this->assertTrue($status['available']);
		$this->assertSame([['lifecycle', 'lc_cycle']], $this->reads);
		$this->assertSame(
			['register:lifecycle', 'schema:lc_product', 'schema:lc_cycle', 'register:lifecycle', 'schema:lc_cycle'],
			$this->selected
		);
	}//end testASavedNameTakesEffectOnTheNextRun()
}//end class
