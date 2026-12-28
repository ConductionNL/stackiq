<?php

/**
 * Unit tests for the listeners that queue environment events (environment changes, completed maintenance).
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

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Stackiq\BackgroundJob\EnvironmentEventsJob;
use OCA\Stackiq\EventListener\EnvironmentChangeListener;
use OCA\Stackiq\EventListener\MaintenanceCompletedListener;
use OCA\Stackiq\Service\Environment\EnvironmentChangeDiff;
use OCA\Stackiq\Service\Environment\EnvironmentEventWriter;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests that environment changes and completed maintenance windows are queued as environment events.
 */
#[CoversClass(\OCA\Stackiq\EventListener\EnvironmentChangeListener::class)]
#[CoversClass(\OCA\Stackiq\EventListener\MaintenanceCompletedListener::class)]
#[CoversClass(\OCA\Stackiq\Service\Environment\MaintenanceCompletedEvent::class)]
class EnvironmentEventListenersTest extends TestCase {

	/**
	 * The job list.
	 *
	 * @var IJobList&MockObject
	 */
	private IJobList $jobList;

	/**
	 * The clock.
	 *
	 * @var ITimeFactory&MockObject
	 */
	private ITimeFactory $time;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Builds the shared doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->jobList = $this->createMock(IJobList::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->time    = $this->createMock(ITimeFactory::class);
		$this->time->method('getDateTime')->willReturn(new DateTime('2026-12-17T09:00:00+00:00'));
	}//end setUp()

	/**
	 * An entity double.
	 *
	 * @param array<string, mixed> $data   The object data.
	 * @param string               $schema The schema id.
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(array $data, string $schema='12'): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($data);
		$entity->method('getSchema')->willReturn($schema);
		$entity->method('getUuid')->willReturn('env-1');
		return $entity;
	}//end entity()

	/**
	 * The change listener over a writer and diff double.
	 *
	 * @param EnvironmentEventWriter&MockObject $writer The writer.
	 * @param EnvironmentChangeDiff&MockObject  $diff   The diff.
	 *
	 * @return EnvironmentChangeListener The listener.
	 */
	private function changeListener(EnvironmentEventWriter $writer, EnvironmentChangeDiff $diff): EnvironmentChangeListener {
		return new EnvironmentChangeListener(writer: $writer, diff: $diff, jobList: $this->jobList, time: $this->time, logger: $this->logger);
	}//end changeListener()

	/**
	 * A changed environment queues its events with the client and links its modules.
	 *
	 * @return void
	 */
	public function testEnvironmentChangeQueuesEvents(): void {
		$writer = $this->createMock(EnvironmentEventWriter::class);
		$writer->method('isEnvironment')->willReturn(true);
		$writer->expects($this->once())->method('linkModules');
		$diff = $this->createMock(EnvironmentChangeDiff::class);
		$diff->expects($this->once())->method('events')
			->with(['version' => '1'], ['version' => '2', 'client' => 'c-1'], '2026-12-17T09:00:00+00:00')
			->willReturn([['type' => 'version']]);
		$this->jobList->expects($this->once())->method('add')->with(
			EnvironmentEventsJob::class,
			['environment' => 'env-1', 'client' => 'c-1', 'events' => [['type' => 'version']]]
		);

		$this->changeListener($writer, $diff)->handle(
			new ObjectUpdatedEvent($this->entity(['version' => '2', 'client' => 'c-1']), $this->entity(['version' => '1']))
		);
	}//end testEnvironmentChangeQueuesEvents()

	/**
	 * No events queues nothing but still links modules; no old object diffs against nothing.
	 *
	 * @return void
	 */
	public function testEnvironmentChangeWithoutEvents(): void {
		$writer = $this->createMock(EnvironmentEventWriter::class);
		$writer->method('isEnvironment')->willReturn(true);
		$writer->expects($this->once())->method('linkModules');
		$diff = $this->createMock(EnvironmentChangeDiff::class);
		$diff->expects($this->once())->method('events')->with([], ['client' => 3])->willReturn([]);
		$this->jobList->expects($this->never())->method('add');

		$this->changeListener($writer, $diff)->handle(new ObjectUpdatedEvent($this->entity(['client' => 3])));
	}//end testEnvironmentChangeWithoutEvents()

	/**
	 * Other events and other objects are ignored; a failure is logged, not thrown.
	 *
	 * @return void
	 */
	public function testEnvironmentChangeIgnoresAndLogs(): void {
		$writer = $this->createMock(EnvironmentEventWriter::class);
		$writer->method('isEnvironment')->willReturnOnConsecutiveCalls(false, true);
		$writer->method('linkModules')->willThrowException(new \RuntimeException('down'));
		$diff = $this->createMock(EnvironmentChangeDiff::class);
		$diff->method('events')->willReturn([]);
		$this->logger->expects($this->once())->method('error');
		$listener = $this->changeListener($writer, $diff);

		$listener->handle(new Event());
		$listener->handle(new ObjectUpdatedEvent($this->entity([])));
		$listener->handle(new ObjectUpdatedEvent($this->entity([])));
	}//end testEnvironmentChangeIgnoresAndLogs()

	/**
	 * The maintenance listener over a locator that knows the window schema as 12.
	 *
	 * @param int|null $schemaId The window schema id.
	 *
	 * @return MaintenanceCompletedListener The listener.
	 */
	private function maintenanceListener(?int $schemaId=12): MaintenanceCompletedListener {
		$locator = $this->createMock(ObjectTypeLocatorInterface::class);
		$locator->method('getSchemaIdForObjectType')->with('maintenanceWindow')->willReturn($schemaId);
		return new MaintenanceCompletedListener(locator: $locator, jobList: $this->jobList, time: $this->time, logger: $this->logger);
	}//end maintenanceListener()

	/**
	 * A window that turns completed queues one maintenance-completed event with the client.
	 *
	 * @return void
	 */
	public function testCompletedWindowQueuesTheEvent(): void {
		$this->jobList->expects($this->once())->method('add')->with(
			EnvironmentEventsJob::class,
			$this->callback(
				static fn (array $arg): bool => $arg['environment'] === 'env-1'
					&& $arg['client'] === 'c-1'
					&& $arg['events'][0]['type'] === 'maintenance-completed'
			)
		);

		$this->maintenanceListener()->handle(
			new ObjectUpdatedEvent(
				$this->entity(['environment' => 'env-1', 'client' => 'c-1', 'status' => 'completed']),
				$this->entity(['environment' => 'env-1', 'status' => 'planned'])
			)
		);
	}//end testCompletedWindowQueuesTheEvent()

	/**
	 * Another schema, an unknown window schema, a window that is not newly completed, or a non-update queues nothing.
	 *
	 * @return void
	 */
	public function testWindowNotNewlyCompletedQueuesNothing(): void {
		$this->jobList->expects($this->never())->method('add');

		$this->maintenanceListener()->handle(new Event());
		$this->maintenanceListener()->handle(new ObjectUpdatedEvent($this->entity(['status' => 'completed', 'environment' => 'e'], '99')));
		$this->maintenanceListener(null)->handle(new ObjectUpdatedEvent($this->entity(['status' => 'completed', 'environment' => 'e'])));
		$this->maintenanceListener()->handle(new ObjectUpdatedEvent($this->entity(['status' => 'planned', 'environment' => 'e'])));
	}//end testWindowNotNewlyCompletedQueuesNothing()

	/**
	 * A window without an old object and without a client queues with client null; a queue failure is logged.
	 *
	 * @return void
	 */
	public function testCompletedWindowWithoutClientAndQueueFailure(): void {
		$this->jobList->expects($this->exactly(2))->method('add')->willReturnCallback(
			static function (string $job, array $arg): void {
				if ($arg['environment'] === 'boom') {
					throw new \RuntimeException('queue down');
				}

				TestCase::assertNull($arg['client']);
			}
		);
		$this->logger->expects($this->once())->method('error');
		$listener = $this->maintenanceListener();

		$listener->handle(new ObjectUpdatedEvent($this->entity(['environment' => 'env-1', 'status' => 'completed'])));
		$listener->handle(new ObjectUpdatedEvent($this->entity(['environment' => 'boom', 'status' => 'completed'])));
	}//end testCompletedWindowWithoutClientAndQueueFailure()
}//end class
