<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\EnvironmentRowFacts;
use OCA\Stackiq\Service\Environment\EnvironmentSummaryService;
use OCA\Stackiq\Service\Environment\InstallActivity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The installations of the last 7 days: one count per day, today included, and the app installed most.
 */
#[CoversClass(InstallActivity::class)]
#[UsesClass(EnvironmentSummaryService::class)]
#[UsesClass(EnvironmentRowFacts::class)]
class InstallActivityTest extends TestCase {

	private function event(string $at, string $app = '', string $type = 'app-installed'): array {
		return ['type' => $type, 'occurredAt' => $at, 'appId' => $app];
	}//end event()

	public function testAWeekWithoutEventsHasSevenZeroDaysAndNoTopApp(): void {
		$result = InstallActivity::installs(events: [], now: new DateTimeImmutable('2026-12-30T10:00:00+00:00'));

		$this->assertCount(7, $result['days']);
		$this->assertSame(['date' => '2026-12-24', 'count' => 0], $result['days'][0]);
		$this->assertSame(['date' => '2026-12-30', 'count' => 0], $result['days'][6]);
		$this->assertSame(0, $result['total']);
		$this->assertNull($result['topApp']);
	}//end testAWeekWithoutEventsHasSevenZeroDaysAndNoTopApp()

	public function testOnlyInstallsInsideTheWeekAreCountedPerDayAndPerApp(): void {
		$events = [
			$this->event('2026-12-30T08:00:00+00:00', 'notes'),
			$this->event('2026-12-30T09:30:00+00:00', 'notes'),
			$this->event('2026-12-28T12:00:00+00:00', 'deck'),
			$this->event('2026-12-24T00:30:00+00:00'),
			$this->event('2026-12-23T23:00:00+00:00', 'old'),
			$this->event('2026-12-30T08:00:00+00:00', 'notes', 'app-removed'),
			$this->event('not a date', 'broken'),
			['type' => 'app-installed', 'appId' => 'undated'],
		];

		$result = InstallActivity::installs(events: $events, now: new DateTimeImmutable('2026-12-30T10:00:00+00:00'));

		$counts = array_column($result['days'], 'count', 'date');
		$this->assertSame(1, $counts['2026-12-24']);
		$this->assertSame(1, $counts['2026-12-28']);
		$this->assertSame(2, $counts['2026-12-30']);
		$this->assertSame(0, $counts['2026-12-27']);
		$this->assertSame(4, $result['total']);
		$this->assertSame('notes', $result['topApp']);
	}//end testOnlyInstallsInsideTheWeekAreCountedPerDayAndPerApp()
}//end class
