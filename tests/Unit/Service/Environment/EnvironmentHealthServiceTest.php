<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\EnvironmentHealthService;
use PHPUnit\Framework\TestCase;

/**
 * The read side of environment health: stale checks, the period availability
 * and the last restore test.
 *
 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-002-a-check-past-its-interval-reads-as-stale-never-as-passing
 */
class EnvironmentHealthServiceTest extends TestCase {

	private function workplace(string $checkedAt): array {
		return ['service' => 'workplace', 'state' => 'ok', 'text' => '212 ms', 'latencyMs' => 212, 'checkedAt' => $checkedAt, 'expectedIntervalMinutes' => 5];
	}//end workplace()

	public function testTheFeedStopsAndTheCheckReadsStaleWithItsLastResult(): void {
		$read = EnvironmentHealthService::readCheck(
			check: $this->workplace(checkedAt: '2026-12-13T09:12:00+01:00'),
			now: new DateTimeImmutable('2026-12-13T09:40:00+01:00')
		);
		$this->assertSame('stale', $read['state']);
		$this->assertSame('ok', $read['storedState']);
		$this->assertSame('2026-12-13T09:12:00+01:00', $read['lastResultAt']);
	}//end testTheFeedStopsAndTheCheckReadsStaleWithItsLastResult()

	public function testACheckWithinTwiceItsIntervalKeepsItsState(): void {
		$read = EnvironmentHealthService::readCheck(
			check: $this->workplace(checkedAt: '2026-12-13T09:12:00+01:00'),
			now: new DateTimeImmutable('2026-12-13T09:22:00+01:00')
		);
		$this->assertSame('ok', $read['state'], 'exactly twice the interval is not yet stale');
	}//end testACheckWithinTwiceItsIntervalKeepsItsState()

	public function testACheckWithoutAPositiveIntervalNeverGoesStale(): void {
		$check = ['expectedIntervalMinutes' => 0] + $this->workplace(checkedAt: '2026-12-13T09:12:00+01:00');
		$read  = EnvironmentHealthService::readCheck(check: $check, now: new DateTimeImmutable('2026-12-13T12:00:00+01:00'));
		$this->assertSame('ok', $read['state'], 'a zero interval says nothing about freshness');
	}//end testACheckWithoutAPositiveIntervalNeverGoesStale()

	public function testACheckWithoutATimeIsUnknown(): void {
		$this->assertSame('unknown', EnvironmentHealthService::readCheck(check: ['state' => 'ok'], now: new DateTimeImmutable())['state']);
	}//end testACheckWithoutATimeIsUnknown()

	/**
	 * Thirty recorded days from 13 November to 12 December, down 50 minutes on 26 November.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function thirtyDays(): array {
		$days = [];
		for ($day = new DateTimeImmutable('2026-11-13'); $day <= new DateTimeImmutable('2026-12-12'); $day = $day->modify('+1 day')) {
			$days[] = ['date' => $day->format('Y-m-d'), 'uptimePercent' => 100, 'downMinutes' => 0, 'incidents' => []];
		}

		$days[13] = ['date' => '2026-11-26', 'uptimePercent' => 96.53, 'downMinutes' => 50, 'incidents' => [['startedAt' => '2026-11-26T14:10:00+01:00', 'minutes' => 50, 'text' => 'Storing zoekserver']]];

		return $days;
	}//end thirtyDays()

	public function testOneOutageInThirtyDaysIs9988(): void {
		$period = EnvironmentHealthService::period(days: $this->thirtyDays(), from: new DateTimeImmutable('2026-11-13'), to: new DateTimeImmutable('2026-12-12'));
		$this->assertSame(30, $period['days']);
		$this->assertSame(30, $period['knownDays']);
		$this->assertSame(99.88, $period['uptimePercent']);
		$this->assertSame(50, $period['downMinutes']);
		$this->assertCount(1, $period['incidents']);
		$this->assertSame(['startedAt' => '2026-11-26T14:10:00+01:00', 'minutes' => 50, 'text' => 'Storing zoekserver', 'date' => '2026-11-26'], $period['incidents'][0]);
	}//end testOneOutageInThirtyDaysIs9988()

	public function testADayWithoutARecordIsUnknownAndNotCountedAsUp(): void {
		$days = $this->thirtyDays();
		unset($days[0]);
		$period = EnvironmentHealthService::period(days: array_values($days), from: new DateTimeImmutable('2026-11-13'), to: new DateTimeImmutable('2026-12-12'));
		$this->assertSame(['2026-11-13'], $period['unknownDays']);
		$this->assertSame(29, $period['knownDays']);
		$this->assertSame(99.88, $period['uptimePercent'], '29 known days, 50 minutes down: 99.88');
	}//end testADayWithoutARecordIsUnknownAndNotCountedAsUp()

	public function testAPeriodWithoutRecordsHasNoFigure(): void {
		$period = EnvironmentHealthService::period(days: [], from: new DateTimeImmutable('2026-12-01'), to: new DateTimeImmutable('2026-12-07'));
		$this->assertNull($period['uptimePercent']);
		$this->assertCount(7, $period['unknownDays']);
	}//end testAPeriodWithoutRecordsHasNoFigure()

	public function testAPlatformDayWithOnlyAPercentageIsWeighedByIt(): void {
		$period = EnvironmentHealthService::period(
			days: [['date' => '2026-12-01', 'uptimePercent' => 99.5, 'basis' => 'platform']],
			from: new DateTimeImmutable('2026-12-01'),
			to: new DateTimeImmutable('2026-12-01')
		);
		$this->assertSame(99.5, $period['uptimePercent']);
		$this->assertSame(7, $period['downMinutes']);
	}//end testAPlatformDayWithOnlyAPercentageIsWeighedByIt()

	/**
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-005-b-each-back-up-run-is-recorded-with-its-result
	 */
	public function testTheLastRestoreTestIsTheNewestOfItsKind(): void {
		$runs = [
			['kind' => 'restore-test', 'startedAt' => '2026-10-03T02:00:00+02:00', 'result' => 'failed'],
			['kind' => 'restore-test', 'startedAt' => '2026-11-03T02:00:00+01:00', 'result' => 'succeeded'],
			['kind' => 'daily', 'startedAt' => '2026-12-12T02:00:00+01:00', 'result' => 'succeeded'],
		];
		$last = EnvironmentHealthService::newest(runs: $runs, kind: 'restore-test');
		$this->assertSame(['2026-11-03T02:00:00+01:00', 'succeeded'], [$last['startedAt'], $last['result']]);
		$this->assertSame('daily', EnvironmentHealthService::newest(runs: $runs, kind: null)['kind']);
		$this->assertNull(EnvironmentHealthService::newest(runs: [], kind: 'restore-test'));
	}//end testTheLastRestoreTestIsTheNewestOfItsKind()
}//end class
