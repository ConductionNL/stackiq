<?php

/**
 * Unit tests for AvailabilityDayWriter.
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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Environment\AvailabilityDayWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests that a closed probe day is written once per environment and date, and stale days are closed.
 */
#[CoversClass(\OCA\Stackiq\Service\Environment\AvailabilityDayWriter::class)]
#[CoversClass(\OCA\Stackiq\Service\Environment\AvailabilityRollup::class)]
class AvailabilityDayWriterTest extends TestCase {

	/**
	 * The object service handed out by the container.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objectService;

	/**
	 * Rows the search answers per schema.
	 *
	 * @var array<string, mixed>
	 */
	private array $bySchema = [];

	/**
	 * Saved objects and their options.
	 *
	 * @var list<array{0: array<string, mixed>, 1: ObjectSaveOptions}>
	 */
	private array $saved = [];

	/**
	 * Every query the search received.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $queries = [];

	/**
	 * Builds the object service double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->objectService->method('searchObjects')->willReturnCallback(
			function (array $query) {
				$this->queries[] = $query;
				$answer = ($this->bySchema[$query['@self']['schema']] ?? []);
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				return $answer;
			}
		);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) {
				if (($object['explode'] ?? false) === true) {
					throw new \RuntimeException('refused');
				}

				$this->saved[] = [$object, $options];
				return $this->entity([], null);
			}
		);
	}//end setUp()

	/**
	 * A writer over a container that does or does not have OpenRegister.
	 *
	 * @param bool $withOpenRegister Whether the object service resolves.
	 *
	 * @return AvailabilityDayWriter The writer.
	 */
	private function writer(bool $withOpenRegister=true): AvailabilityDayWriter {
		$container = $this->createMock(ContainerInterface::class);
		if ($withOpenRegister === true) {
			$container->method('get')->willReturn($this->objectService);
		} else {
			$container->method('get')->willThrowException(new \RuntimeException('no app'));
		}

		return new AvailabilityDayWriter(container: $container, logger: $this->createMock(LoggerInterface::class));
	}//end writer()

	/**
	 * An entity double.
	 *
	 * @param array<string, mixed>|null $data The object data.
	 * @param string|null               $uuid The uuid.
	 *
	 * @return ObjectEntityInterface&MockObject The entity.
	 */
	private function entity(?array $data, ?string $uuid): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($data ?? []);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getRegister')->willReturn('3');
		$entity->method('getSchema')->willReturn('11');
		return $entity;
	}//end entity()

	/**
	 * A closed day becomes a new availability day with the day's incidents and the client.
	 *
	 * @return void
	 */
	public function testWriteCreatesTheDay(): void {
		$this->bySchema['environmentEvent'] = [
			$this->entity(['type' => 'incident', 'occurredAt' => '2026-12-16T10:00:00Z', 'durationMinutes' => 15, 'label' => 'down'], 'ev-1'),
			'not an entity',
		];

		$written = $this->writer()->write(
			environment: 'env-1',
			client: 'client-1',
			closed: ['date' => '2026-12-16', 'samples' => 288, 'failed' => 3, 'interval' => 5]
		);

		$this->assertTrue($written);
		$this->assertCount(1, $this->saved);
		[$day, $options] = $this->saved[0];
		$this->assertSame('2026-12-16', $day['date']);
		$this->assertSame(15, $day['downMinutes']);
		$this->assertCount(1, $day['incidents']);
		$this->assertSame('env-1', $day['environment']);
		$this->assertSame('client-1', $day['client']);
		$this->assertNull($options->uuid);
		$this->assertSame('availabilityDay', $options->target->schema);
	}//end testWriteCreatesTheDay()

	/**
	 * The day counts only this environment's incidents, and looks for an existing day of the same date.
	 *
	 * @return void
	 */
	public function testWriteReadsTheIncidentsOfThisEnvironmentAndTheDayOfThisDate(): void {
		$this->writer()->write(
			environment: 'env-1',
			client: null,
			closed: ['date' => '2026-12-16', 'samples' => 288, 'failed' => 0, 'interval' => 5]
		);

		$events = array_values(array_filter($this->queries, static fn (array $q): bool => $q['@self']['schema'] === 'environmentEvent'));
		$days   = array_values(array_filter($this->queries, static fn (array $q): bool => $q['@self']['schema'] === 'availabilityDay'));
		$this->assertCount(1, $events);
		$this->assertSame('env-1', $events[0]['environment']);
		$this->assertSame('incident', $events[0]['type']);
		$this->assertCount(1, $days);
		$this->assertSame('env-1', $days[0]['environment']);
		$this->assertSame('2026-12-16', $days[0]['date']);
	}//end testWriteReadsTheIncidentsOfThisEnvironmentAndTheDayOfThisDate()

	/**
	 * A day already written for that date is updated in place; no client means none on the day.
	 *
	 * @return void
	 */
	public function testWriteUpdatesTheExistingDay(): void {
		$this->bySchema['availabilityDay'] = ['results' => [$this->entity(['date' => '2026-12-16'], 'day-1')]];

		$this->assertTrue($this->writer()->write(environment: 'env-1', client: null, closed: ['date' => '2026-12-16', 'samples' => 1]));
		$this->assertSame('day-1', $this->saved[0][1]->uuid);
		$this->assertArrayNotHasKey('client', $this->saved[0][0]);
	}//end testWriteUpdatesTheExistingDay()

	/**
	 * A day without a date or samples, or without OpenRegister, is not written.
	 *
	 * @return void
	 */
	public function testWriteRefusesAnEmptyDay(): void {
		$writer = $this->writer();
		$this->assertFalse($writer->write(environment: 'e', client: null, closed: ['samples' => 5]));
		$this->assertFalse($writer->write(environment: 'e', client: null, closed: ['date' => '', 'samples' => 5]));
		$this->assertFalse($writer->write(environment: 'e', client: null, closed: ['date' => '2026-12-16', 'samples' => 0]));
		$this->assertFalse($this->writer(false)->write(environment: 'e', client: null, closed: ['date' => '2026-12-16', 'samples' => 5]));
		$this->assertSame([], $this->saved);
	}//end testWriteRefusesAnEmptyDay()

	/**
	 * Unreadable or odd searches count as no rows.
	 *
	 * @return void
	 */
	public function testWriteSurvivesUnreadableSearches(): void {
		$this->bySchema['environmentEvent'] = new \RuntimeException('down');
		$this->bySchema['availabilityDay']  = 'odd';

		$this->assertTrue($this->writer()->write(environment: 'env-1', client: '', closed: ['date' => '2026-12-16', 'samples' => 2]));
		$this->assertNull($this->saved[0][1]->uuid);
		$this->assertSame([], $this->saved[0][0]['incidents']);
	}//end testWriteSurvivesUnreadableSearches()

	/**
	 * Each workplace check whose counted day lies before today gets its day written and its counters reset.
	 *
	 * @return void
	 */
	public function testCloseStaleClosesPastDays(): void {
		$stale = ['service' => 'workplace', 'environment' => 'env-1', 'client' => 'c-1', 'dayDate' => '2026-12-15', 'daySamples' => 10, 'dayFailedSamples' => 1];
		$this->bySchema['environmentCheck'] = [
			$this->entity($stale, 'check-1'),
			$this->entity(['service' => 'workplace', 'environment' => 'env-2', 'dayDate' => '2026-12-17', 'daySamples' => 4], 'check-today'),
			$this->entity(['service' => 'workplace', 'dayDate' => '2026-12-15', 'daySamples' => 4], 'check-no-env'),
			$this->entity(['service' => 'workplace', 'environment' => 'env-3', 'dayDate' => '2026-12-15', 'daySamples' => 4, 'explode' => true], 'check-refused'),
		];

		$written = $this->writer()->closeStale(today: '2026-12-17');

		$this->assertSame(1, $written);
		$reset = array_values(array_filter($this->saved, static fn (array $s): bool => $s[1]->uuid === 'check-1'));
		$this->assertCount(1, $reset);
		$this->assertSame('', $reset[0][0]['dayDate']);
		$this->assertSame(0, $reset[0][0]['daySamples']);
		$this->assertSame('3', $reset[0][1]->target->register);
		$days = array_values(array_filter($this->saved, static fn (array $s): bool => $s[1]->target->schema === 'availabilityDay'));
		$this->assertSame('c-1', $days[0][0]['client']);
	}//end testCloseStaleClosesPastDays()

	/**
	 * Without OpenRegister nothing is closed.
	 *
	 * @return void
	 */
	public function testCloseStaleWithoutOpenRegister(): void {
		$this->assertSame(0, $this->writer(false)->closeStale(today: '2026-12-17'));
	}//end testCloseStaleWithoutOpenRegister()
}//end class
