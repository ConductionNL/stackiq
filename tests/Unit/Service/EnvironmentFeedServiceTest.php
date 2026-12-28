<?php

/**
 * The environment feed set-up: fill, preflight, save, store.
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
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ConnectionReportService;
use OCA\Stackiq\Service\EnvironmentFeedService;
use OCA\Stackiq\Service\Itsm\ItsmFlowGateway;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for EnvironmentFeedService.
 */
#[CoversClass(\OCA\Stackiq\Service\EnvironmentFeedService::class)]
#[UsesClass(\OCA\Stackiq\Service\ItsmExchangeService::class)]
#[UsesClass(\OCA\Stackiq\Service\PlaceholderTemplate::class)]
class EnvironmentFeedServiceTest extends TestCase {

	/**
	 * OpenRegister's flow store.
	 *
	 * @var ItsmFlowGateway&MockObject
	 */
	private ItsmFlowGateway&MockObject $gateway;

	/**
	 * App settings kept in memory.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings = [];

	/**
	 * Reports to integriq.
	 *
	 * @var ConnectionReportService&MockObject
	 */
	private ConnectionReportService&MockObject $reports;

	/**
	 * The service under test.
	 *
	 * @param string|null $templateDir Where the templates live.
	 *
	 * @return EnvironmentFeedService
	 */
	private function service(?string $templateDir = null): EnvironmentFeedService {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => (string) ($this->settings[$key] ?? $default));
		$config->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->settings[$key] = $value;
			return true;
		});
		$config->method('setValueBool')->willReturnCallback(function (string $app, string $key, bool $value): bool {
			$this->settings[$key] = $value;
			return true;
		});
		$config->method('getValueBool')->willReturnCallback(fn (string $app, string $key, bool $default = false): bool => (bool) ($this->settings[$key] ?? $default));

		return new EnvironmentFeedService(
			gateway: $this->gateway,
			appConfig: $config,
			logger: $this->createMock(LoggerInterface::class),
			connectionReports: $this->reports,
			templateDir: $templateDir
		);
	}//end service()

	/**
	 * A gateway with OpenRegister present and two integriq sources.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->gateway = $this->getMockBuilder(ItsmFlowGateway::class)
			->disableOriginalConstructor()
			->onlyMethods(['available', 'inspect', 'saveAndPublish', 'run', 'findObject'])
			->getMock();
		$this->gateway->method('findObject')->willReturnCallback(
			static function (string $register, string $schema, string $id): ?array {
				if ($register === 'integriq' && $schema === 'source' && $id === 'zuiddrecht') {
					return ['uuid' => 'src-zd', 'slug' => 'zuiddrecht', 'location' => 'https://Zuiddrecht.conduction.cloud/ocs'];
				}

				if ($register === 'integriq' && $schema === 'source' && $id === 'no-host') {
					return ['uuid' => 'src-nh', 'slug' => 'no-host', 'location' => ''];
				}

				return null;
			}
		);
		$this->reports  = $this->createMock(ConnectionReportService::class);
		$this->settings = [];
	}//end setUp()

	/**
	 * An instance gets the hourly inventory and the five-minute probe, filled for its source.
	 *
	 * @return void
	 */
	public function testAnInstanceSetUpCreatesInventoryAndProbe(): void {
		$this->gateway->method('available')->willReturn(true);
		$this->gateway->method('inspect')->willReturn(['blocking' => [], 'warnings' => []]);
		$saved = [];
		$this->gateway->expects($this->exactly(2))->method('saveAndPublish')->willReturnCallback(
			static function (array $flow, ?string $uuid) use (&$saved): string {
				$saved[] = [$flow, $uuid];
				return 'flow-' . count($saved);
			}
		);

		$this->reports->expects($this->once())->method('environmentFeedSetUp')->with(true, $this->stringContains('zuiddrecht.conduction.cloud'));

		$result = $this->service()->setUp(kind: 'instance', source: 'zuiddrecht', runAs: 'admin');

		$this->assertTrue($result['created']);
		$this->assertSame(['inventory' => 'flow-1', 'probe' => 'flow-2'], $result['flows']);
		$this->assertSame('zuiddrecht.conduction.cloud', $result['host']);
		$this->assertSame('0 * * * *', $saved[0][0]['cron']);
		$this->assertSame('*/5 * * * *', $saved[1][0]['cron']);
		$this->assertSame('Environment inventory: zuiddrecht.conduction.cloud', $saved[0][0]['name']);
		$json = (string) json_encode($saved, JSON_UNESCAPED_SLASHES);
		$this->assertStringNotContainsString('%', $json, 'every placeholder is filled');
		$this->assertStringContainsString('"sourceRef":"src-zd"', $json);
		$this->assertTrue($this->settings['environment_feed_enabled']);
		$stored = json_decode((string) $this->settings['environment_feed'], true);
		$this->assertSame('instance', $stored['sources']['src-zd']['kind']);
		$this->assertSame('flow-1', $stored['sources']['src-zd']['flows']['inventory']);
	}//end testAnInstanceSetUpCreatesInventoryAndProbe()

	/**
	 * A platform source (the platform portal) gets one hourly inventory that keys each tenant under the source,
	 * the order flow that sends a new provisioning request to the portal, and the status flow that reads the portal
	 * every five minutes.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
	 *
	 * @return void
	 */
	public function testAPlatformSetUpCreatesTheTenantInventory(): void {
		$this->gateway->method('available')->willReturn(true);
		$this->gateway->method('inspect')->willReturn(['blocking' => [], 'warnings' => []]);
		$saved = [];
		$this->gateway->expects($this->exactly(3))->method('saveAndPublish')->willReturnCallback(
			static function (array $flow, ?string $uuid) use (&$saved): string {
				$saved[] = $flow;
				return 'flow-p' . count($saved);
			}
		);

		$result = $this->service()->setUp(kind: 'platform', source: 'zuiddrecht', runAs: 'admin');

		$this->assertTrue($result['created']);
		$this->assertSame(['inventory' => 'flow-p1', 'order' => 'flow-p2', 'status' => 'flow-p3'], $result['flows']);
		$this->assertSame('*/5 * * * *', $saved[2]['cron']);
		$this->assertSame('zuiddrecht', $saved[2]['nodes'][4]['config']['source']);
		$this->assertSame('0 * * * *', $saved[0]['cron']);
		$this->assertSame('object.created', $saved[1]['trigger']);
		$this->assertSame('zuiddrecht', $saved[1]['nodes'][3]['config']['source']);
		$json = (string) json_encode($saved, JSON_UNESCAPED_SLASHES);
		$this->assertStringNotContainsString('%', $json, 'every placeholder is filled');
		$this->assertStringContainsString('"sourceRef":"src-zd/{{ tenant.id }}"', $json);
		$this->assertStringContainsString('"endpoint":"/tenant/inventory"', $json);
		$stored = json_decode((string) $this->settings['environment_feed'], true);
		$this->assertSame('platform', $stored['sources']['src-zd']['kind']);
	}//end testAPlatformSetUpCreatesTheTenantInventory()

	/**
	 * Building the flows of an unknown kind is refused.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
	 *
	 * @return void
	 */
	public function testBuildingAnUnknownKindIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown environment kind "website"');

		$this->service()->buildFlows(kind: 'website', source: ['slug' => 'x', 'ref' => 'r', 'host' => 'h'], runAs: 'admin');
	}//end testBuildingAnUnknownKindIsRefused()

	/**
	 * Setting up the same source again updates its flows instead of adding them.
	 *
	 * @return void
	 */
	public function testASecondSetUpUpdatesTheSameFlows(): void {
		$this->gateway->method('available')->willReturn(true);
		$this->gateway->method('inspect')->willReturn(['blocking' => [], 'warnings' => []]);
		$uuids = [];
		$this->gateway->method('saveAndPublish')->willReturnCallback(
			static function (array $flow, ?string $uuid) use (&$uuids): string {
				$uuids[] = $uuid;
				return $uuid ?? ('flow-' . count($uuids));
			}
		);

		$service = $this->service();
		$first   = $service->setUp(kind: 'self-hosted', source: 'zuiddrecht', runAs: 'admin');
		$uuids   = [];
		$second  = $service->setUp(kind: 'self-hosted', source: 'zuiddrecht', runAs: 'admin');

		$this->assertSame(['pull'], array_keys($first['flows']));
		$this->assertSame(array_values($first['flows']), $uuids);
		$this->assertSame($first['flows'], $second['flows']);
		$this->assertCount(1, $this->service()->status()['sources']);
	}//end testASecondSetUpUpdatesTheSameFlows()

	/**
	 * One flow refused by preflight: nothing is saved and the switch stays off.
	 *
	 * @return void
	 */
	public function testABlockedFlowCreatesNothing(): void {
		$this->gateway->method('available')->willReturn(true);
		$this->gateway->method('inspect')->willReturnCallback(
			static function (array $flow): array {
				if (str_starts_with($flow['name'], 'Environment probe') === true) {
					return ['blocking' => [['step' => 'probe', 'reason' => 'unknown-node-type']], 'warnings' => []];
				}

				return ['blocking' => [], 'warnings' => []];
			}
		);
		$this->gateway->expects($this->never())->method('saveAndPublish');
		$this->reports->expects($this->once())->method('environmentFeedSetUp')->with(false, $this->stringContains('Nothing was created'));

		$result = $this->service()->setUp(kind: 'instance', source: 'zuiddrecht', runAs: 'admin');

		$this->assertFalse($result['created']);
		$this->assertStringContainsString('flow "probe": step probe, unknown-node-type', $result['message']);
		$this->assertArrayNotHasKey('environment_feed_enabled', $this->settings);
	}//end testABlockedFlowCreatesNothing()

	/**
	 * Each missing precondition refuses with its own reason, before any flow is checked.
	 *
	 * @return void
	 */
	public function testPreconditionsRefuse(): void {
		$this->gateway->method('available')->willReturn(true);
		$this->gateway->expects($this->never())->method('inspect');
		$service = $this->service();

		$this->assertStringContainsString('Unknown environment kind', $service->setUp(kind: 'website', source: 'zuiddrecht', runAs: 'admin')['message']);
		$this->assertStringContainsString('Choose the integriq source', $service->setUp(kind: 'instance', source: ' ', runAs: 'admin')['message']);
		$this->assertStringContainsString('has no source "elsewhere"', $service->setUp(kind: 'instance', source: 'elsewhere', runAs: 'admin')['message']);
		$this->assertStringContainsString('no location with a host', $service->setUp(kind: 'instance', source: 'no-host', runAs: 'admin')['message']);
	}//end testPreconditionsRefuse()

	/**
	 * Without OpenRegister's flow engine nothing starts, and status says so.
	 *
	 * @return void
	 */
	public function testWithoutTheFlowEngineNothingStarts(): void {
		$this->gateway->method('available')->willReturn(false);

		$service = $this->service();
		$result  = $service->setUp(kind: 'instance', source: 'zuiddrecht', runAs: 'admin');

		$this->assertFalse($result['created']);
		$this->assertStringContainsString('flow engine is not available', $result['message']);
		$this->assertSame(['available' => false, 'enabled' => false, 'kinds' => ['instance', 'self-hosted', 'platform'], 'sources' => []], $service->status());
	}//end testWithoutTheFlowEngineNothingStarts()

	/**
	 * A save that fails halfway keeps the uuids saved so far, so the next set-up updates them.
	 *
	 * @return void
	 */
	public function testAFailedSaveKeepsWhatWasSaved(): void {
		$this->gateway->method('available')->willReturn(true);
		$this->gateway->method('inspect')->willReturn(['blocking' => [], 'warnings' => []]);
		$calls = 0;
		$this->gateway->method('saveAndPublish')->willReturnCallback(
			static function () use (&$calls): string {
				$calls++;
				if ($calls === 2) {
					throw new RuntimeException('database gone');
				}

				return 'flow-' . $calls;
			}
		);

		$result = $this->service()->setUp(kind: 'instance', source: 'zuiddrecht', runAs: 'admin');

		$this->assertFalse($result['created']);
		$this->assertStringContainsString('after 1 of 2: database gone', $result['message']);
		$stored = json_decode((string) $this->settings['environment_feed'], true);
		$this->assertSame(['inventory' => 'flow-1'], $stored['sources']['src-zd']['flows']);
	}//end testAFailedSaveKeepsWhatWasSaved()

	/**
	 * A missing template refuses instead of saving half a feed.
	 *
	 * @return void
	 */
	public function testAMissingTemplateRefuses(): void {
		$this->gateway->method('available')->willReturn(true);
		$this->gateway->expects($this->never())->method('saveAndPublish');

		$result = $this->service(templateDir: sys_get_temp_dir() . '/no-such-dir')->setUp(kind: 'instance', source: 'zuiddrecht', runAs: 'admin');

		$this->assertFalse($result['created']);
		$this->assertStringContainsString('environment-instance-inventory.json is missing', $result['message']);
	}//end testAMissingTemplateRefuses()
}//end class
