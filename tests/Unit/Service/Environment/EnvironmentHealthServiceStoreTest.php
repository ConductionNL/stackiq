<?php

/**
 * Unit tests for EnvironmentHealthService::health() against the object store.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Environment\EnvironmentHealthService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests the health page read for one environment: checks, availability and back-ups from the store.
 */
#[CoversClass(\OCA\Stackiq\Service\Environment\EnvironmentHealthService::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchSelection::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchRows::class)]
class EnvironmentHealthServiceStoreTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objectService;

	/**
	 * What the store answers per schema slug.
	 *
	 * @var array<string, mixed>
	 */
	private array $bySchema = [];

	/**
	 * The service over a store double.
	 *
	 * @return EnvironmentHealthService The service.
	 */
	private function service(): EnvironmentHealthService {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('searchObjectsBySlug')->willReturnCallback(
			fn (string $registerSlug, string $schemaSlug): array|int => ($this->bySchema[$schemaSlug] ?? [])
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objectService);
		return new EnvironmentHealthService(container: $container);
	}//end service()

	/**
	 * A stored entity double.
	 *
	 * @param array<string, mixed> $data The data.
	 * @param string               $uuid The uuid.
	 *
	 * @return ObjectEntityInterface The entity.
	 */
	private function entity(array $data, string $uuid): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($data);
		$entity->method('getUuid')->willReturn($uuid);
		return $entity;
	}//end entity()

	/**
	 * The health of a found environment carries its checks, the availability period and the newest back-ups.
	 *
	 * @return void
	 */
	public function testHealthOfAFoundEnvironment(): void {
		$service = $this->service();
		$this->objectService->method('find')->willReturn($this->entity(['name' => 'prod', 'backupRetentionDays' => 30], 'env-1'));
		$this->bySchema['environmentCheck'] = ['results' => [
			$this->entity(['service' => 'workplace', 'state' => 'ok', 'checkedAt' => '2026-12-17T08:00:00Z'], 'check-1'),
			'junk',
		]];
		$this->bySchema['availabilityDay']  = [['date' => '2026-12-16', 'uptimePercent' => 100.0, 'downMinutes' => 0]];
		$this->bySchema['backupRun']        = 2;

		$health = $service->health(environment: 'env-1', days: 7, now: new DateTimeImmutable('2026-12-17T09:00:00Z'));

		$this->assertSame('env-1', $health['environment']);
		$this->assertCount(1, $health['checks']);
		$this->assertArrayHasKey('availability', $health);
		$this->assertNull($health['backups']['last']);
		$this->assertNull($health['backups']['lastRestoreTest']);
	}//end testHealthOfAFoundEnvironment()

	/**
	 * The back-up policy is returned as recorded, the five values and nothing else (REQ-EHB-005).
	 *
	 * @return void
	 */
	public function testTheBackupPolicyIsReturnedAsRecorded(): void {
		$service = $this->service();
		$this->objectService->method('find')->willReturn($this->entity(data: [
			'name'               => 'Zuiddrecht',
			'backupSchedule'     => 'daily',
			'backupRetention'    => 30,
			'backupLocation'     => 'second data centre, NL',
			'backupEncrypted'    => true,
			'restoreTargetHours' => 4,
		], uuid: 'env-1'));
		$this->bySchema['environmentCheck'] = [];
		$this->bySchema['availabilityDay']  = [];
		$this->bySchema['backupRun']        = [];

		$health = $service->health(environment: 'env-1', days: 30, now: new DateTimeImmutable('2026-12-17T09:00:00Z'));

		$this->assertSame(
			expected: [
				'backupSchedule'     => 'daily',
				'backupRetention'    => 30,
				'backupLocation'     => 'second data centre, NL',
				'backupEncrypted'    => true,
				'restoreTargetHours' => 4,
			],
			actual: $health['backups']['policy']
		);
	}//end testTheBackupPolicyIsReturnedAsRecorded()

	/**
	 * An unknown or unreadable environment has no health.
	 *
	 * @return void
	 */
	public function testNoHealthWithoutTheEnvironment(): void {
		$service = $this->service();
		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			null,
			$this->throwException(new \RuntimeException('not allowed'))
		);
		$now = new DateTimeImmutable('2026-12-17T09:00:00Z');

		$this->assertNull($service->health(environment: 'env-x', days: 30, now: $now));
		$this->assertNull($service->health(environment: 'env-y', days: 30, now: $now));
	}//end testNoHealthWithoutTheEnvironment()

	/**
	 * Run times that are empty or unreadable count as no time.
	 *
	 * @return void
	 */
	public function testNewestSkipsUnreadableTimes(): void {
		$newest = EnvironmentHealthService::newest(
			runs: [
				['kind' => 'backup', 'finishedAt' => 'not a date', 'startedAt' => 'nor this'],
				['kind' => 'backup', 'finishedAt' => '', 'startedAt' => ''],
				['kind' => 'backup', 'startedAt' => '2026-12-16T02:00:00Z'],
			],
			kind: null
		);

		$this->assertSame('2026-12-16T02:00:00Z', $newest['startedAt']);
	}//end testNewestSkipsUnreadableTimes()
}//end class
