<?php

/**
 * Unit tests for ReleasePlanService against the object store.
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

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Environment\ReleasePlanService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Tests the release plan read from the store, and windows planned per environment.
 */
#[CoversClass(\OCA\Stackiq\Service\Environment\ReleasePlanService::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchSelection::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchRows::class)]
class ReleasePlanServiceStoreTest extends TestCase {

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
	 * @return ReleasePlanService The service.
	 */
	private function service(): ReleasePlanService {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('searchObjectsBySlug')->willReturnCallback(
			fn (string $registerSlug, string $schemaSlug): array|int => ($this->bySchema[$schemaSlug] ?? [])
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->objectService);
		return new ReleasePlanService(container: $container);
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
	 * The plan counts hosted active environments with a window for the release, from entities and arrays alike.
	 *
	 * @return void
	 */
	public function testPlanReadsTheStore(): void {
		$service                         = $this->service();
		$this->bySchema['clientEnvironment']       = ['results' => [
			$this->entity(['status' => 'active'], 'env-1'),
			['id' => 'env-2', 'status' => 'active'],
			['@self' => ['id' => 'env-3'], 'kind' => 'self-hosted'],
			['uuid' => 5],
			'junk',
		]];
		$this->bySchema['maintenanceWindow'] = [
			['environment' => 'env-1', 'release' => '2.0', 'status' => 'planned'],
			['environment' => 'env-3', 'release' => '2.0'],
		];

		$this->assertSame(['release' => '2.0', 'planned' => 1, 'total' => 2], $service->plan(release: '2.0'));
	}//end testPlanReadsTheStore()

	/**
	 * A store answering a count reads as nothing.
	 *
	 * @return void
	 */
	public function testPlanWithACountAnswer(): void {
		$service                   = $this->service();
		$this->bySchema['clientEnvironment'] = 3;

		$this->assertSame(['release' => '1', 'planned' => 0, 'total' => 0], $service->plan(release: '1'));
	}//end testPlanWithACountAnswer()

	/**
	 * Windows are created for environments without one, with only the window fields, and the rest are skipped.
	 *
	 * @return void
	 */
	public function testPlanForCreatesMissingWindows(): void {
		$service                         = $this->service();
		$this->bySchema['maintenanceWindow'] = [['environment' => 'env-1', 'release' => '2.0', 'status' => 'completed']];
		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved): ObjectEntityInterface {
				$saved[] = [$object, $options];
				return $this->entity($object, 'win-' . count($saved));
			}
		);

		$result = $service->planFor(
			release: '2.0',
			environments: ['env-1', 'env-2', 'env-2', 7],
			window: ['title' => 'Upgrade', 'startsAt' => 'a', 'endsAt' => 'b', 'secret' => 'dropped']
		);

		$this->assertSame(['created' => ['win-1'], 'skipped' => ['env-1']], $result);
		$this->assertArrayNotHasKey('secret', $saved[0][0]);
		$this->assertSame('env-2', $saved[0][0]['environment']);
		$this->assertSame('not-asked', $saved[0][0]['agreement']);
		$this->assertSame('planned', $saved[0][0]['status']);
		$this->assertSame('2.0', $saved[0][0]['release']);
		$this->assertSame('maintenanceWindow', $saved[0][1]->target->schema);
	}//end testPlanForCreatesMissingWindows()

	/**
	 * A window without its end is refused.
	 *
	 * @return void
	 */
	public function testPlanForNeedsTheWindowEnd(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The window needs endsAt');
		$this->service()->planFor(release: '2.0', environments: ['env-1'], window: ['title' => 'x', 'startsAt' => 'a']);
	}//end testPlanForNeedsTheWindowEnd()
}//end class
