<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\LifecycleCalendarService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Unreadable event lists and object data.
 */
#[CoversClass(\OCA\Stackiq\Service\LifecycleCalendarService::class)]
final class LifecycleCalendarServiceCoverageTest extends TestCase {

	/**
	 * A calendar answering with something other than a list counts as no events, so the event is created.
	 *
	 * @return void
	 */
	public function testANonListOfEventsCountsAsNone(): void {
		$calendar = $this->calendar();

		$this->service(calendar: $calendar)->syncContract(
			['uuid' => 'c-1', 'register' => 3, 'schema' => 11, 'data' => ['contractNumber' => 'K-1', 'endDate' => '2027-03-31']]
		);

		self::assertSame([['3/11/c-1', 'Contract ends: K-1', '2027-03-31T00:00:00Z', '2027-04-01T00:00:00Z']], $calendar->created);
		self::assertSame([], $calendar->deleted);
	}//end testANonListOfEventsCountsAsNone()

	/**
	 * Object data that is not an array reads as empty: no date, so no event.
	 *
	 * @return void
	 */
	public function testNonArrayDataWritesNothing(): void {
		$calendar = $this->calendar();

		$this->service(calendar: $calendar)->syncModuleVersion(['uuid' => 'v-1', 'data' => 'garbage']);

		self::assertSame(['v-1'], $calendar->asked);
		self::assertSame([], $calendar->created);
	}//end testNonArrayDataWritesNothing()

	/**
	 * A calendar double whose event lists are unreadable.
	 *
	 * @return object
	 */
	private function calendar(): object {
		return new class {
			/**
			 * Uuids asked for.
			 *
			 * @var list<string>
			 */
			public array $asked = [];

			/**
			 * Events created.
			 *
			 * @var list<list<string>>
			 */
			public array $created = [];

			/**
			 * Events deleted.
			 *
			 * @var list<string>
			 */
			public array $deleted = [];

			/**
			 * The events of an object: not a list.
			 *
			 * @param string $uuid The object.
			 *
			 * @return string
			 */
			public function getEventsForObject(string $uuid): string {
				$this->asked[] = $uuid;
				return 'unreadable';
			}//end getEventsForObject()

			/**
			 * Record a created event.
			 *
			 * @param int                 $register The register.
			 * @param int                 $schema   The schema.
			 * @param string              $uuid     The object.
			 * @param string              $title    The title.
			 * @param array<string,mixed> $data     The event data.
			 *
			 * @return array<string,mixed>
			 */
			public function createEvent(int $register, int $schema, string $uuid, string $title, array $data): array {
				$this->created[] = [$register . '/' . $schema . '/' . $uuid, $title, $data['dtstart'], $data['dtend']];
				return $data;
			}//end createEvent()

			/**
			 * Record a deleted event.
			 *
			 * @param string $calendarId The calendar.
			 * @param string $uri        The event.
			 *
			 * @return void
			 */
			public function deleteEvent(string $calendarId, string $uri): void {
				$this->deleted[] = $calendarId . '/' . $uri;
			}//end deleteEvent()
		};
	}//end calendar()

	/**
	 * The service on a calendar double.
	 *
	 * @param object $calendar The calendar double.
	 *
	 * @return LifecycleCalendarService
	 */
	private function service(object $calendar): LifecycleCalendarService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($calendar);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		return new LifecycleCalendarService(container: $container, logger: $logger);
	}//end service()
}//end class
