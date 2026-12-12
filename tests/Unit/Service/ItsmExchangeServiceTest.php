<?php

/**
 * The service desk exchange set-up: all flows or none, and updates rather than duplicates.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/sharing-itsm-exchange/specs/itsm-exchange/spec.md#requirement-req-itx-001-an-administrator-sets-up-the-exchange-without-stackiq-holding-a-credential
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ConnectionReportService;
use OCA\Stackiq\Service\Itsm\ItsmFlowGateway;
use OCA\Stackiq\Service\ItsmExchangeService;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Asserts what the set-up creates, refuses and reports.
 */
class ItsmExchangeServiceTest extends TestCase {

	/**
	 * The organisation whose applications are exchanged.
	 *
	 * @var string
	 */
	private const ORG = '0f6c3a8e-1111-4c2b-9d6a-2a1b3c4d5e6f';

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
	 * @return ItsmExchangeService
	 */
	private function service(?string $templateDir = null): ItsmExchangeService {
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

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturn('https://cloud.example.nl/index.php/apps/stackiq');

		return new ItsmExchangeService(
			gateway: $this->gateway,
			appConfig: $config,
			urlGenerator: $urls,
			logger: $this->createMock(LoggerInterface::class),
			connectionReports: $this->reports,
			templateDir: $templateDir
		);
	}//end service()

	/**
	 * A gateway with OpenRegister present, the organisation and the TOPdesk source found.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->gateway = $this->getMockBuilder(ItsmFlowGateway::class)
			->disableOriginalConstructor()
			->onlyMethods(['available', 'inspect', 'saveAndPublish', 'run', 'findObject'])
			->getMock();
		$this->gateway->method('available')->willReturn(true);
		$this->gateway->method('findObject')->willReturnCallback(
			static function (string $register, string $schema, string $id): ?array {
				if ($register === 'stackiq' && $schema === 'organization' && in_array($id, [self::ORG, 'gemeente-rotterdam'], true) === true) {
					return ['uuid' => self::ORG, 'name' => 'Gemeente Rotterdam'];
				}

				if ($register === 'directory' && $schema === 'nc-organisation' && $id === 'gemeente-delft') {
					return ['uuid' => 'org-shared', 'name' => 'Gemeente Delft'];
				}

				if ($register === 'integriq' && $schema === 'source' && $id === 'topdesk') {
					return ['uuid' => 'src-1', 'slug' => 'topdesk', 'location' => 'https://rotterdam.topdesk.net/tas/api'];
				}

				return null;
			}
		);
		$this->reports  = $this->createMock(ConnectionReportService::class);
		$this->settings = [];
	}//end setUp()

	/**
	 * Every flow passes preflight: all six are saved, published, stored, and the switch goes on.
	 *
	 * @return void
	 */
	public function testAValidSetUpCreatesEveryFlow(): void {
		$this->gateway->method('inspect')->willReturn(['blocking' => [], 'warnings' => []]);
		$saved = [];
		$this->gateway->expects($this->exactly(6))->method('saveAndPublish')->willReturnCallback(
			static function (array $flow, ?string $uuid) use (&$saved): string {
				$saved[] = [$flow, $uuid];
				return 'flow-' . count($saved);
			}
		);
		$this->reports->expects($this->once())->method('itsmSetUp')->with(true, $this->stringContains('TOPdesk'));

		$result = $this->service()->setUp(desk: 'topdesk', organisation: self::ORG, runAs: 'admin');

		$this->assertTrue($result['created']);
		$this->assertSame(['applications', 'relations', 'licences', 'contracts', 'outbound', 'file'], array_keys($result['flows']));
		$this->assertSame([null, null, null, null, null, null], array_column($saved, 1), 'a first set-up creates');
		$this->assertStringContainsString('https://rotterdam.topdesk.net/tas/secure', (string) json_encode($saved[4][0], JSON_UNESCAPED_SLASHES), 'the record link uses the source the admin set up');
		$this->assertStringContainsString(self::ORG, (string) json_encode($saved[0][0]), 'the import writes usages of the chosen organisation');
		$this->assertTrue($this->settings['itsm_exchange_enabled']);
		$stored = json_decode((string) $this->settings['itsm_exchange'], true);
		$this->assertSame('topdesk', $stored['desk']);
		$this->assertSame(self::ORG, $stored['organisation']);
		$this->assertSame('flow-1', $stored['flows']['applications']);
	}//end testAValidSetUpCreatesEveryFlow()

	/**
	 * Setting up again passes the stored uuids, so the flows are updated, not added.
	 *
	 * @return void
	 */
	public function testASecondSetUpUpdatesTheSameFlows(): void {
		$this->gateway->method('inspect')->willReturn(['blocking' => [], 'warnings' => []]);
		$uuids = [];
		$this->gateway->method('saveAndPublish')->willReturnCallback(
			static function (array $flow, ?string $uuid) use (&$uuids): string {
				$uuids[] = $uuid;
				return $uuid ?? ('flow-' . count($uuids));
			}
		);

		$service = $this->service();
		$first   = $service->setUp(desk: 'topdesk', organisation: self::ORG, runAs: 'admin');
		$uuids   = [];
		$second  = $service->setUp(desk: 'topdesk', organisation: self::ORG, runAs: 'admin');

		$this->assertSame(array_values($first['flows']), $uuids);
		$this->assertSame($first['flows'], $second['flows']);
	}//end testASecondSetUpUpdatesTheSameFlows()

	/**
	 * One flow blocked by preflight: nothing is saved, and the answer names the flow, the step and the reason.
	 *
	 * @return void
	 */
	public function testABlockedFlowCreatesNothing(): void {
		$this->gateway->method('inspect')->willReturnCallback(
			static function (array $flow): array {
				if (str_contains($flow['name'], 'relations') === true) {
					return ['blocking' => [['step' => 'map-all', 'reason' => 'node-config-rejected', 'detail' => 'no mapping itsm-topdesk-relation-inbound']], 'warnings' => []];
				}

				return ['blocking' => [], 'warnings' => []];
			}
		);
		$this->gateway->expects($this->never())->method('saveAndPublish');
		$this->reports->expects($this->once())->method('itsmSetUp')->with(false, $this->anything());

		$result = $this->service()->setUp(desk: 'topdesk', organisation: self::ORG, runAs: 'admin');

		$this->assertFalse($result['created']);
		$this->assertSame(['relations'], array_keys($result['blocking']));
		$this->assertStringContainsString('relations', $result['message']);
		$this->assertStringContainsString('map-all', $result['message']);
		$this->assertStringContainsString('node-config-rejected', $result['message']);
		$this->assertArrayNotHasKey('itsm_exchange_enabled', $this->settings);
	}//end testABlockedFlowCreatesNothing()

	/**
	 * An unknown desk, an unknown organisation or a missing integriq source is refused before any flow is built.
	 *
	 * @return void
	 */
	public function testWhatIsMissingIsNamed(): void {
		$this->gateway->expects($this->never())->method('inspect');
		$this->gateway->expects($this->never())->method('saveAndPublish');
		$service = $this->service();

		$this->assertStringContainsString('Unknown service desk', $service->setUp(desk: 'jira', organisation: self::ORG, runAs: 'admin')['message']);
		$this->assertStringContainsString('does not exist', $service->setUp(desk: 'topdesk', organisation: 'nope', runAs: 'admin')['message']);
		$this->assertStringContainsString('no source "servicenow"', $service->setUp(desk: 'servicenow', organisation: self::ORG, runAs: 'admin')['message']);
	}//end testWhatIsMissingIsNamed()

	/**
	 * An organisation given by slug is stored, and written into the flows, as its uuid.
	 *
	 * @return void
	 */
	public function testAnOrganisationGivenBySlugIsStoredAsItsUuid(): void {
		$this->gateway->method('inspect')->willReturn(['blocking' => [], 'warnings' => []]);
		$saved = [];
		$this->gateway->method('saveAndPublish')->willReturnCallback(
			static function (array $flow) use (&$saved): string {
				$saved[] = $flow;
				return 'flow-' . count($saved);
			}
		);

		$this->service()->setUp(desk: 'topdesk', organisation: 'gemeente-rotterdam', runAs: 'admin');

		$this->assertSame(self::ORG, json_decode((string) $this->settings['itsm_exchange'], true)['organisation']);
		$this->assertStringContainsString(self::ORG, (string) json_encode($saved[0]));
		$this->assertStringNotContainsString('gemeente-rotterdam', (string) json_encode($saved));
	}//end testAnOrganisationGivenBySlugIsStoredAsItsUuid()

	/**
	 * A preflight that throws is a refusal the page can show, reported to integriq, not an error.
	 *
	 * @return void
	 */
	public function testAPreflightThatThrowsIsARefusal(): void {
		$this->gateway->method('inspect')->willThrowException(new \RuntimeException('preflight unresolvable'));
		$this->gateway->expects($this->never())->method('saveAndPublish');
		$this->reports->expects($this->once())->method('itsmSetUp')->with(false, $this->stringContains('preflight unresolvable'));

		$result = $this->service()->setUp(desk: 'topdesk', organisation: self::ORG, runAs: 'admin');

		$this->assertFalse($result['created']);
		$this->assertStringContainsString('Nothing was created', $result['message']);
	}//end testAPreflightThatThrowsIsARefusal()
	/**
	 * The preconditions in their order, with their exact messages: the engine, the desk, the organisation
	 * (also one found without a uuid) and the integriq source; met, they give the source and the uuid.
	 *
	 * @return void
	 */
	public function testThePreconditionsInOrder(): void {
		$preconditions = new \ReflectionMethod(ItsmExchangeService::class, 'preconditions');
		$preconditions->setAccessible(true);
		$service = $this->service();

		$this->assertSame('Unknown service desk "jira".', $preconditions->invoke($service, 'jira', self::ORG));
		$this->assertSame('The organisation nope does not exist in stackiq.', $preconditions->invoke($service, 'topdesk', 'nope'));
		$this->assertSame(
			'Integriq has no source "servicenow". Add the ServiceNow source in integriq first.',
			$preconditions->invoke($service, 'servicenow', 'gemeente-rotterdam')
		);
		$this->assertSame(
			['source' => ['uuid' => 'src-1', 'slug' => 'topdesk', 'location' => 'https://rotterdam.topdesk.net/tas/api'], 'organisation' => self::ORG],
			$preconditions->invoke($service, 'topdesk', 'gemeente-rotterdam')
		);

		$this->assertSame(
			['source' => ['uuid' => 'src-1', 'slug' => 'topdesk', 'location' => 'https://rotterdam.topdesk.net/tas/api'], 'organisation' => 'org-shared'],
			$preconditions->invoke($service, 'topdesk', 'gemeente-delft'),
			'a shared organisation is found in OpenRegister\'s register'
		);

		$this->gateway = $this->getMockBuilder(ItsmFlowGateway::class)
			->disableOriginalConstructor()
			->onlyMethods(['available', 'inspect', 'saveAndPublish', 'run', 'findObject'])
			->getMock();
		$this->gateway->method('available')->willReturn(true);
		$this->gateway->method('findObject')->willReturn(['name' => 'no uuid']);
		$this->assertSame('The organisation org-x does not exist in stackiq.', $preconditions->invoke($this->service(), 'topdesk', 'org-x'));

		$this->gateway = $this->getMockBuilder(ItsmFlowGateway::class)
			->disableOriginalConstructor()
			->onlyMethods(['available', 'inspect', 'saveAndPublish', 'run', 'findObject'])
			->getMock();
		$this->gateway->method('available')->willReturn(false);
		$this->gateway->expects($this->never())->method('findObject');
		$this->assertSame(
			'OpenRegister\'s flow engine is not available, so no exchange can be set up.',
			$preconditions->invoke($this->service(), 'jira', self::ORG)
		);
	}//end testThePreconditionsInOrder()

	/**
	 * An unknown desk is refused with the desks that can be chosen.
	 *
	 * @return void
	 */
	public function testAnUnknownDeskIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown service desk "remedy". Choose one of: topdesk');

		$this->service()->buildFlows(desk: 'remedy', organisation: self::ORG, runAs: 'admin', location: '');
	}//end testAnUnknownDeskIsRefused()

	/**
	 * A save that fails part way keeps the flows already saved, so a retry updates them instead of adding copies.
	 *
	 * @return void
	 */
	public function testASaveThatFailsPartWayKeepsTheSavedFlows(): void {
		$this->gateway->method('inspect')->willReturn(['blocking' => [], 'warnings' => []]);
		$calls = 0;
		$this->gateway->method('saveAndPublish')->willReturnCallback(
			static function () use (&$calls): string {
				$calls++;
				if ($calls === 3) {
					throw new \RuntimeException('engine locked');
				}

				return 'flow-' . $calls;
			}
		);

		$result = $this->service()->setUp(desk: 'topdesk', organisation: self::ORG, runAs: 'admin');

		$this->assertFalse($result['created']);
		$this->assertSame('Saving the flows failed after 2 of 6: engine locked', $result['message']);
		$stored = json_decode((string) $this->settings['itsm_exchange'], true);
		$this->assertSame(['applications' => 'flow-1', 'relations' => 'flow-2'], $stored['flows']);
		$this->assertArrayNotHasKey('itsm_exchange_enabled', $this->settings, 'a partial set-up is not switched on');
	}//end testASaveThatFailsPartWayKeepsTheSavedFlows()

	/**
	 * A stored set-up that is not JSON is read as none, so every flow is created anew.
	 *
	 * @return void
	 */
	public function testAnUnreadableStoredSetUpIsReadAsNone(): void {
		$this->settings['itsm_exchange'] = 'not json';
		$this->gateway->method('inspect')->willReturn(['blocking' => [], 'warnings' => []]);
		$uuids = [];
		$this->gateway->method('saveAndPublish')->willReturnCallback(
			static function (array $flow, ?string $uuid) use (&$uuids): string {
				$uuids[] = $uuid;
				return 'flow';
			}
		);

		$this->assertTrue($this->service()->setUp(desk: 'topdesk', organisation: self::ORG, runAs: 'admin')['created']);
		$this->assertSame([null, null, null, null, null, null], $uuids);
	}//end testAnUnreadableStoredSetUpIsReadAsNone()

	/**
	 * The base keeps the scheme, host and port and drops the path; a location without a host has none.
	 *
	 * @return void
	 */
	public function testTheBaseOfALocation(): void {
		$this->assertSame('http://desk.local:8443', ItsmExchangeService::baseOf(location: ' http://desk.local:8443/tas/api '));
		$this->assertSame('https://rotterdam.topdesk.net', ItsmExchangeService::baseOf(location: 'https://rotterdam.topdesk.net/tas/api'));
		$this->assertSame('', ItsmExchangeService::baseOf(location: '/tas/api'));
		$this->assertSame('', ItsmExchangeService::baseOf(location: 'http:///broken'));
	}//end testTheBaseOfALocation()

	/**
	 * A missing flow template stops the set-up before anything is created.
	 *
	 * @return void
	 */
	public function testAMissingTemplateCreatesNothing(): void {
		$this->gateway->expects($this->never())->method('saveAndPublish');

		$result = $this->service(templateDir: sys_get_temp_dir() . '/stackiq-no-templates-' . getmypid())->setUp(desk: 'topdesk', organisation: self::ORG, runAs: 'admin');

		$this->assertFalse($result['created']);
		$this->assertStringContainsString('The flow template itsm-inbound-applications.json is missing or not JSON.', $result['message']);
	}//end testAMissingTemplateCreatesNothing()
}//end class
