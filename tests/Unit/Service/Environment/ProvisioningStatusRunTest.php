<?php

/**
 * Tests for the provisioning status run: probe status.php and advance each waiting request.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Environment\ProbeAddressGuard;
use OCA\Stackiq\Service\Environment\ProvisioningRequestService;
use OCA\Stackiq\Service\Environment\ProvisioningSignals;
use OCA\Stackiq\Service\Environment\ProvisioningStatus;
use OCA\Stackiq\Service\Environment\ProvisioningStatusRun;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * One pass of the provisioning status job.
 */
#[CoversClass(ProvisioningStatusRun::class)]
#[UsesClass(ProbeAddressGuard::class)]
#[UsesClass(ProvisioningSignals::class)]
#[UsesClass(ProvisioningStatus::class)]
class ProvisioningStatusRunTest extends TestCase {

	private const NOW = '2026-12-26T12:00:00+00:00';

	/**
	 * The URLs the HTTP client was asked for.
	 *
	 * @var list<string>
	 */
	private array $fetched = [];

	/**
	 * Every searchObjects() query.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $queries = [];

	/**
	 * A run over the given waiting requests, with status.php answering $answer (status code and body) or throwing.
	 *
	 * @param ProvisioningRequestService       $requests The request service.
	 * @param array<string, array<string, mixed>>|int $stored The stored requests by uuid, or a count the search answers.
	 * @param array{0: int, 1: string}|null    $answer   What status.php answers; null makes the call throw.
	 * @param LoggerInterface|null             $logger   The logger.
	 *
	 * @return ProvisioningStatusRun
	 */
	private function statusRun(ProvisioningRequestService $requests, ?array $answer=[200, '{"installed":true}'], ?LoggerInterface $logger=null, array|int|\Closure $stored=[]): ProvisioningStatusRun {
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(
			function (string $url) use ($answer): IResponse {
				$this->fetched[] = $url;
				if ($answer === null) {
					throw new RuntimeException('connection refused');
				}

				$response = $this->createMock(IResponse::class);
				$response->method('getStatusCode')->willReturn($answer[0]);
				$response->method('getBody')->willReturn($answer[1]);
				return $response;
			}
		);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		$guard = new ProbeAddressGuard(resolver: static fn (string $host): array => ($host === 'intern.example.nl' ? ['10.0.0.9'] : ['145.131.10.20']));

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturnCallback(
			function (array $query) use ($stored): array|int {
				$this->queries[] = $query;
				if ($stored instanceof \Closure) {
					return $stored($query);
				}

				if (is_int($stored) === true) {
					return $stored;
				}

				$entities = [];
				foreach ($stored as $uuid => $row) {
					$entity = $this->createMock(ObjectEntityInterface::class);
					$entity->method('getObject')->willReturn($row);
					$entity->method('getUuid')->willReturn($uuid);
					$entities[] = $entity;
				}

				return $entities;
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new ProvisioningStatusRun(
			container: $container,
			requests: $requests,
			clientService: $clients,
			guard: $guard,
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}

	/**
	 * Scenario "The environment becomes ready": a syncing request with a live Argo reading is probed, and installed true is passed on.
	 *
	 * @return void
	 */
	public function testASyncingRequestIsProbedAndAdvanced(): void {
		$request  = ['status' => 'syncing', 'host' => 'zuiddrecht-accept.commonground.nu', 'signals' => ['argo' => ['health' => 'Healthy', 'sync' => 'Synced']]];
		$requests = $this->createMock(ProvisioningRequestService::class);
		$stored   = ['req-1' => $request];
		$requests->expects($this->once())->method('advance')->with(
			'req-1',
			$this->callback(static fn (ProvisioningSignals $signals): bool => $signals->isLive() === true && $signals->stamp() === self::NOW)
		)->willReturn(['status' => 'ready']);

		$moved = $this->statusRun(requests: $requests, stored: $stored)->run(now: new DateTimeImmutable(self::NOW));

		$this->assertSame(['req-1' => ['status' => 'ready']], $moved);
		$this->assertSame(['https://zuiddrecht-accept.commonground.nu/status.php'], $this->fetched);
	}

	/**
	 * Before the pull request is merged the environment cannot answer, so status.php is not asked and nothing that did not move is listed.
	 *
	 * @return void
	 */
	public function testARequestBeforeApprovalIsNotProbed(): void {
		$requests = $this->createMock(ProvisioningRequestService::class);
		$stored   = ['req-1' => ['status' => 'pr-open', 'host' => 'a.example.nl', 'signals' => ['pr' => ['state' => 'open']]]];
		$requests->expects($this->once())->method('advance')->with(
			'req-1',
			$this->callback(static fn (ProvisioningSignals $signals): bool => $signals->installed === null)
		)->willReturn([]);

		$this->assertSame([], $this->statusRun(requests: $requests, stored: $stored)->run(now: new DateTimeImmutable(self::NOW)));
		$this->assertSame([], $this->fetched);
	}

	/**
	 * What status.php answers: installed true, installed false, another status code, an error, a private address.
	 *
	 * @return void
	 */
	public function testInstalledReadsStatusPhp(): void {
		$requests = $this->createMock(ProvisioningRequestService::class);

		$this->assertTrue($this->statusRun(requests: $requests)->installed(host: 'a.example.nl'));
		$this->assertFalse($this->statusRun(requests: $requests, answer: [200, '{"installed":false}'])->installed(host: 'a.example.nl'));
		$this->assertFalse($this->statusRun(requests: $requests, answer: [503, ''])->installed(host: 'a.example.nl'));
		$this->assertFalse($this->statusRun(requests: $requests, answer: [200, 'not json'])->installed(host: 'a.example.nl'));
		$this->assertNull($this->statusRun(requests: $requests, answer: null)->installed(host: 'a.example.nl'));

		$this->fetched = [];
		$this->assertNull($this->statusRun(requests: $requests)->installed(host: 'intern.example.nl'));
		$this->assertNull($this->statusRun(requests: $requests)->installed(host: ''));
		$this->assertSame([], $this->fetched, 'a private or empty address is never called');
	}

	/**
	 * A request that cannot be moved is logged and the others still move.
	 *
	 * @return void
	 */
	public function testAFailingRequestIsLoggedAndTheNextStillMoves(): void {
		$requests = $this->createMock(ProvisioningRequestService::class);
		$stored   = [
			'req-1' => ['status' => 'pr-open', 'signals' => ['pr' => ['state' => 'closed']]],
			'req-2' => ['status' => 'pr-open', 'signals' => ['pr' => ['state' => 'merged']]],
		];
		$requests->method('advance')->willReturnCallback(
			static function (string $uuid): array {
				if ($uuid === 'req-1') {
					throw new RuntimeException('save refused');
				}

				return ['status' => 'approved'];
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('req-1: save refused'));

		$moved = $this->statusRun(requests: $requests, logger: $logger, stored: $stored)->run(now: new DateTimeImmutable(self::NOW));

		$this->assertSame(['req-2' => ['status' => 'approved']], $moved);
	}

	/**
	 * Only requests that can still move and carry a stored portal reading are looked at.
	 *
	 * @return void
	 */
	public function testWaitingListsOpenRequestsWithAReading(): void {
		$reading = ['pr' => ['state' => 'open', 'number' => 812]];
		$stored  = [
			'req-a' => ['host' => 'a.example.nl', 'status' => 'pr-open', 'signals' => $reading],
			'req-b' => ['host' => 'b.example.nl', 'status' => 'requested'],
			'req-c' => ['host' => 'c.example.nl', 'status' => 'ready', 'signals' => $reading],
			'req-d' => ['host' => 'd.example.nl', 'status' => 'failed', 'signals' => $reading],
		];

		$waiting = $this->statusRun(requests: $this->createMock(ProvisioningRequestService::class), stored: $stored)->waiting();

		$this->assertSame(['req-a'], array_keys($waiting));
		$this->assertSame('provisioningRequest', $this->queries[0]['@self']['schema']);
		$this->assertSame([], $this->statusRun(requests: $this->createMock(ProvisioningRequestService::class), stored: 0)->waiting());
	}

	/**
	 * Scenario "Many open requests all move": the run asks for open requests only and reads page after page until one is short.
	 *
	 * @return void
	 */
	public function testWaitingReadsEveryPageOfOpenRequests(): void {
		$reading = ['pr' => ['state' => 'open', 'number' => 812]];
		$entity  = function (string $uuid) use ($reading): ObjectEntityInterface {
			$entity = $this->createStub(ObjectEntityInterface::class);
			$entity->method('getObject')->willReturn(['host' => $uuid.'.example.nl', 'status' => 'pr-open', 'signals' => $reading]);
			$entity->method('getUuid')->willReturn($uuid);
			return $entity;
		};
		$pages   = static fn (array $query): array => ($query['_page'] === 1 ? array_map($entity, array_map(static fn (int $n): string => 'req-'.$n, range(1, 500))) : [$entity('req-last')]);

		$waiting = $this->statusRun(requests: $this->createMock(ProvisioningRequestService::class), stored: $pages)->waiting();

		$this->assertCount(501, $waiting);
		$this->assertArrayHasKey('req-last', $waiting);
		$this->assertSame([1, 2], array_column($this->queries, '_page'));
		$this->assertSame(['requested', 'pr-open', 'approved', 'syncing'], $this->queries[0]['status']);
	}//end testWaitingReadsEveryPageOfOpenRequests()

	/**
	 * A stored reading becomes the pull request, Argo and probe signals, and a numeric text becomes a number.
	 *
	 * @return void
	 */
	public function testAStoredReadingIsReadBack(): void {
		$request = ['signals' => ['pr' => ['state' => 'merged', 'number' => '812'], 'argo' => ['health' => 'Healthy', 'sync' => 'Synced']]];

		$reading = $this->statusRun(requests: $this->createMock(ProvisioningRequestService::class))->reading(request: $request);
		$signals = new ProvisioningSignals(...$reading, installed: true, now: new DateTimeImmutable(self::NOW));

		$this->assertSame('merged', $signals->prState());
		$this->assertSame(['pullRequest' => 812], $signals->prNumber());
		$this->assertTrue($signals->isLive());
		$this->assertSame(self::NOW, $signals->stamp());
	}

	/**
	 * Empty fields are no signal: Argo without health or sync does not have the application, and a request without a reading does not move.
	 *
	 * @return void
	 */
	public function testEmptyFieldsAreNoSignal(): void {
		$run     = $this->statusRun(requests: $this->createMock(ProvisioningRequestService::class));
		$reading = $run->reading(request: ['signals' => ['pr' => ['state' => '', 'number' => ''], 'argo' => ['health' => '', 'sync' => null]]]);
		$signals = new ProvisioningSignals(...$reading, installed: null, now: new DateTimeImmutable());

		$this->assertSame('', $signals->prState());
		$this->assertSame([], $signals->prNumber());
		$this->assertFalse($signals->argoKnows());

		$request = ['status' => 'pr-open', 'pullRequest' => 812];
		$this->assertSame(['pr' => [], 'argo' => null], $run->reading(request: $request));
		$this->assertSame([], (new ProvisioningStatus())->decide(request: $request, signals: new ProvisioningSignals(...$run->reading(request: $request), installed: null, now: new DateTimeImmutable())));
	}
}//end class
