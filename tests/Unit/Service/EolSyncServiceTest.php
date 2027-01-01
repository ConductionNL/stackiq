<?php

/**
 * Unit tests for EolSyncService — config resolution, graceful degradation,
 * and the end-to-end match-and-stamp orchestration.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-the-feature-degrades-gracefully-when-the-feed-is-unavailable
 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-eol-sync-runs-on-a-schedule-with-a-manual-trigger
 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-softwarecatalog-performs-no-direct-http-to-the-eol-feed
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\EolMatcherService;
use OCA\Stackiq\Service\EolSyncService;
use OCA\Stackiq\Service\Settings\EolSyncSettings;
use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\TechnologyComponentEolStamper;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers every degradation path plus the happy-path orchestration.
 */
class EolSyncServiceTest extends TestCase {

	private const DEFAULT_CONFIG = [
		'enabled' => true,
		'register' => 'integriq',
		'productSchema' => 'eol_product',
		'cycleSchema' => 'eol_cycle',
		'intervalSeconds' => 86400,
	];

	/**
	 * A fixed time factory so status timestamps are deterministic.
	 *
	 * @return ITimeFactory&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function timeFactory(): ITimeFactory {
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getDateTime')->willReturn(new \DateTime('2026-07-23T12:00:00+00:00'));
		return $timeFactory;
	}//end timeFactory()

	/**
	 * Disabled config degrades without ever touching ObjectService.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#scenario-missing-register-degrades-to-manual-only-not-an-error
	 * @return void
	 */
	public function testDisabledConfigDegradesGracefully(): void {
		$config = self::DEFAULT_CONFIG;
		$config['enabled'] = false;

		$settingsService = $this->createMock(SettingsService::class);
		$eolSettings = $this->createMock(EolSyncSettings::class);
		$eolSettings->method('getEolSyncConfig')->willReturn($config);
		// ObjectService must never be requested when disabled.
		$settingsService->expects($this->never())->method('getObjectService');
		$eolSettings->expects($this->once())->method('setEolSyncStatus')->with(
			$this->callback(function (array $status): bool {
				return $status['available'] === false && $status['reason'] === 'disabled'
					&& $status['matched'] === 0 && $status['skipped'] === 0;
			})
		);

		$service = new EolSyncService(
			settingsService: $settingsService,
			eolSyncSettings: $eolSettings,
			matcher: new EolMatcherService(),
			timeFactory: $this->timeFactory(),
			logger: $this->createMock(LoggerInterface::class)
		);

		$status = $service->run();

		$this->assertFalse($status['available']);
		$this->assertSame('disabled', $status['reason']);
	}//end testDisabledConfigDegradesGracefully()

	/**
	 * OpenRegister absent degrades gracefully — no exception, no object
	 * touched.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#scenario-core-lifecycle-capability-is-unaffected-by-feed-absence
	 * @return void
	 */
	public function testOpenRegisterNotInstalledDegradesGracefully(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$eolSettings = $this->createMock(EolSyncSettings::class);
		$eolSettings->method('getEolSyncConfig')->willReturn(self::DEFAULT_CONFIG);
		$settingsService->method('isOpenRegisterInstalled')->willReturn(false);
		$settingsService->expects($this->never())->method('getObjectService');

		$service = new EolSyncService(
			settingsService: $settingsService,
			eolSyncSettings: $eolSettings,
			matcher: new EolMatcherService(),
			timeFactory: $this->timeFactory(),
			logger: $this->createMock(LoggerInterface::class)
		);

		$status = $service->run();

		$this->assertFalse($status['available']);
		$this->assertSame('openregister-not-installed', $status['reason']);
	}//end testOpenRegisterNotInstalledDegradesGracefully()

	/**
	 * The configured register/schema failing to resolve degrades gracefully
	 * — no exception propagates to the caller.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#scenario-missing-register-degrades-to-manual-only-not-an-error
	 * @return void
	 */
	public function testUnresolvableRegisterDegradesGracefully(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$eolSettings = $this->createMock(EolSyncSettings::class);
		$eolSettings->method('getEolSyncConfig')->willReturn(self::DEFAULT_CONFIG);
		$settingsService->method('isOpenRegisterInstalled')->willReturn(true);
		$settingsService->method('getRegisterIdForObjectType')->willReturn(1);
		$settingsService->method('getSchemaIdForObjectType')->willReturn(2);

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willThrowException(new \RuntimeException('register not found'));
		$settingsService->method('getObjectService')->willReturn($objectService);

		$objectService->expects($this->never())->method('saveObject');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			$this->stringContains('not resolvable'),
			['register' => 'integriq', 'productSchema' => 'eol_product', 'cycleSchema' => 'eol_cycle', 'error' => 'register not found']
		);

		$service = new EolSyncService(
			settingsService: $settingsService,
			eolSyncSettings: $eolSettings,
			matcher: new EolMatcherService(),
			timeFactory: $this->timeFactory(),
			logger: $logger
		);

		$status = $service->run();

		$this->assertFalse($status['available']);
		$this->assertSame('eol-register-or-schema-not-found', $status['reason']);
	}//end testUnresolvableRegisterDegradesGracefully()

	/**
	 * Module/moduleVersie schema not configured degrades gracefully (a
	 * fresh install where stackiq itself is not yet configured).
	 *
	 * @return void
	 */
	public function testModuleSchemaNotConfiguredDegradesGracefully(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$eolSettings = $this->createMock(EolSyncSettings::class);
		$eolSettings->method('getEolSyncConfig')->willReturn(self::DEFAULT_CONFIG);
		$settingsService->method('isOpenRegisterInstalled')->willReturn(true);
		$settingsService->method('getObjectService')->willReturn($this->createMock(ObjectServiceInterface::class));
		$settingsService->method('getRegisterIdForObjectType')->willReturn(null);

		$service = new EolSyncService(
			settingsService: $settingsService,
			eolSyncSettings: $eolSettings,
			matcher: new EolMatcherService(),
			timeFactory: $this->timeFactory(),
			logger: $this->createMock(LoggerInterface::class)
		);

		$status = $service->run();

		$this->assertFalse($status['available']);
		$this->assertSame('module-schema-not-configured', $status['reason']);
	}//end testModuleSchemaNotConfiguredDegradesGracefully()

	/**
	 * The happy path: one mapped module with one matching moduleVersie is
	 * stamped and saved; the status reports matched/skipped counts.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#scenario-the-scheduled-job-runs-the-match
	 * @return void
	 */
	public function testSuccessfulRunMatchesStampsAndReportsStatus(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$eolSettings = $this->createMock(EolSyncSettings::class);
		$eolSettings->method('getEolSyncConfig')->willReturn(self::DEFAULT_CONFIG);
		$settingsService->method('isOpenRegisterInstalled')->willReturn(true);
		$settingsService->method('getRegisterIdForObjectType')->willReturn(10);
		$settingsService->method('getSchemaIdForObjectType')->willReturnMap(
			[
				['module', 20],
				['moduleVersion', 21],
			]
		);

		$module = ['id' => 'module-uuid-1', 'eolProductSlug' => 'postgresql'];
		$moduleVersion = ['id' => 'mv-uuid-1', 'module' => 'module-uuid-1', 'version' => '16.2', 'shortDescription' => 'keep me'];
		$cycle = ['product' => 'postgresql', 'cycle' => '16', 'eol' => '2028-11-09'];

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturnCallback(
			function (array $query) use ($module, $moduleVersion): array {
				if (($query['@self']['schema'] ?? null) === 20) {
					return [$module];
				}
				if (($query['@self']['schema'] ?? null) === 21) {
					return [$moduleVersion];
				}
				return [];
			}
		);
		$objectService->method('findAll')->willReturn([$cycle]);

		$savedObjects = [];
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$savedObjects) {
				$savedObjects[] = $object;
				return $this->createMock(\OCA\OpenRegister\Db\ObjectEntity::class);
			}
		);

		$settingsService->method('getObjectService')->willReturn($objectService);

		$recordedStatus = null;
		$eolSettings->expects($this->once())->method('setEolSyncStatus')->with(
			$this->callback(function (array $status) use (&$recordedStatus): bool {
				$recordedStatus = $status;
				return true;
			})
		);

		$service = new EolSyncService(
			settingsService: $settingsService,
			eolSyncSettings: $eolSettings,
			matcher: new EolMatcherService(),
			timeFactory: $this->timeFactory(),
			logger: $this->createMock(LoggerInterface::class)
		);

		$status = $service->run();

		$this->assertTrue($status['available']);
		$this->assertSame(1, $status['matched']);
		$this->assertSame(0, $status['skipped']);
		$this->assertSame($recordedStatus, $status);

		$this->assertCount(1, $savedObjects);
		$this->assertSame('2028-11-09', $savedObjects[0]['dateEndSupport']);
		$this->assertSame('endoflife.date', $savedObjects[0]['eolSource']);
		$this->assertSame('keep me', $savedObjects[0]['shortDescription']);
	}//end testSuccessfulRunMatchesStampsAndReportsStatus()

	/**
	 * A module with no eolProductSlug is never read or written — the
	 * matcher must include zero unmapped modules (spec "no read, no
	 * write").
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#scenario-a-mapped-module-is-eligible-for-matching
	 * @return void
	 */
	public function testUnmappedModuleIsNeverProcessed(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$eolSettings = $this->createMock(EolSyncSettings::class);
		$eolSettings->method('getEolSyncConfig')->willReturn(self::DEFAULT_CONFIG);
		$settingsService->method('isOpenRegisterInstalled')->willReturn(true);
		$settingsService->method('getRegisterIdForObjectType')->willReturn(10);
		$settingsService->method('getSchemaIdForObjectType')->willReturnMap(
			[
				['module', 20],
				['moduleVersion', 21],
			]
		);

		$unmappedModule = ['id' => 'module-uuid-2', 'eolProductSlug' => ''];

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturnCallback(
			function (array $query) use ($unmappedModule): array {
				if (($query['@self']['schema'] ?? null) === 20) {
					return [$unmappedModule];
				}
				// The moduleVersie schema (21) must never be queried for an
				// unmapped module.
				$this->fail('moduleVersie must not be read for an unmapped module');
			}
		);
		$objectService->expects($this->never())->method('findAll');
		$objectService->expects($this->never())->method('saveObject');

		$settingsService->method('getObjectService')->willReturn($objectService);

		$service = new EolSyncService(
			settingsService: $settingsService,
			eolSyncSettings: $eolSettings,
			matcher: new EolMatcherService(),
			timeFactory: $this->timeFactory(),
			logger: $this->createMock(LoggerInterface::class)
		);

		$status = $service->run();

		$this->assertTrue($status['available']);
		$this->assertSame(0, $status['matched']);
		$this->assertSame(0, $status['skipped']);
	}//end testUnmappedModuleIsNeverProcessed()

	/**
	 * A version no end-of-life cycle matches is counted as skipped and is not written.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#scenario-a-mapped-module-is-eligible-for-matching
	 * @return void
	 */
	public function testAVersionWithoutAMatchingCycleIsCountedAsSkipped(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$eolSettings = $this->createMock(EolSyncSettings::class);
		$eolSettings->method('getEolSyncConfig')->willReturn(self::DEFAULT_CONFIG);
		$settingsService->method('isOpenRegisterInstalled')->willReturn(true);
		$settingsService->method('getRegisterIdForObjectType')->willReturn(10);
		$settingsService->method('getSchemaIdForObjectType')->willReturnMap([['module', 20], ['moduleVersion', 21]]);

		$module = ['id' => 'module-uuid-1', 'eolProductSlug' => 'postgresql'];
		$moduleVersion = ['id' => 'mv-uuid-1', 'module' => 'module-uuid-1', 'version' => '99.0'];

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturnCallback(
			static fn (array $query): array => match ($query['@self']['schema'] ?? null) {
				20 => [$module],
				21 => [$moduleVersion],
				default => [],
			}
		);
		$objectService->method('findAll')->willReturn([['product' => 'postgresql', 'cycle' => '16', 'eol' => '2028-11-09']]);
		$objectService->expects($this->never())->method('saveObject');
		$settingsService->method('getObjectService')->willReturn($objectService);

		$service = new EolSyncService(
			settingsService: $settingsService,
			eolSyncSettings: $eolSettings,
			matcher: new EolMatcherService(),
			timeFactory: $this->timeFactory(),
			logger: $this->createMock(LoggerInterface::class)
		);

		$status = $service->run();

		$this->assertSame(0, $status['matched']);
		$this->assertSame(1, $status['skipped']);
	}//end testAVersionWithoutAMatchingCycleIsCountedAsSkipped()

	/**
	 * getConfig()/updateConfig()/getStatus() are thin delegators onto
	 * EolSyncSettings — the actual persistence/merge behaviour is covered
	 * by EolSyncSettingsTest.
	 *
	 * @return void
	 */
	public function testConfigAndStatusDelegateToEolSyncSettings(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$eolSettings = $this->createMock(EolSyncSettings::class);
		$eolSettings->expects($this->once())->method('getEolSyncConfig')->willReturn(self::DEFAULT_CONFIG);
		$eolSettings->expects($this->once())->method('updateEolSyncConfig')->with(['enabled' => false])
			->willReturn(['success' => true, 'config' => self::DEFAULT_CONFIG]);
		$eolSettings->expects($this->once())->method('getEolSyncStatus')->willReturn(
			['available' => true, 'reason' => null, 'matched' => 3, 'skipped' => 1, 'lastRunAt' => '2026-07-23T12:00:00+00:00']
		);

		$service = new EolSyncService(
			settingsService: $settingsService,
			eolSyncSettings: $eolSettings,
			matcher: new EolMatcherService(),
			timeFactory: $this->timeFactory(),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame(self::DEFAULT_CONFIG, $service->getConfig());
		$this->assertSame(['success' => true, 'config' => self::DEFAULT_CONFIG], $service->updateConfig(['enabled' => false]));
		$this->assertSame(3, $service->getStatus()['matched']);
	}//end testConfigAndStatusDelegateToEolSyncSettings()

	/**
	 * A stamped version also stamps the two components that are it, through a bounded lookup.
	 *
	 * @spec openspec/changes/archive/2026-11-24-operations-technology-components/specs/technology-components/spec.md#requirement-req-tco-004-the-end-of-life-sync-shall-stamp-a-components-end-of-support-from-the-software-version-it-is
	 * @spec openspec/specs/technology-components/spec.md#scenario-a-database-gets-postgresqls-end-of-support
	 * @return void
	 */
	public function testAStampedVersionStampsItsComponents(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$eolSettings = $this->createMock(EolSyncSettings::class);
		$eolSettings->method('getEolSyncConfig')->willReturn(self::DEFAULT_CONFIG);
		$settingsService->method('isOpenRegisterInstalled')->willReturn(true);
		$settingsService->method('getRegisterIdForObjectType')->willReturn(10);
		$settingsService->method('getSchemaIdForObjectType')->willReturnMap(
			[
				['module', 20],
				['moduleVersion', 21],
				['technologyComponent', 22],
			]
		);

		$components = [
			['id' => 'db-1', 'name' => 'Database 01', 'class' => 'Database', 'software' => 'mv-uuid-1', 'serialNumber' => 'keep me'],
			['@self' => ['id' => 'db-2'], 'name' => 'Database 02', 'class' => 'Database', 'software' => 'mv-uuid-1'],
		];
		$componentQueries = [];
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturnCallback(
			function (array $query) use ($components, &$componentQueries): array {
				$schema = ($query['@self']['schema'] ?? null);
				if ($schema === 20) {
					return [['id' => 'module-uuid-1', 'eolProductSlug' => 'postgresql']];
				}
				if ($schema === 21) {
					return [['id' => 'mv-uuid-1', 'module' => 'module-uuid-1', 'version' => '13.4']];
				}
				if ($schema === 22) {
					$componentQueries[] = $query;
					return $components;
				}
				return [];
			}
		);
		$objectService->method('findAll')->willReturn([['product' => 'postgresql', 'cycle' => '13', 'eol' => '2026-03-03']]);

		$saved = [];
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved) {
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$saved[] = ['schema' => $schema, 'uuid' => $uuid, 'object' => $object];
				return $this->createMock(\OCA\OpenRegister\Db\ObjectEntity::class);
			}
		);
		$settingsService->method('getObjectService')->willReturn($objectService);

		$service = new EolSyncService(
			settingsService: $settingsService,
			eolSyncSettings: $eolSettings,
			matcher: new EolMatcherService(),
			timeFactory: $this->timeFactory(),
			logger: $this->createMock(LoggerInterface::class),
			componentStamper: new TechnologyComponentEolStamper($settingsService, $this->createMock(LoggerInterface::class))
		);

		$this->assertSame(1, $service->run()['matched']);

		$this->assertSame([21, 22, 22], array_column($saved, 'schema'));
		$this->assertSame(['mv-uuid-1', 'db-1', 'db-2'], array_column($saved, 'uuid'));
		foreach ([1, 2] as $i) {
			$this->assertSame('2026-03-03', $saved[$i]['object']['endOfSupport']);
			$this->assertSame('endoflife.date', $saved[$i]['object']['eolSource']);
			$this->assertSame('2026-07-23T12:00:00+00:00', $saved[$i]['object']['eolUpdatedOn']);
			$this->assertSame('mv-uuid-1', $saved[$i]['object']['software']);
		}
		$this->assertSame('keep me', $saved[1]['object']['serialNumber']);

		$this->assertCount(1, $componentQueries);
		$this->assertSame('mv-uuid-1', $componentQueries[0]['software']);
		$this->assertSame(TechnologyComponentEolStamper::LIMIT, $componentQueries[0]['_limit']);
	}//end testAStampedVersionStampsItsComponents()

	/**
	 * A module served as an entity without an `id` in its body takes its uuid
	 * as id, and a plain object row is read as its properties; the versions of
	 * both are looked up under those ids.
	 *
	 * @return void
	 */
	public function testAnEntityModuleWithoutIdIsReadUnderItsUuid(): void {
		$settingsService = $this->createMock(SettingsService::class);
		$eolSettings = $this->createMock(EolSyncSettings::class);
		$eolSettings->method('getEolSyncConfig')->willReturn(self::DEFAULT_CONFIG);
		$settingsService->method('isOpenRegisterInstalled')->willReturn(true);
		$settingsService->method('getRegisterIdForObjectType')->willReturn(10);
		$settingsService->method('getSchemaIdForObjectType')->willReturnMap(
			[
				['module', 20],
				['moduleVersion', 21],
			]
		);

		$entityModule = new class() {
			/**
			 * @return array<string, mixed> The body, without an id.
			 */
			public function getObject(): array {
				return ['eolProductSlug' => 'postgresql'];
			}

			/**
			 * @return string The uuid.
			 */
			public function getUuid(): string {
				return 'module-uuid-9';
			}
		};

		$versionQueries = [];
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturnCallback(
			function (array $query) use ($entityModule, &$versionQueries): array {
				if (($query['@self']['schema'] ?? null) === 20) {
					return [$entityModule, (object)['id' => 'module-plain', 'eolProductSlug' => 'postgresql']];
				}
				$versionQueries[] = $query;
				return [];
			}
		);
		$objectService->method('findAll')->willReturn([['product' => 'postgresql', 'cycle' => '16', 'eol' => '2028-11-09']]);
		$objectService->expects($this->never())->method('saveObject');
		$settingsService->method('getObjectService')->willReturn($objectService);

		$service = new EolSyncService(
			settingsService: $settingsService,
			eolSyncSettings: $eolSettings,
			matcher: new EolMatcherService(),
			timeFactory: $this->timeFactory(),
			logger: $this->createMock(LoggerInterface::class)
		);

		$status = $service->run();

		$this->assertTrue($status['available']);
		$this->assertSame(['module-uuid-9', 'module-plain'], array_column($versionQueries, 'module'));
	}//end testAnEntityModuleWithoutIdIsReadUnderItsUuid()
}//end class
