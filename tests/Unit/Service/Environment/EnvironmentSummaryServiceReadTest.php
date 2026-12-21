<?php

/**
 * Unit tests for EnvironmentSummaryService::summary reading through OpenRegister.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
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
use OCA\Stackiq\Service\Environment\EnvironmentSummaryService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The summary reads each schema with the caller's rights, availability days only
 * for active hosted environments, and composes the rows it found.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
 */
final class EnvironmentSummaryServiceReadTest extends TestCase {

	/**
	 * An object service that answers per schema and records each search.
	 *
	 * @param array<string, mixed> $answers The answer per schema slug.
	 *
	 * @return object
	 */
	private static function objects(array $answers): object {
		return new class($answers) {
			/** @var list<array<string, mixed>> */
			public array $searches = [];

			/**
			 * @param array<string, mixed> $answers The answer per schema slug.
			 */
			public function __construct(private readonly array $answers) {
			}

			public function searchObjectsBySlug(
				string $registerSlug,
				string $schemaSlug,
				array $filters = [],
				bool $_rbac = true,
				bool $_multitenancy = true
			): array|int {
				$this->searches[] = [
					'register' => $registerSlug,
					'schema' => $schemaSlug,
					'filters' => $filters,
					'rbac' => $_rbac,
					'multitenancy' => $_multitenancy,
				];

				return ($this->answers[$schemaSlug] ?? []);
			}
		};
	}//end objects()

	/**
	 * An entity row.
	 *
	 * @param string               $uuid The uuid.
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(string $uuid, array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getObject')->willReturn($data);

		return $entity;
	}//end entity()

	/**
	 * The service over this object service.
	 *
	 * @param object $objects The object service.
	 *
	 * @return EnvironmentSummaryService
	 */
	private function service(object $objects): EnvironmentSummaryService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectServiceInterface::class)->willReturn($objects);

		return new EnvironmentSummaryService(container: $container);
	}//end service()

	/**
	 * The summary composes the rows of every schema, reading days for active hosted environments only.
	 *
	 * @return void
	 */
	public function testSummaryReadsEverySchemaAndComposesTheRows(): void {
		$now     = new DateTimeImmutable('2026-12-19T12:00:00Z');
		$hosted  = ['kind' => 'production', 'status' => 'active', 'client' => 'Gemeente A'];
		$objects = self::objects(
			[
				'clientEnvironment' => [
					'results' => [
						$this->entity(uuid: 'env-1', data: $hosted),
						['id' => 'env-2', 'kind' => 'self-hosted', 'status' => 'active'],
						['id' => 'env-3', 'kind' => 'test', 'status' => 'retired'],
						'not a row',
					],
				],
				'availabilityDay' => [['id' => 'd-1', 'environment' => 'env-1', 'date' => '2026-12-18', 'uptime' => 100]],
				'maintenanceWindow' => [],
				'environmentEvent' => 7,
				'environmentCheck' => [['id' => 'c-1', 'environment' => 'env-1', 'state' => 'failed']],
			]
		);

		$summary = $this->service(objects: $objects)->summary(now: $now);

		$environments = [
			$hosted + ['id' => 'env-1'],
			['id' => 'env-2', 'kind' => 'self-hosted', 'status' => 'active'],
			['id' => 'env-3', 'kind' => 'test', 'status' => 'retired'],
		];
		$this->assertSame(
			EnvironmentSummaryService::withOutages(
				summary: EnvironmentSummaryService::compose(
					environments: $environments,
					days: ['env-1' => [['id' => 'd-1', 'environment' => 'env-1', 'date' => '2026-12-18', 'uptime' => 100]]],
					windows: [],
					events: [],
					now: $now
				),
				environments: $environments,
				checks: [['id' => 'c-1', 'environment' => 'env-1', 'state' => 'failed']]
			),
			$summary
		);

		$this->assertSame(
			['clientEnvironment', 'availabilityDay', 'maintenanceWindow', 'environmentEvent', 'environmentCheck'],
			array_column($objects->searches, 'schema')
		);
		foreach ($objects->searches as $search) {
			$this->assertSame('stackiq', $search['register']);
			$this->assertTrue($search['rbac']);
			$this->assertFalse($search['multitenancy']);
			$limit = ($search['schema'] === 'availabilityDay') ? 31 : 1000;
			$this->assertSame($limit, ($search['filters']['_limit'] ?? null), $search['schema']);
		}
	}//end testSummaryReadsEverySchemaAndComposesTheRows()

	/**
	 * Availability days are asked for the environment, newest first, one more than the period.
	 *
	 * @return void
	 */
	public function testDaysAreReadPerEnvironmentNewestFirst(): void {
		$objects = self::objects(['clientEnvironment' => [['id' => 'env-1', 'kind' => 'production']]]);

		$this->service(objects: $objects)->summary(now: new DateTimeImmutable('2026-12-19T12:00:00Z'));

		$this->assertSame(
			['environment' => 'env-1', '_order' => ['date' => 'DESC'], '_limit' => 31],
			$objects->searches[1]['filters']
		);
		$this->assertSame(
			['type' => 'app-installed', '_order' => ['occurredAt' => 'DESC'], '_limit' => 1000],
			$objects->searches[3]['filters']
		);
		$this->assertSame(['state' => 'failed', '_limit' => 1000], $objects->searches[4]['filters']);
	}//end testDaysAreReadPerEnvironmentNewestFirst()
}//end class
