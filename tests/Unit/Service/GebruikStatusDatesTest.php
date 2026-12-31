<?php

/**
 * Unit tests for GebruikStatusDates, the status-date logic GebruikSyncService uses.
 *
 * Covers method-decomposition task 8.7: updateStatusBasedOnDates() split into
 * statusDates() and latestEligible(), now on their own class.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/method-decomposition/tasks.md#task-8-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\GebruikStatusDates;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Tests for the status-date reader extracted from
 * GebruikSyncService::updateStatusBasedOnDates.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @spec openspec/changes/method-decomposition/tasks.md#task-8-7
 */
class GebruikStatusDatesTest extends TestCase {

	/**
	 * Build the reader with a logger that drops every line.
	 *
	 * @return GebruikStatusDates
	 */
	private function makeService(): GebruikStatusDates {
		return new GebruikStatusDates(logger: new NullLogger());
	}//end makeService()

	/**
	 * statusDates projects the five canonical status-start fields.
	 *
	 * @return void
	 */
	public function testStatusDatesProjectsAllStatuses(): void {
		$service = $this->makeService();

		$map = $service->statusDates(
			[
				'startDateAcquisition' => '2026-01-01',
				'startDatePlanned' => '2026-02-01',
				'startDateInProduction' => '2026-03-01',
				'startDateOutPhasing' => null,
				'startDateOutPhased' => '',
			]
		);

		$this->assertSame(
			[
				'Acquisition' => '2026-01-01',
				'Planned' => '2026-02-01',
				'In production' => '2026-03-01',
				'To be phased out' => null,
				'Phased out' => '',
			],
			$map
		);

	}//end testStatusDatesProjectsAllStatuses()

	/**
	 * latestEligible returns the status with the latest
	 * non-future date.
	 *
	 * @return void
	 */
	public function testLatestEligiblePicksLatestPastDate(): void {
		$service = $this->makeService();

		$map = [
			'Acquisition' => '2024-01-01',
			'Planned' => '2025-01-01',
			'In production' => '2026-01-01',
			'To be phased out' => null,
			'Phased out' => '2099-01-01',
		];

		[$status, $date] = $service->latestEligible(statusDates: $map, gebruikUuid: 'gebruik-uuid');

		$this->assertSame('In production', $status);
		$this->assertInstanceOf(\DateTime::class, $date);
		$this->assertSame('2026-01-01', $date->format('Y-m-d'));

	}//end testLatestEligiblePicksLatestPastDate()

	/**
	 * latestEligible returns [null, null] when no dates are
	 * non-future.
	 *
	 * @return void
	 */
	public function testLatestEligibleAllFutureReturnsNulls(): void {
		$service = $this->makeService();

		[$status, $date] = $service->latestEligible(
			['Acquisition' => '2099-01-01', 'Planned' => '2099-02-01'],
			'gebruik-uuid'
		);

		$this->assertNull($status);
		$this->assertNull($date);

	}//end testLatestEligibleAllFutureReturnsNulls()

	/**
	 * latestEligible silently skips entries with unparseable
	 * date strings.
	 *
	 * @return void
	 */
	public function testLatestEligibleSkipsUnparseableDates(): void {
		$service = $this->makeService();

		[$status, $date] = $service->latestEligible(
			['Acquisition' => '2024-01-01', 'Planned' => 'not-a-date'],
			'gebruik-uuid'
		);

		$this->assertSame('Acquisition', $status);
		$this->assertSame('2024-01-01', $date->format('Y-m-d'));

	}//end testLatestEligibleSkipsUnparseableDates()

	/**
	 * latestEligible logs an unparseable date with its status, and keeps the first status of
	 * two with the same date.
	 *
	 * @return void
	 */
	public function testLatestEligibleLogsAndKeepsTheFirstOfATie(): void {
		$logger = new class extends \Psr\Log\AbstractLogger {
			/**
			 * @var array<int, array{0: mixed, 1: string, 2: array}>
			 */
			public array $records = [];

			/**
			 * @param mixed $level   The level.
			 * @param mixed $message The message.
			 * @param array $context The context.
			 *
			 * @return void
			 */
			public function log($level, $message, array $context = []): void {
				$this->records[] = [$level, (string)$message, $context];
			}
		};
		$service = new GebruikStatusDates(logger: $logger);

		[$status, $date] = $service->latestEligible(
			['Acquisition' => '2001-05-05', 'Planned' => '2001-05-05', 'In production' => 'soon', 'Phased out' => '', 'To be phased out' => '2000-01-01'],
			'gebruik-uuid'
		);

		$this->assertSame('Acquisition', $status);
		$this->assertSame('2001-05-05', $date->format('Y-m-d'));
		$this->assertCount(1, $logger->records);
		$this->assertSame('warning', $logger->records[0][0]);
		$this->assertSame('Invalid date format', $logger->records[0][1]);
		$this->assertSame(['app', 'gebruikId', 'status', 'dateString', 'error'], array_keys($logger->records[0][2]));
		$this->assertSame(
			['stackiq', 'gebruik-uuid', 'In production', 'soon'],
			array_slice(array_values($logger->records[0][2]), 0, 4)
		);
		$this->assertStringContainsString('soon', $logger->records[0][2]['error']);

	}//end testLatestEligibleLogsAndKeepsTheFirstOfATie()

}//end class
