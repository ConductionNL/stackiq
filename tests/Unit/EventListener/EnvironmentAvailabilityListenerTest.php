<?php

/**
 * Unit tests for EnvironmentAvailabilityListener.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Stackiq\BackgroundJob\AvailabilityDayJob;
use OCA\Stackiq\EventListener\EnvironmentAvailabilityListener;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests that a workplace check counts its probe day on the row, and a closed day is queued for writing.
 */
#[CoversClass(\OCA\Stackiq\EventListener\EnvironmentAvailabilityListener::class)]
#[CoversClass(\OCA\Stackiq\Service\Environment\AvailabilityRollup::class)]
#[CoversClass(\OCA\Stackiq\Service\Environment\SchemaSlugCache::class)]
class EnvironmentAvailabilityListenerTest extends TestCase {

	/**
	 * The job list.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList $jobList;

	/**
	 * Schema lookups made.
	 *
	 * @var int
	 */
	private int $lookups = 0;

	/**
	 * The listener over a container with a schema mapper, job list and logger.
	 *
	 * @return EnvironmentAvailabilityListener The listener.
	 */
	private function listener(): EnvironmentAvailabilityListener {
		$this->jobList = $this->createMock(IJobList::class);
		$test          = $this;
		$mapper        = new class ($test) {
			/**
			 * @param EnvironmentAvailabilityListenerTest $test The test counting lookups.
			 */
			public function __construct(private EnvironmentAvailabilityListenerTest $test) {
			}

			/**
			 * Finds a schema: '5' is environmentCheck, 'boom' throws.
			 *
			 * @param mixed $id The id.
			 *
			 * @return object The schema.
			 */
			public function find(mixed $id, array $extend=[], bool $_rbac=true, bool $_multitenancy=true): object {
				$this->test->countLookup();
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
				default => $mapper,
			}
		);

		return new EnvironmentAvailabilityListener(container: $container);
	}//end listener()

	/**
	 * Counts one schema lookup.
	 *
	 * @return void
	 */
	public function countLookup(): void {
		$this->lookups++;
	}//end countLookup()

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
		$entity->method('getSchema')->willReturn($schema);
		$entity->method('getObject')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * A first probe result on a new check starts the day count.
	 *
	 * @return void
	 */
	public function testCreateStartsTheDayCount(): void {
		$event = new ObjectCreatingEvent(
			$this->entity(['service' => 'workplace', 'state' => 'failed', 'checkedAt' => '2026-12-16T10:00:00Z'])
		);
		$listener = $this->listener();
		$this->jobList->expects($this->never())->method('add');

		$listener->handle($event);

		$this->assertSame(['dayDate' => '2026-12-16', 'daySamples' => 1, 'dayFailedSamples' => 1], $event->getModifiedData());
	}//end testCreateStartsTheDayCount()

	/**
	 * A result on a later day closes the counted day and queues its write, with the client.
	 *
	 * @return void
	 */
	public function testUpdateOnANewDayQueuesTheClosedDay(): void {
		$old = ['service' => 'workplace', 'state' => 'ok', 'environment' => 'env-1', 'client' => 'c-1', 'checkedAt' => '2026-12-15T23:55:00Z', 'dayDate' => '2026-12-15', 'daySamples' => 10, 'dayFailedSamples' => 2];
		$new = ['state' => 'ok', 'checkedAt' => '2026-12-16T00:05:00Z'] + $old;
		$event = new ObjectUpdatingEvent($this->entity($new), $this->entity($old));
		$event->setModifiedData(['note' => 'kept']);
		$listener = $this->listener();
		$this->jobList->expects($this->once())->method('add')->with(
			AvailabilityDayJob::class,
			$this->callback(static fn (array $arg): bool => $arg['environment'] === 'env-1' && $arg['client'] === 'c-1' && $arg['closed']['date'] === '2026-12-15')
		);

		$listener->handle($event);

		$this->assertSame('kept', $event->getModifiedData()['note']);
		$this->assertSame('2026-12-16', $event->getModifiedData()['dayDate']);
	}//end testUpdateOnANewDayQueuesTheClosedDay()

	/**
	 * A closed day of a check without an environment is not queued; without a client string none is passed.
	 *
	 * @return void
	 */
	public function testClosedDayWithoutEnvironmentOrClient(): void {
		$old = ['service' => 'workplace', 'state' => 'ok', 'checkedAt' => '2026-12-15T23:55:00Z', 'dayDate' => '2026-12-15', 'daySamples' => 3, 'dayFailedSamples' => 0];
		$listener = $this->listener();
		$this->jobList->expects($this->once())->method('add')->with(
			AvailabilityDayJob::class,
			$this->callback(static fn (array $arg): bool => $arg['environment'] === 'env-2' && $arg['client'] === null)
		);

		$listener->handle(new ObjectUpdatingEvent($this->entity(['checkedAt' => '2026-12-16T00:01:00Z'] + $old), $this->entity($old)));
		$withEnv = $old + ['environment' => 'env-2', 'client' => 7];
		$listener->handle(new ObjectUpdatingEvent($this->entity(['checkedAt' => '2026-12-16T00:01:00Z'] + $withEnv), $this->entity($withEnv)));
	}//end testClosedDayWithoutEnvironmentOrClient()

	/**
	 * Other events, other schemas, no schema and an unreadable schema are left alone; a schema is looked up once.
	 *
	 * @return void
	 */
	public function testIgnoresWhatIsNotACheck(): void {
		$listener = $this->listener();
		$this->jobList->expects($this->never())->method('add');
		$data = ['service' => 'workplace', 'state' => 'ok', 'checkedAt' => '2026-12-16T10:00:00Z'];

		$listener->handle(new Event());
		foreach (['9', '9', null, '', 'boom'] as $schema) {
			$event = new ObjectCreatingEvent($this->entity($data, $schema));
			$listener->handle($event);
			$this->assertSame([], $event->getModifiedData());
		}

		$this->assertSame(2, $this->lookups);
	}//end testIgnoresWhatIsNotACheck()

	/**
	 * A check update that is no new result changes nothing.
	 *
	 * @return void
	 */
	public function testUpdateWithoutANewResult(): void {
		$listener = $this->listener();
		$this->jobList->expects($this->never())->method('add');
		$event = new ObjectUpdatingEvent($this->entity(['service' => 'workplace', 'state' => 'ok']));

		$listener->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testUpdateWithoutANewResult()
}//end class
