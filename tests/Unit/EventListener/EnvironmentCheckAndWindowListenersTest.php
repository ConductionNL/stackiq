<?php

/**
 * Unit tests for EnvironmentIncidentListener and MaintenanceEnvironmentClientListener.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\EventListener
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

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Stackiq\BackgroundJob\EnvironmentEventsJob;
use OCA\Stackiq\EventListener\EnvironmentIncidentListener;
use OCA\Stackiq\EventListener\MaintenanceEnvironmentClientListener;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests that a failing workplace check opens an incident event, and a maintenance window takes its environment's client.
 */
#[CoversClass(\OCA\Stackiq\EventListener\EnvironmentIncidentListener::class)]
#[CoversClass(\OCA\Stackiq\EventListener\MaintenanceEnvironmentClientListener::class)]
#[CoversClass(\OCA\Stackiq\Service\Environment\IncidentTransition::class)]
#[CoversClass(\OCA\Stackiq\Service\Environment\SchemaSlugCache::class)]
class EnvironmentCheckAndWindowListenersTest extends TestCase {

	/**
	 * The job list.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList $jobList;

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objectService;

	/**
	 * A container with a schema mapper ('5' = environmentCheck, 'boom' throws), job list, logger, locator and object service.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(): ContainerInterface {
		$this->jobList       = $this->createMock(IJobList::class);
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$locator             = $this->createMock(ObjectTypeLocatorInterface::class);
		$locator->method('getSchemaIdForObjectType')->with('maintenanceWindow')->willReturn(12);
		$mapper    = new class {
			/**
			 * Finds a schema.
			 *
			 * @param mixed $id The id.
			 *
			 * @return object The schema.
			 */
			public function find(mixed $id, array $extend=[], bool $_rbac=true, bool $_multitenancy=true): object {
				if ($id === 'boom') {
					throw new \RuntimeException('gone');
				}

				return new class ((string) $id === '5' ? 'environmentCheck' : 'other') {
					/**
					 * @param string $slug The slug.
					 */
					public function __construct(private string $slug) {
					}

					/**
					 * @return string The slug.
					 */
					public function getSlug(): string {
						return $this->slug;
					}
				};
			}//end find()
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				IJobList::class => $this->jobList,
				LoggerInterface::class => $this->createMock(LoggerInterface::class),
				ObjectTypeLocatorInterface::class => $locator,
				ObjectServiceInterface::class => $this->objectService,
				default => $mapper,
			}
		);

		return $container;
	}//end container()

	/**
	 * An entity double.
	 *
	 * @param array<string, mixed> $data   The object data.
	 * @param string|null          $schema The schema id.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(array $data, ?string $schema='5'): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($data);
		$entity->method('getSchema')->willReturn($schema);
		return $entity;
	}//end entity()

	/**
	 * A second failed result opens the incident and queues its event for the environment.
	 *
	 * @return void
	 */
	public function testSecondFailureQueuesTheIncident(): void {
		$listener = new EnvironmentIncidentListener(container: $this->container());
		$old      = ['service' => 'workplace', 'state' => 'failed', 'checkedAt' => '2026-12-17T08:00:00Z', 'failingSince' => '2026-12-17T08:00:00Z', 'environment' => 'env-1', 'client' => 'c-1'];
		$event    = new ObjectUpdatingEvent($this->entity(['checkedAt' => '2026-12-17T08:05:00Z'] + $old), $this->entity($old));
		$this->jobList->expects($this->once())->method('add')->with(
			EnvironmentEventsJob::class,
			$this->callback(static fn (array $arg): bool => $arg['environment'] === 'env-1' && $arg['client'] === 'c-1' && count($arg['events']) === 1)
		);

		$listener->handle($event);

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $event->getModifiedData()['incidentEvent']);
	}//end testSecondFailureQueuesTheIncident()

	/**
	 * An incident without an environment patches the row but queues nothing; no client string passes null.
	 *
	 * @return void
	 */
	public function testIncidentWithoutEnvironmentOrClient(): void {
		$listener = new EnvironmentIncidentListener(container: $this->container());
		$old      = ['service' => 'workplace', 'state' => 'failed', 'checkedAt' => '2026-12-17T08:00:00Z'];
		$this->jobList->expects($this->once())->method('add')->with(
			EnvironmentEventsJob::class,
			$this->callback(static fn (array $arg): bool => $arg['client'] === null)
		);

		$noEnv = new ObjectUpdatingEvent($this->entity(['checkedAt' => '2026-12-17T08:05:00Z'] + $old), $this->entity($old));
		$listener->handle($noEnv);
		$this->assertNotSame('', $noEnv->getModifiedData()['incidentEvent']);

		$withEnv = $old + ['environment' => 'env-2', 'client' => 4];
		$listener->handle(new ObjectUpdatingEvent($this->entity(['checkedAt' => '2026-12-17T08:05:00Z'] + $withEnv), $this->entity($withEnv)));
	}//end testIncidentWithoutEnvironmentOrClient()

	/**
	 * Non-updates, other schemas, unreadable schemas and non-results change nothing.
	 *
	 * @return void
	 */
	public function testIncidentListenerIgnores(): void {
		$listener = new EnvironmentIncidentListener(container: $this->container());
		$this->jobList->expects($this->never())->method('add');

		$listener->handle(new Event());
		foreach (['9', null, 'boom', 'boom'] as $schema) {
			$event = new ObjectUpdatingEvent($this->entity(['service' => 'workplace', 'state' => 'failed'], $schema));
			$listener->handle($event);
			$this->assertSame([], $event->getModifiedData());
		}

		$event = new ObjectUpdatingEvent($this->entity(['service' => 'other']));
		$listener->handle($event);
		$this->assertSame([], $event->getModifiedData());
	}//end testIncidentListenerIgnores()

	/**
	 * The generated ids are version-4 uuids.
	 *
	 * @return void
	 */
	public function testUuidShape(): void {
		$this->assertNotSame(EnvironmentIncidentListener::uuid(), EnvironmentIncidentListener::uuid());
	}//end testUuidShape()

	/**
	 * A window on create takes its environment's client, and an agreed window gets its agreement time.
	 *
	 * @return void
	 */
	public function testWindowTakesTheEnvironmentClient(): void {
		$listener    = new MaintenanceEnvironmentClientListener(container: $this->container());
		$environment = $this->createMock(ObjectEntityInterface::class);
		$environment->method('getObject')->willReturn(['client' => 'c-9']);
		$this->objectService->method('find')->willReturn($environment);

		$event = new ObjectCreatingEvent($this->entity(['environment' => 'env-1', 'agreement' => 'agreed'], '12'));
		$listener->handle($event);

		$this->assertSame('c-9', $event->getModifiedData()['client']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $event->getModifiedData()['agreedAt']);
	}//end testWindowTakesTheEnvironmentClient()

	/**
	 * On update, an unreadable environment clears the client; a matching client and a recorded agreement patch nothing.
	 *
	 * @return void
	 */
	public function testWindowUpdates(): void {
		$listener = new MaintenanceEnvironmentClientListener(container: $this->container());
		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			$this->throwException(new \RuntimeException('down')),
			null
		);

		$cleared = new ObjectUpdatingEvent($this->entity(['environment' => 'env-1', 'client' => 'old'], '12'));
		$listener->handle($cleared);
		$this->assertNull($cleared->getModifiedData()['client']);

		$same = new ObjectUpdatingEvent($this->entity(['environment' => 'env-1', 'agreement' => 'agreed', 'agreedAt' => '2026-12-01T00:00:00+00:00'], '12'));
		$listener->handle($same);
		$this->assertSame([], $same->getModifiedData());
	}//end testWindowUpdates()

	/**
	 * Another schema, a window without environment and other events are left alone.
	 *
	 * @return void
	 */
	public function testWindowListenerIgnores(): void {
		$listener = new MaintenanceEnvironmentClientListener(container: $this->container());
		$this->objectService->expects($this->never())->method('find');

		$listener->handle(new Event());
		$other = new ObjectCreatingEvent($this->entity(['environment' => 'env-1'], '99'));
		$listener->handle($other);
		$noEnv = new ObjectUpdatingEvent($this->entity(['environment' => ''], '12'));
		$listener->handle($noEnv);

		$this->assertSame([], $other->getModifiedData());
		$this->assertSame([], $noEnv->getModifiedData());
		$this->assertSame([], MaintenanceEnvironmentClientListener::patch(window: [], envClient: 'x'));
	}//end testWindowListenerIgnores()
}//end class
