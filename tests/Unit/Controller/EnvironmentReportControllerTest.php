<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Controller\EnvironmentReportController;
use OCA\Stackiq\Service\Environment\BackupReport;
use OCA\Stackiq\Service\Environment\EnvironmentReportIntake;
use OCA\Stackiq\Service\Environment\EnvironmentReportService;
use OCA\Stackiq\Service\Environment\EnvironmentStaffGroups;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
 */
class EnvironmentReportControllerTest extends TestCase {

	private const VELDHUIS = '0d9e4c1a-7b2f-4c3d-9e8f-1a2b3c4d5e6f';

	/** @var array<string, mixed> */
	private array $config = [];

	/** @var list<array<string, mixed>> */
	private array $saved = [];

	/** @var array<string, mixed> */
	private array $environment = [];

	/** Whether saving the environment fails with an unexpected error. */
	private bool $saveFails = false;

	private function appConfig(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (string $a, string $k, string $d = ''): string => (string) ($this->config[$k] ?? $d));
		$config->method('getValueInt')->willReturnCallback(fn (string $a, string $k, int $d = 0): int => (int) ($this->config[$k] ?? $d));
		$config->method('setValueString')->willReturnCallback(function (string $a, string $k, string $v): bool {
			$this->config[$k] = $v;
			return true;
		});
		$config->method('setValueInt')->willReturnCallback(function (string $a, string $k, int $v): bool {
			$this->config[$k] = $v;
			return true;
		});

		return $config;
	}//end appConfig()

	private function service(): EnvironmentReportService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(function () {
			if ($this->environment === []) {
				return null;
			}

			$entity = $this->createMock(ObjectEntityInterface::class);
			$entity->method('getObject')->willReturn($this->environment);
			return $entity;
		});
		$objects->method('saveObject')->willReturnCallback(function (array $object) {
			if ($this->saveFails === true) {
				throw new \Error('database gone');
			}

			$this->saved[] = $object;
			return $this->createMock(ObjectEntityInterface::class);
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		$this->container = $container;

		return new EnvironmentReportService($container, $this->appConfig());
	}//end service()

	private ?ContainerInterface $container = null;

	private function controller(string $authorization, array $params, ?string $uid = null, bool $staff = false, ?EnvironmentReportService $service = null): EnvironmentReportController {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => ($name === 'Authorization' ? $authorization : ''));
		$request->method('getParam')->willReturnCallback(static fn (string $name) => ($params[$name] ?? null));
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(EnvironmentStaffGroups::class);
		$groups->method('isStaff')->willReturn($staff);

		$service = ($service ?? $this->service());

		return new EnvironmentReportController($request, new EnvironmentReportIntake($service, new BackupReport($this->container, $this->appConfig()), $this->createMock(LoggerInterface::class)), $groups, $session);
	}//end controller()

	private function intake(EnvironmentReportService $service): EnvironmentReportIntake {
		return new EnvironmentReportIntake($service, $this->createMock(BackupReport::class), $this->createMock(LoggerInterface::class));
	}//end intake()

	private function issue(): string {
		$this->environment = ['host' => 'cloud.veldhuis.nl', 'kind' => 'self-hosted', 'status' => 'active', 'client' => 'c-vh', 'apps' => [['appId' => 'pipelinq', 'name' => 'Pipelinq', 'installedVersion' => '1.5.1', 'enabled' => true, 'firstSeenAt' => '2026-01-02T10:00:00+00:00']]];
		$response          = $this->controller('', [], 'noor', true)->issueToken(self::VELDHUIS);
		$this->assertSame(201, $response->getStatus());

		return $response->getData()['token'];
	}//end issue()

	public function testVeldhuisReports(): void {
		$token = $this->issue();
		$this->assertStringStartsWith(self::VELDHUIS.'.', $token);
		$this->assertStringNotContainsString(substr($token, 37), implode(' ', array_map('strval', $this->config)), 'only a hash is stored');

		$response = $this->controller('Bearer '.$token, ['nextcloudVersion' => '31.0.4', 'apps' => [['id' => 'pipelinq', 'version' => '1.5.2', 'enabled' => true]], 'client' => 'other', 'status' => 'retired'])->report();

		$this->assertSame(200, $response->getStatus());
		$this->assertCount(1, $this->saved);
		$saved = $this->saved[0];
		$this->assertSame('31.0.4', $saved['nextcloudVersion']);
		$this->assertSame([['appId' => 'pipelinq', 'installedVersion' => '1.5.2', 'enabled' => true, 'name' => 'Pipelinq', 'firstSeenAt' => '2026-01-02T10:00:00+00:00']], $saved['apps']);
		$this->assertSame('self-report', $saved['reportSource']);
		$this->assertSame($response->getData()['reportedAt'], $saved['lastReportedAt']);
		$this->assertSame('c-vh', $saved['client'], 'a report never writes what staff own');
		$this->assertSame('active', $saved['status']);
	}//end testVeldhuisReports()

	public function testAReportFromASelfHostedClientLeavesTheHostingPartyEmpty(): void {
		$token = $this->issue();

		$response = $this->controller('Bearer '.$token, ['nextcloudVersion' => '31.0.4', 'apps' => [['id' => 'pipelinq', 'version' => '1.5.2', 'enabled' => true]], 'hostingParty' => 'Procolix', 'location' => 'NL'])->report();

		$this->assertSame(200, $response->getStatus());
		$this->assertCount(1, $this->saved);
		$this->assertSame('31.0.4', $this->saved[0]['nextcloudVersion']);
		$this->assertSame('1.5.2', $this->saved[0]['apps'][0]['installedVersion']);
		$this->assertArrayNotHasKey('hostingParty', $this->saved[0], 'a self-hosted environment has no hosting party');
		$this->assertArrayNotHasKey('location', $this->saved[0]);
	}//end testAReportFromASelfHostedClientLeavesTheHostingPartyEmpty()

	/**
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	public function testAWrongTokenChangesNothing(): void {
		$token = $this->issue();
		foreach (['Bearer '.substr($token, 0, -1).'x', 'Bearer '.self::VELDHUIS.'.short', 'Bearer nonsense', '', 'Basic '.$token] as $header) {
			$response = $this->controller($header, ['nextcloudVersion' => '31.0.4', 'apps' => []])->report();
			$this->assertSame(401, $response->getStatus(), $header);
			$this->assertTrue($response->isThrottled(), 'the failure counts for brute-force protection');
		}

		$this->assertSame([], $this->saved);
	}//end testAWrongTokenChangesNothing()

	public function testTheBodyIsNotReadBeforeTheToken(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn('Bearer nope');
		$request->expects($this->never())->method('getParam');
		$controller = new EnvironmentReportController($request, $this->intake($this->service()), $this->createMock(EnvironmentStaffGroups::class), $this->createMock(IUserSession::class));

		$this->assertSame(401, $controller->report()->getStatus());
	}//end testTheBodyIsNotReadBeforeTheToken()

	public function testASecondReportWithinTheHourIsRefused(): void {
		$token = $this->issue();
		$body  = ['nextcloudVersion' => '31.0.4', 'apps' => []];

		$this->assertSame(200, $this->controller('Bearer '.$token, $body)->report()->getStatus());
		$this->assertSame(429, $this->controller('Bearer '.$token, $body)->report()->getStatus());
		$this->assertCount(1, $this->saved);
	}//end testASecondReportWithinTheHourIsRefused()

	public function testAMalformedReportIsRefused(): void {
		$token = $this->issue();
		foreach ([
			['apps' => []],
			['nextcloudVersion' => 'latest', 'apps' => []],
			['nextcloudVersion' => '31.0.4', 'apps' => 'pipelinq'],
			['nextcloudVersion' => '31.0.4', 'apps' => [['id' => 'pipelinq']]],
			['nextcloudVersion' => '31.0.4', 'apps' => [['id' => '../etc', 'version' => '1.0']]],
			['nextcloudVersion' => '31.0.4', 'apps' => [['id' => 'pipelinq', 'version' => '1.0', 'enabled' => 'yes']]],
		] as $body) {
			$this->assertSame(400, $this->controller('Bearer '.$token, $body)->report()->getStatus(), json_encode($body));
		}

		$this->assertSame([], $this->saved);
	}//end testAMalformedReportIsRefused()

	public function testAnEnvironmentThatIsNoLongerSelfHostedTakesNoReport(): void {
		$token                     = $this->issue();
		$this->environment['kind'] = 'platform';

		$this->assertSame(409, $this->controller('Bearer '.$token, ['nextcloudVersion' => '31.0.4', 'apps' => []])->report()->getStatus());
		$this->assertSame([], $this->saved);
	}//end testAnEnvironmentThatIsNoLongerSelfHostedTakesNoReport()

	public function testAReportThatCannotBeStoredAnswersAServerErrorWithoutItsCause(): void {
		$token           = $this->issue();
		$this->saveFails = true;

		$response = $this->controller('Bearer '.$token, ['nextcloudVersion' => '31.0.4', 'apps' => []])->report();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'The report could not be stored'], $response->getData());
	}//end testAReportThatCannotBeStoredAnswersAServerErrorWithoutItsCause()

	public function testOnlyStaffIssueATokenAndNotForAPlatformEnvironment(): void {
		$this->environment = ['kind' => 'self-hosted'];
		$this->assertSame(403, $this->controller('', [], 'henk', false)->issueToken(self::VELDHUIS)->getStatus());
		$this->assertSame(403, $this->controller('', [], null, true)->issueToken(self::VELDHUIS)->getStatus());

		$this->environment = ['kind' => 'platform'];
		$this->assertSame(404, $this->controller('', [], 'noor', true)->issueToken(self::VELDHUIS)->getStatus());
		$this->environment = [];
		$this->assertSame(404, $this->controller('', [], 'noor', true)->issueToken(self::VELDHUIS)->getStatus());
		$this->assertSame(404, $this->controller('', [], 'noor', true)->issueToken('not-a-uuid')->getStatus());
		$this->assertSame([], $this->config);
	}//end testOnlyStaffIssueATokenAndOnlyForSelfHosted()

	/**
	 * Design Q11: an AIO instance's back-up is unknown until a script on the box posts it.
	 */
	public function testAnInstancePostsItsBackupResult(): void {
		$this->environment = ['host' => 'cloud.conduction.nl', 'kind' => 'instance', 'status' => 'active', 'client' => 'c-cd'];
		$response          = $this->controller('', [], 'noor', true)->issueToken(self::VELDHUIS);
		$this->assertSame(201, $response->getStatus(), 'an instance gets a token too');
		$token = $response->getData()['token'];

		$body     = [
			'backup'           => ['startedAt' => '2026-12-12T02:00:00+01:00', 'finishedAt' => '2026-12-12T02:41:00+01:00', 'result' => 'succeeded', 'sizeBytes' => 418000000000, 'path' => '/mnt/backup'],
			'nextcloudVersion' => '99.0.0',
			'client'           => 'other',
		];
		$response = $this->controller('Bearer '.$token, $body)->report();

		$this->assertSame(200, $response->getStatus());
		$this->assertCount(2, $this->saved, 'one back-up run and the back-up check; the environment itself is not written');
		$this->assertSame(
			['environment' => self::VELDHUIS, 'client' => 'c-cd', 'kind' => 'daily', 'startedAt' => '2026-12-12T02:00:00+01:00', 'finishedAt' => '2026-12-12T02:41:00+01:00', 'result' => 'succeeded', 'sizeBytes' => 418000000000],
			$this->saved[0]
		);
		$this->assertSame(
			['environment' => self::VELDHUIS, 'client' => 'c-cd', 'service' => 'backup', 'state' => 'ok', 'checkedAt' => '2026-12-12T02:41:00+01:00', 'expectedIntervalMinutes' => 1440],
			$this->saved[1]
		);
		$this->assertSame(429, $this->controller('Bearer '.$token, $body)->report()->getStatus());
	}//end testAnInstancePostsItsBackupResult()

	public function testAnInstanceWithoutABackupIsRefused(): void {
		$this->environment = ['kind' => 'instance', 'client' => 'c-cd'];
		$token             = $this->controller('', [], 'noor', true)->issueToken(self::VELDHUIS)->getData()['token'];
		foreach ([
			['nextcloudVersion' => '31.0.4', 'apps' => []],
			['backup' => ['result' => 'succeeded']],
			['backup' => ['startedAt' => '2026-12-12T02:00:00+01:00', 'result' => 'maybe']],
			['backup' => ['startedAt' => '2999-01-01T02:00:00+01:00', 'result' => 'failed']],
			['backup' => ['startedAt' => '2026-12-12T02:00:00+01:00', 'finishedAt' => '2026-12-11T02:00:00+01:00', 'result' => 'failed']],
			['backup' => ['startedAt' => '2026-12-12T02:00:00+01:00', 'result' => 'failed', 'kind' => 'restore-test']],
			['backup' => ['startedAt' => '2026-12-12T02:00:00+01:00', 'result' => 'failed', 'sizeBytes' => '12']],
			['backup' => ['startedAt' => 'yesterday', 'result' => 'failed']],
		] as $body) {
			$this->assertSame(400, $this->controller('Bearer '.$token, $body)->report()->getStatus(), json_encode($body));
		}

		$this->assertSame([], $this->saved);
	}//end testAnInstanceWithoutABackupIsRefused()

	public function testAFailedBackupFailsTheCheckWithAStableId(): void {
		$this->environment = ['kind' => 'instance'];
		$token             = $this->controller('', [], 'noor', true)->issueToken(self::VELDHUIS)->getData()['token'];
		$this->controller('Bearer '.$token, ['backup' => ['startedAt' => '2026-12-12T02:00:00+01:00', 'result' => 'failed']])->report();

		$this->assertSame('failed', $this->saved[1]['state']);
		$this->assertSame('2026-12-12T02:00:00+01:00', $this->saved[1]['checkedAt']);
		$this->assertArrayNotHasKey('client', $this->saved[1]);
		$id = BackupReport::checkId(self::VELDHUIS);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id);
		$this->assertSame($id, BackupReport::checkId(strtoupper(self::VELDHUIS)));
		$this->assertNotSame($id, BackupReport::checkId('11111111-2222-3333-4444-555555555555'));
	}//end testAFailedBackupFailsTheCheckWithAStableId()

	public function testANewTokenReplacesTheOld(): void {
		$first  = $this->issue();
		$second = $this->issue();

		$this->assertSame(401, $this->controller('Bearer '.$first, ['nextcloudVersion' => '31.0.4', 'apps' => []])->report()->getStatus());
		$this->assertSame(200, $this->controller('Bearer '.$second, ['nextcloudVersion' => '31.0.4', 'apps' => []])->report()->getStatus());
	}//end testANewTokenReplacesTheOld()

	public function testCleanKeepsOnlyTheAllowedFields(): void {
		$clean = EnvironmentReportService::clean('31.0.4', [['id' => 'dossiq', 'version' => '0.4.2', 'enabled' => false, 'secret' => 'x'], ['id' => 'files', 'version' => '2.0.0']]);

		$this->assertSame(
			['nextcloudVersion' => '31.0.4', 'apps' => [['appId' => 'dossiq', 'installedVersion' => '0.4.2', 'enabled' => false], ['appId' => 'files', 'installedVersion' => '2.0.0', 'enabled' => true]]],
			$clean
		);

		$this->expectException(InvalidArgumentException::class);
		EnvironmentReportService::clean('31.0.4', ['a' => ['id' => 'x', 'version' => '1']]);
	}//end testCleanKeepsOnlyTheAllowedFields()

	public function testCleanKeepsTheLastEntryOfARepeatedApp(): void {
		$clean = EnvironmentReportService::clean('31.0.4', [['id' => 'files', 'version' => '1.0.0'], ['id' => 'files', 'version' => '2.0.0']]);

		$this->assertSame([['appId' => 'files', 'installedVersion' => '2.0.0', 'enabled' => true]], $clean['apps']);
	}//end testCleanKeepsTheLastEntryOfARepeatedApp()
}//end class
