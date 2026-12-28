<?php

/**
 * Tests for ordering a new environment.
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
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-001-staff-order-a-new-environment-in-stackiq
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Environment\ProvisioningRequestService;
use OCA\Stackiq\Service\Environment\ProvisioningSignals;
use OCA\Stackiq\Service\Environment\ProvisioningStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Ordering a new environment (REQ-EPR-001) and applying the status signals (REQ-EPR-003).
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-001-staff-order-a-new-environment-in-stackiq
 */
#[CoversClass(ProvisioningRequestService::class)]
#[UsesClass(ProvisioningStatus::class)]
#[UsesClass(ProvisioningSignals::class)]
class ProvisioningRequestServiceTest extends TestCase {

	private const CLIENT = '0b9a7c3e-1f2d-4e5a-8b6c-7d8e9f0a1b2c';

	private const REQUEST = '1c2d3e4f-5a6b-4c7d-8e9f-0a1b2c3d4e5f';

	/**
	 * Every saveObject() call: object, schema, uuid, rbac.
	 *
	 * @var list<array{object: array<string, mixed>, schema: string, uuid: string|null, rbac: bool}>
	 */
	private array $saved = [];

	/**
	 * Every searchObjects() query.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $queries = [];

	/**
	 * A stored object.
	 *
	 * @param array<string, mixed> $row  The object.
	 * @param string               $uuid The uuid.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(array $row, string $uuid='9f8e7d6c-5b4a-4c3d-8e2f-1a0b9c8d7e6f'): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($row);
		$entity->method('getUuid')->willReturn($uuid);
		return $entity;
	}

	/**
	 * A service over stored rows per schema.
	 *
	 * @param array<string, list<array<string, mixed>>> $stored The rows each search answers, by schema slug.
	 * @param array<string, mixed>|null                 $found  The request find() answers.
	 *
	 * @return ProvisioningRequestService
	 */
	private function service(array $stored=[], ?array $found=null): ProvisioningRequestService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturnCallback(
			function (array $query) use ($stored): array|int {
				$this->queries[] = $query;
				if (($stored['count'] ?? null) === true) {
					return 0;
				}

				$rows = ($stored[$query['@self']['schema']] ?? []);
				return array_map(fn (array $row): ObjectEntityInterface => $this->entity(row: $row), $rows);
			}
		);
		$objects->method('find')->willReturnCallback(
			fn (): ?ObjectEntityInterface => ($found === null ? null : $this->entity(row: $found, uuid: self::REQUEST))
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, $options, bool $_rbac) {
				$this->saved[] = ['object' => $object, 'schema' => $options->target->schema, 'uuid' => $options->uuid, 'rbac' => $_rbac];
				return $this->entity(row: $object, uuid: ($options->uuid ?? 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee'));
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new ProvisioningRequestService(container: $container, status: new ProvisioningStatus());
	}

	/**
	 * One reading.
	 *
	 * @param array<string, mixed> $signals The pr, argo and installed signals.
	 * @param DateTimeImmutable    $now     The time.
	 *
	 * @return ProvisioningSignals
	 */
	private function signals(array $signals, DateTimeImmutable $now): ProvisioningSignals {
		return new ProvisioningSignals(pr: (array) ($signals['pr'] ?? []), argo: ($signals['argo'] ?? null), installed: ($signals['installed'] ?? null), now: $now);
	}

	/**
	 * Noor's order for Zuiddrecht.
	 *
	 * @param array<string, mixed> $change Fields to change.
	 *
	 * @return array<string, mixed>
	 */
	private function order(array $change=[]): array {
		return array_merge(
			[
				'client'           => self::CLIENT,
				'organisationSlug' => 'zuiddrecht',
				'stage'            => 'accept',
				'host'             => 'zuiddrecht-accept.commonground.nu',
				'apps'             => [['appId' => 'openregister'], ['appId' => 'opencatalogi', 'version' => '1.4.0']],
				'size'             => 'm',
				'outgoingMail'     => true,
			],
			$change
		);
	}

	/**
	 * Scenario "Noor orders an accept environment for Zuiddrecht".
	 *
	 * @return void
	 */
	public function testAnOrderIsRecordedAsRequested(): void {
		$answer = $this->service()->order(order: $this->order(), now: new DateTimeImmutable('2026-12-23T09:00:00+00:00'));

		self::assertSame(201, $answer['status']);
		self::assertCount(1, $this->saved);
		$row = $this->saved[0]['object'];
		self::assertSame('provisioningRequest', $this->saved[0]['schema']);
		self::assertTrue($this->saved[0]['rbac']);
		self::assertSame('requested', $row['status']);
		self::assertSame(self::CLIENT, $row['client']);
		self::assertSame('m', $row['size']);
		self::assertSame([['appId' => 'openregister'], ['appId' => 'opencatalogi', 'version' => '1.4.0']], $row['apps']);
		self::assertSame('2026-12-23T09:00:00+00:00', $row['requestedAt']);
		self::assertSame('aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $answer['body']['id']);
	}

	/**
	 * Scenario "A taken hostname is refused": 422 and nothing is written.
	 *
	 * @return void
	 */
	public function testATakenHostnameIsRefused(): void {
		$service = $this->service(stored: ['clientEnvironment' => [['host' => 'zuiddrecht.conduction.cloud']]]);

		$answer = $service->order(order: $this->order(['host' => 'zuiddrecht.conduction.cloud']), now: new DateTimeImmutable());

		self::assertSame(422, $answer['status']);
		self::assertSame([], $this->saved);
		self::assertSame('zuiddrecht.conduction.cloud', $this->queries[0]['host']);
	}

	/**
	 * An address an environment answers on besides its main one is taken too.
	 *
	 * @return void
	 */
	public function testAnOtherAddressIsTaken(): void {
		$service = $this->service(stored: ['clientEnvironment' => [['host' => 'a.example.nl', 'otherHosts' => ['Zuiddrecht.Example.nl']]]]);

		self::assertTrue($service->hostTaken(host: 'zuiddrecht.example.nl'));
	}

	/**
	 * An open order holds its address; a failed one frees it.
	 *
	 * @return void
	 */
	public function testAnOpenOrderHoldsItsAddressAndAFailedOneFreesIt(): void {
		$open   = $this->service(stored: ['provisioningRequest' => [['host' => 'x.example.nl', 'status' => 'pr-open']]]);
		$failed = $this->service(stored: ['provisioningRequest' => [['host' => 'x.example.nl', 'status' => 'failed']]]);

		self::assertTrue($open->hostTaken(host: 'x.example.nl'));
		self::assertFalse($failed->hostTaken(host: 'x.example.nl'));
	}

	/**
	 * A search that returns another address does not count.
	 *
	 * @return void
	 */
	public function testOnlyTheSameAddressCounts(): void {
		$service = $this->service(stored: ['clientEnvironment' => [['host' => 'other.example.nl']]]);

		self::assertFalse($service->hostTaken(host: 'x.example.nl'));
	}

	/**
	 * Malformed orders are refused with 400 and nothing is written.
	 *
	 * @return void
	 */
	public function testMalformedOrdersAreRefused(): void {
		$bad = [
			['client' => 'not-a-uuid'],
			['organisationSlug' => 'Zuid Drecht'],
			['stage' => 'test'],
			['host' => 'not a host'],
			['apps' => []],
			['apps' => [['appId' => 'Bad App']]],
			['apps' => [['appId' => 'openregister', 'version' => 'latest!']]],
			['size' => 'xl'],
			['contact' => 'nobody'],
		];
		$service = $this->service();
		foreach ($bad as $change) {
			$answer = $service->order(order: $this->order($change), now: new DateTimeImmutable());
			self::assertSame(400, $answer['status'], json_encode($change));
		}

		self::assertSame([], $this->saved);
	}

	/**
	 * The address is lower-cased and trimmed, a repeated app kept once, and an empty size left out.
	 *
	 * @return void
	 */
	public function testAnOrderIsNormalised(): void {
		$order = $this->order(['host' => ' Zuiddrecht-Accept.CommonGround.nu ', 'apps' => [['appId' => 'dossiq'], ['appId' => 'dossiq']], 'size' => '', 'outgoingMail' => 'yes']);

		$this->service()->order(order: $order, now: new DateTimeImmutable());

		$row = $this->saved[0]['object'];
		self::assertSame('zuiddrecht-accept.commonground.nu', $row['host']);
		self::assertSame([['appId' => 'dossiq']], $row['apps']);
		self::assertArrayNotHasKey('size', $row);
		self::assertFalse($row['outgoingMail']);
	}

	/**
	 * Scenario "The environment becomes ready": the request is ready and the environment recorded as active.
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 *
	 * @return void
	 */
	public function testAReadyRequestRecordsTheEnvironmentAsActive(): void {
		$service = $this->service(found: ['status' => 'syncing', 'host' => 'zuiddrecht-accept.commonground.nu', 'client' => self::CLIENT, 'approvedAt' => '2026-12-23T11:30:00+00:00']);

		$patch = $service->advance(
			uuid: self::REQUEST,
			signals: $this->signals(signals: ['argo' => ['health' => 'Healthy', 'sync' => 'Synced'], 'installed' => true], now: new DateTimeImmutable('2026-12-23T12:00:00+00:00')));

		self::assertSame('ready', $patch['status']);
		self::assertCount(2, $this->saved);
		self::assertSame('clientEnvironment', $this->saved[0]['schema']);
		self::assertSame('active', $this->saved[0]['object']['status']);
		self::assertSame('zuiddrecht-accept.commonground.nu', $this->saved[0]['object']['host']);
		self::assertSame(self::CLIENT, $this->saved[0]['object']['client']);
		self::assertSame('provisioningRequest', $this->saved[1]['schema']);
		self::assertSame(self::REQUEST, $this->saved[1]['uuid']);
		self::assertSame('ready', $this->saved[1]['object']['status']);
		self::assertSame($patch['environment'], $this->saved[1]['object']['environment']);
	}

	/**
	 * Scenario "A closed PR fails the request", stored with its reason.
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 *
	 * @return void
	 */
	public function testAClosedPullRequestIsStoredAsFailed(): void {
		$service = $this->service(found: ['status' => 'pr-open', 'pullRequest' => 812, 'host' => 'x.example.nl', 'client' => self::CLIENT]);

		$service->advance(uuid: self::REQUEST, signals: $this->signals(signals: ['pr' => ['state' => 'closed', 'number' => 812]], now: new DateTimeImmutable()));

		self::assertCount(1, $this->saved);
		self::assertSame('failed', $this->saved[0]['object']['status']);
		self::assertSame('pull request closed', $this->saved[0]['object']['reason']);
	}

	/**
	 * Nothing changed means nothing is written; an unknown request answers null.
	 *
	 * @return void
	 */
	public function testNoChangeWritesNothingAndAnUnknownRequestIsNull(): void {
		$service = $this->service(found: ['status' => 'pr-open', 'pullRequest' => 812]);
		self::assertSame([], $service->advance(uuid: self::REQUEST, signals: $this->signals(signals: ['pr' => ['state' => 'open', 'number' => 812]], now: new DateTimeImmutable())));
		self::assertSame([], $this->saved);

		self::assertNull($this->service()->advance(uuid: self::REQUEST, signals: $this->signals(signals: [], now: new DateTimeImmutable())));
		self::assertNull($this->service(found: ['status' => 'requested'])->advance(uuid: 'nope', signals: $this->signals(signals: [], now: new DateTimeImmutable())));
	}

	/**
	 * A search that answers a count, not rows, finds nothing.
	 *
	 * @return void
	 */
	public function testASearchAnsweringACountFindsNothing(): void {
		self::assertFalse($this->service(stored: ['count' => true])->hostTaken(host: 'x.example.nl'));
	}

	/**
	 * A ready request that already names its environment updates that environment.
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 *
	 * @return void
	 */
	public function testAReadyRequestUpdatesTheEnvironmentItNames(): void {
		$env     = '2d3e4f5a-6b7c-4d8e-9f0a-1b2c3d4e5f6a';
		$service = $this->service(found: ['status' => 'syncing', 'host' => 'x.example.nl', 'client' => self::CLIENT, 'environment' => $env]);

		$service->advance(
			uuid: self::REQUEST,
			signals: $this->signals(signals: ['argo' => ['health' => 'Healthy', 'sync' => 'Synced'], 'installed' => true], now: new DateTimeImmutable())
		);

		self::assertSame($env, $this->saved[0]['uuid']);
		self::assertSame($env, $this->saved[1]['object']['environment']);
	}
}
