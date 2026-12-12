<?php

/**
 * Availability per day and over a period.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\Availability;
use PHPUnit\Framework\TestCase;

/**
 * REQ-EHB-003, the 50-minute case.
 */
class AvailabilityTest extends TestCase {

	/**
	 * Ten failed five-minute results make fifty minutes down that day.
	 *
	 * @return void
	 */
	public function testFailedResultsCountTheirInterval(): void {
		$day = null;
		for ($i = 0; $i < 288; $i++) {
			$state = ($i < 10) ? 'failed' : 'ok';
			$day   = Availability::withResult(day: $day, check: ['state' => $state, 'expectedIntervalMinutes' => 5], date: '2026-11-26');
		}

		$this->assertSame(50, $day['downMinutes']);
		$this->assertSame(96.53, $day['uptimePercent']);
		$this->assertSame(288, $day['samples']);
	}//end testFailedResultsCountTheirInterval()

	/**
	 * An unknown result is not counted, and a day the platform reported is left as reported.
	 *
	 * @return void
	 */
	public function testUnknownAndPlatformDaysAreNotCounted(): void {
		$this->assertNull(Availability::withResult(day: null, check: ['state' => 'unknown'], date: '2026-11-26'));
		$this->assertNull(Availability::withResult(day: ['basis' => 'platform', 'uptimePercent' => 99.9], check: ['state' => 'failed'], date: '2026-11-26'));
	}//end testUnknownAndPlatformDaysAreNotCounted()

	/**
	 * Scenario "One outage in thirty days": 99,88% with one incident of 50 minutes.
	 *
	 * @return void
	 */
	public function testOneOutageInThirtyDays(): void {
		$days = [];
		$from = new DateTimeImmutable('2026-11-13');
		for ($i = 0; $i < 30; $i++) {
			$date = $from->modify('+' . $i . ' days')->format('Y-m-d');
			$day  = ['date' => $date, 'uptimePercent' => 100.0, 'downMinutes' => 0, 'incidents' => []];
			if ($date === '2026-11-26') {
				$day = ['date' => $date, 'uptimePercent' => Availability::percent(downMinutes: 50), 'downMinutes' => 50, 'incidents' => [['startedAt' => '2026-11-26T14:10:00+01:00', 'minutes' => 50, 'text' => 'Storing zoekserver']]];
			}

			$days[] = $day;
		}

		$period = Availability::period(days: $days, from: $from, to: new DateTimeImmutable('2026-12-12'));

		$this->assertSame(99.88, $period['uptimePercent']);
		$this->assertSame(30, $period['daysCounted']);
		$this->assertSame(0, $period['daysUnknown']);
		$this->assertCount(1, $period['incidents']);
		$this->assertSame(50, $period['incidents'][0]['minutes']);
	}//end testOneOutageInThirtyDays()

	/**
	 * A day without results is unknown, not up; no days at all give no figure.
	 *
	 * @return void
	 */
	public function testADayWithoutResultsIsUnknown(): void {
		$period = Availability::period(
			days: [['date' => '2026-12-01', 'uptimePercent' => 100.0]],
			from: new DateTimeImmutable('2026-12-01'),
			to: new DateTimeImmutable('2026-12-03')
		);
		$this->assertSame(1, $period['daysCounted']);
		$this->assertSame(2, $period['daysUnknown']);

		$this->assertNull(Availability::period(days: [], from: new DateTimeImmutable('2026-12-01'), to: new DateTimeImmutable('2026-12-03'))['uptimePercent']);
	}//end testADayWithoutResultsIsUnknown()
}//end class
