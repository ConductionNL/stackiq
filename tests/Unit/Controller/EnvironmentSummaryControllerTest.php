<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use DateTimeImmutable;
use OCA\Stackiq\Controller\EnvironmentSummaryController;
use OCA\Stackiq\Service\Environment\EnvironmentStaffGroups;
use OCA\Stackiq\Service\Environment\EnvironmentSummaryService;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
 */
class EnvironmentSummaryControllerTest extends TestCase {

	private function controller(?string $uid, bool $admin, array $staffGroups, array $memberOf, EnvironmentSummaryService $summary): EnvironmentSummaryController {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);
		$groups->method('isInGroup')->willReturnCallback(static fn (string $u, string $g): bool => in_array($g, $memberOf, true));
		$staff = $this->createMock(EnvironmentStaffGroups::class);
		$staff->method('groups')->willReturn($staffGroups);

		return new EnvironmentSummaryController(
			$this->createMock(IRequest::class),
			$session,
			$groups,
			$staff,
			$summary,
			$this->createMock(LoggerInterface::class)
		);
	}//end controller()

	/**
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-c-only-staff-read-the-summary
	 */
	public function testAUserOutsideTheStaffGroupsIsRefusedBeforeAnyRead(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$summary = new EnvironmentSummaryService($container);

		$response = $this->controller('henk', false, ['beheer'], ['medewerkers'], $summary)->summary();

		$this->assertSame(403, $response->getStatus());
	}//end testAUserOutsideTheStaffGroupsIsRefusedBeforeAnyRead()

	public function testNoStaffGroupsMeansAdministratorsOnly(): void {
		$summary = $this->createMock(EnvironmentSummaryService::class);
		$summary->expects($this->never())->method('summary');

		$this->assertSame(403, $this->controller('henk', false, [], ['beheer'], $summary)->summary()->getStatus());
	}//end testNoStaffGroupsMeansAdministratorsOnly()

	public function testWithoutASessionIsRefused(): void {
		$summary = $this->createMock(EnvironmentSummaryService::class);
		$summary->expects($this->never())->method('summary');

		$this->assertSame(403, $this->controller(null, false, ['beheer'], [], $summary)->summary()->getStatus());
	}//end testWithoutASessionIsRefused()

	public function testStaffMemberReadsTheSummary(): void {
		$summary = $this->createMock(EnvironmentSummaryService::class);
		$summary->expects($this->once())->method('summary')->willReturn(['environments' => ['total' => 31, 'byKind' => []]]);

		$response = $this->controller('noor', false, ['beheer'], ['beheer'], $summary)->summary();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(31, $response->getData()['environments']['total']);
	}//end testStaffMemberReadsTheSummary()

	public function testAdministratorReadsTheSummary(): void {
		$summary = $this->createMock(EnvironmentSummaryService::class);
		$summary->method('summary')->willReturn([]);

		$this->assertSame(200, $this->controller('admin', true, [], [], $summary)->summary()->getStatus());
	}//end testAdministratorReadsTheSummary()

	public function testAFailingReadAnswers500(): void {
		$summary = $this->createMock(EnvironmentSummaryService::class);
		$summary->method('summary')->willThrowException(new \RuntimeException('down'));

		$this->assertSame(500, $this->controller('noor', false, ['beheer'], ['beheer'], $summary)->summary()->getStatus());
	}//end testAFailingReadAnswers500()

	/**
	 * Noor's dashboard: 31 active hosted environments, 12 planned for 2026.12, a self-hosted one
	 * outside both counts; Dossiq installed on Zuiddrecht's environment on Friday and a window
	 * there on Friday 14:00.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-b-the-summary-lists-installations-clients-and-upcoming-windows
	 */
	public function testNoorsDashboardReadsTheSummary(): void {
		$now          = new DateTimeImmutable('2026-12-16T09:00:00+01:00');
		$environments = [];
		$days         = [];
		for ($i = 1; $i <= 31; $i++) {
			$environments[] = ['id' => 'env-'.$i, 'kind' => 'instance', 'status' => 'active', 'host' => 'c'.$i.'.conduction.cloud', 'lastReportedAt' => '2026-12-16T08:30:00+01:00'];
		}

		$environments[0] = [
			'id' => 'env-1', 'kind' => 'instance', 'status' => 'active', 'host' => 'zuiddrecht.conduction.cloud',
			'client' => 'c-zd', 'clientName' => 'Gemeente Zuiddrecht', 'usersTotal' => 420, 'lastReportedAt' => '2026-12-16T05:00:00+01:00',
			'apps' => [['appId' => 'dossiq', 'enabled' => true], ['appId' => 'pipelinq', 'enabled' => true], ['appId' => 'old', 'enabled' => false]],
		];
		$environments[] = ['id' => 'self', 'kind' => 'self-hosted', 'status' => 'active', 'client' => 'c-vh', 'clientName' => 'Veldhuis', 'host' => 'cloud.veldhuis.nl', 'usersTotal' => 12];
		$environments[] = ['id' => 'new', 'kind' => 'platform', 'status' => 'planned'];

		// env-1: one day with 60 minutes down, env-2: one full day up. The rest have no record.
		$days['env-1'] = [['date' => '2026-12-14', 'uptimePercent' => 95.83, 'downMinutes' => 60]];
		$days['env-2'] = [['date' => '2026-12-15', 'uptimePercent' => 100, 'downMinutes' => 0], ['date' => '2026-10-01', 'uptimePercent' => 0, 'downMinutes' => 1440]];

		$windows = [];
		for ($i = 1; $i <= 12; $i++) {
			$windows[] = ['id' => 'w-'.$i, 'environment' => 'env-'.$i, 'release' => '2026.12', 'status' => 'planned', 'startsAt' => '2026-12-28T20:00:00+01:00'];
		}

		$windows[0]  = ['id' => 'w-1', 'title' => 'Installatie Dossiq', 'environment' => 'env-1', 'release' => '2026.12', 'status' => 'planned', 'startsAt' => '2026-12-18T14:00:00+01:00', 'endsAt' => '2026-12-18T15:00:00+01:00'];
		$windows[]   = ['id' => 'old', 'environment' => 'env-20', 'release' => '2026.11', 'status' => 'completed', 'startsAt' => '2026-11-20T20:00:00+01:00'];
		$windows[]   = ['id' => 'mod', 'module' => 'm', 'status' => 'planned', 'startsAt' => '2026-12-17T10:00:00+01:00'];

		$events = [
			['type' => 'app-installed', 'appId' => 'dossiq', 'environment' => 'env-1', 'occurredAt' => '2026-12-11T10:00:00+01:00'],
			['type' => 'app-installed', 'appId' => 'pipelinq', 'environment' => 'env-3', 'occurredAt' => '2026-12-16T08:00:00+01:00'],
			['type' => 'app-installed', 'appId' => 'pipelinq', 'environment' => 'env-4', 'occurredAt' => '2026-12-16T08:30:00+01:00'],
			['type' => 'app-installed', 'appId' => 'x', 'environment' => 'env-5', 'occurredAt' => '2026-12-01T08:30:00+01:00'],
			// Not counted: another event type, and installs without a readable time.
			['type' => 'app-removed', 'appId' => 'pipelinq', 'environment' => 'env-6', 'occurredAt' => '2026-12-16T09:00:00+01:00'],
			['type' => 'app-installed', 'appId' => 'pipelinq', 'environment' => 'env-7'],
			['type' => 'app-installed', 'appId' => 'pipelinq', 'environment' => 'env-8', 'occurredAt' => 'yesterday-ish'],
		];

		$summary = EnvironmentSummaryService::compose(environments: $environments, days: $days, windows: $windows, events: $events, now: $now);

		$this->assertSame(['total' => 32, 'byKind' => ['instance' => 31, 'self-hosted' => 1]], $summary['environments']);
		$this->assertSame([['release' => '2026.12', 'planned' => 12, 'total' => 31]], $summary['releasePlan']);

		$uptime = $summary['uptime30d'];
		$this->assertSame('2026-11-16', $uptime['from']);
		$this->assertSame('2026-12-15', $uptime['to']);
		$this->assertSame(31, $uptime['environments']);
		$this->assertSame(2, $uptime['counted']);
		$this->assertSame(1, $uptime['stale']);
		$this->assertSame(60, $uptime['downMinutes']);
		$this->assertSame(97.92, $uptime['uptimePercent']);

		$installs = $summary['installsPerDay'];
		$this->assertCount(7, $installs['days']);
		$this->assertSame(['date' => '2026-12-10', 'count' => 0], $installs['days'][0]);
		$this->assertSame(['date' => '2026-12-11', 'count' => 1], $installs['days'][1]);
		$this->assertSame(['date' => '2026-12-16', 'count' => 2], $installs['days'][6]);
		$this->assertSame(3, $installs['total']);
		// The first app seen (dossiq) is not the most installed: pipelinq has two.
		$this->assertSame('pipelinq', $installs['topApp']);

		$this->assertCount(1, $summary['upcomingWindows']);
		$this->assertSame('w-1', $summary['upcomingWindows'][0]['id']);
		$this->assertSame('zuiddrecht.conduction.cloud', $summary['upcomingWindows'][0]['host']);
		$this->assertSame('Gemeente Zuiddrecht', $summary['upcomingWindows'][0]['clientName']);

		$this->assertCount(2, $summary['clients']);
		[$zuiddrecht, $veldhuis] = [$summary['clients'][0], $summary['clients'][1]];
		$this->assertSame('Veldhuis', $veldhuis['clientName']);
		$this->assertNull($veldhuis['nextWindow']);
		$this->assertSame('Gemeente Zuiddrecht', $zuiddrecht['clientName']);
		$this->assertSame(['zuiddrecht.conduction.cloud'], $zuiddrecht['environments']);
		$this->assertSame(['dossiq', 'pipelinq'], $zuiddrecht['apps']);
		$this->assertSame(420, $zuiddrecht['usersTotal']);
		$this->assertSame('w-1', $zuiddrecht['nextWindow']['id']);
	}//end testNoorsDashboardReadsTheSummary()

	/**
	 * A client with two environments: users add up, apps and hosts merge without duplicates and a
	 * disabled app stays out.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-b-the-summary-lists-installations-clients-and-upcoming-windows
	 */
	public function testAClientWithTwoEnvironmentsAddsUpUsersAndMergesApps(): void {
		$now          = new DateTimeImmutable('2026-12-16T09:00:00+01:00');
		$environments = [
			['id' => 'e1', 'kind' => 'instance', 'status' => 'active', 'host' => 'a.example.nl', 'client' => 'c1', 'clientName' => 'Gemeente A', 'usersTotal' => 100, 'apps' => [['appId' => 'dossiq', 'enabled' => true], ['appId' => 'off', 'enabled' => false]]],
			['id' => 'e2', 'kind' => 'instance', 'status' => 'active', 'host' => 'b.example.nl', 'client' => 'c1', 'usersTotal' => 25, 'apps' => [['appId' => 'dossiq'], ['appId' => 'pipelinq']]],
		];

		$summary = EnvironmentSummaryService::compose(environments: $environments, days: [], windows: [], events: [], now: $now);

		$this->assertCount(1, $summary['clients']);
		$client = $summary['clients'][0];
		$this->assertSame('Gemeente A', $client['clientName']);
		$this->assertSame(125, $client['usersTotal']);
		$this->assertSame(['a.example.nl', 'b.example.nl'], $client['environments']);
		$this->assertSame(['dossiq', 'pipelinq'], $client['apps']);
	}//end testAClientWithTwoEnvironmentsAddsUpUsersAndMergesApps()

	public function testAnEmptyCountPerKindIsAnObject(): void {
		$summary = $this->createMock(EnvironmentSummaryService::class);
		$summary->method('summary')->willReturn(['environments' => ['total' => 0, 'byKind' => []]]);

		$response = $this->controller('admin', true, [], [], $summary)->summary();

		$this->assertSame('{"environments":{"total":0,"byKind":{}}}', $response->render());
	}//end testAnEmptyCountPerKindIsAnObject()

	/**
	 * "Omgevingen met storing": an active environment with a failed check counts, a paused probe never does.
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 *
	 * @return void
	 */
	public function testTheSummaryCountsOutagesAndNeverAPausedProbe(): void {
		$environments = [
			['id' => 'env-down', 'status' => 'active', 'kind' => 'instance', 'probe' => ['url' => 'https://a.example/status.php']],
			['id' => 'env-paused', 'status' => 'active', 'kind' => 'website', 'probe' => ['url' => 'https://b.example/', 'paused' => true]],
			['id' => 'env-ok', 'status' => 'active', 'kind' => 'instance'],
			['id' => 'env-ok-too', 'status' => 'active', 'kind' => 'instance', 'probe' => ['url' => 'https://c.example/', 'paused' => false]],
			['id' => 'env-ok-three', 'status' => 'active', 'kind' => 'instance'],
			['id' => 'env-by-uuid', 'uuid' => 'uuid-9', 'status' => 'active', 'kind' => 'instance'],
			['id' => 'env-retired', 'status' => 'retired', 'kind' => 'instance'],
		];
		$checks       = [
			['environment' => 'env-down', 'service' => 'workplace', 'state' => 'failed'],
			['environment' => 'env-down', 'service' => 'mail', 'state' => 'failed'],
			['environment' => 'env-paused', 'service' => 'workplace', 'state' => 'failed'],
			['environment' => 'env-ok', 'service' => 'workplace', 'state' => 'ok'],
			['environment' => 'env-ok-too', 'service' => 'workplace', 'state' => 'ok'],
			['environment' => 'env-ok-three', 'service' => 'workplace', 'state' => 'ok'],
			['environment' => 'uuid-9', 'service' => 'workplace', 'state' => 'failed'],
			['environment' => 'env-retired', 'service' => 'workplace', 'state' => 'failed'],
		];

		$summary = EnvironmentSummaryService::withOutages(summary: EnvironmentSummaryService::compose(environments: $environments, days: [], windows: [], events: [], now: new DateTimeImmutable('2026-12-18T12:00:00+01:00')), environments: $environments, checks: $checks);

		// A check may name the environment by its uuid instead of its id.
		$this->assertSame(['failing' => 2, 'paused' => 1], $summary['outages']);
		$this->assertSame(['failing' => 0, 'paused' => 0], EnvironmentSummaryService::withOutages(summary: [], environments: [], checks: [])['outages']);
	}//end testTheSummaryCountsOutagesAndNeverAPausedProbe()
}//end class
