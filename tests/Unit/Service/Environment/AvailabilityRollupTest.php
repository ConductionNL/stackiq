<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Stackiq\Service\Environment\AvailabilityRollup;
use OCA\Stackiq\Service\Environment\EnvironmentHealthService;
use OCA\Stackiq\Service\Environment\IncidentTransition;
use PHPUnit\Framework\TestCase;

/**
 * The daily roll-up from workplace results to availabilityDay (task 3): a
 * 5-minute probe that failed from 14.10 to 14.55 on 26 November writes a day of
 * 50 minutes down, and thirty such days read as 99,88% (REQ-EHB-003).
 *
 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
 */
class AvailabilityRollupTest extends TestCase {

	private function probe(string $state, string $at): array {
		return ['service' => 'workplace', 'state' => $state, 'checkedAt' => $at, 'expectedIntervalMinutes' => 5, 'environment' => 'env-1'];
	}//end probe()

	/**
	 * Feed one day of 5-minute results through count(), the way the listener stores them.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>|null} The stored check, and the day the next date closed.
	 */
	private function feedTheTwentySixth(): array {
		$stored = [];
		$start  = new DateTimeImmutable('2026-11-26T00:00:00Z');
		for ($i = 0; $i < 288; $i++) {
			$at    = $start->modify('+'.($i * 5).' minutes');
			$state = 'ok';
			if ($at >= new DateTimeImmutable('2026-11-26T14:10:00Z') && $at < new DateTimeImmutable('2026-11-26T15:00:00Z')) {
				$state = 'failed';
			}

			$new      = $this->probe(state: $state, at: $at->format(DATE_ATOM));
			$decision = (new AvailabilityRollup())->count(old: $stored, new: $new);
			$this->assertNull($decision['closed'], 'no day closes within the day');
			$stored = $new + $decision['patch'];
		}

		$next     = $this->probe(state: 'ok', at: '2026-11-27T00:00:00+00:00');
		$decision = (new AvailabilityRollup())->count(old: $stored, new: $next);

		return [$next + $decision['patch'], $decision['closed']];
	}//end feedTheTwentySixth()

	public function testTheFirstResultOfTheNextDayClosesTheDay(): void {
		[$stored, $closed] = $this->feedTheTwentySixth();

		$this->assertSame(['date' => '2026-11-26', 'samples' => 288, 'failed' => 10, 'interval' => 5], $closed);
		$this->assertSame('2026-11-27', $stored['dayDate']);
		$this->assertSame(1, $stored['daySamples']);
		$this->assertSame(0, $stored['dayFailedSamples']);
	}//end testTheFirstResultOfTheNextDayClosesTheDay()

	public function testTheClosedDayIsFiftyMinutesDownWithItsIncident(): void {
		[, $closed] = $this->feedTheTwentySixth();
		$events = [
			['type' => 'incident', 'label' => 'Workplace outage, 50 minutes', 'occurredAt' => '2026-11-26T14:10:00+00:00', 'durationMinutes' => 50],
			['type' => 'incident', 'label' => 'Workplace outage, 5 minutes', 'occurredAt' => '2026-11-25T09:00:00+00:00', 'durationMinutes' => 5],
			['type' => 'appsChanged', 'label' => 'Deck installed', 'occurredAt' => '2026-11-26T10:00:00+00:00'],
		];

		$day = (new AvailabilityRollup())->day(closed: $closed, incidents: $events);

		$this->assertSame(
			[
				'date'          => '2026-11-26',
				'uptimePercent' => 96.53,
				'downMinutes'   => 50,
				'incidents'     => [['startedAt' => '2026-11-26T14:10:00+00:00', 'minutes' => 50, 'text' => 'Workplace outage, 50 minutes']],
				'basis'         => 'probe',
			],
			$day
		);
	}//end testTheClosedDayIsFiftyMinutesDownWithItsIncident()

	public function testThirtyRolledUpDaysReadAsTheSpecSays(): void {
		[, $closed] = $this->feedTheTwentySixth();
		$days       = [];
		$date       = new DateTimeImmutable('2026-11-13', new DateTimeZone('UTC'));
		for ($i = 0; $i < 30; $i++) {
			$failed = 0;
			if ($date->format('Y-m-d') === '2026-11-26') {
				$failed = $closed['failed'];
			}

			$days[] = (new AvailabilityRollup())->day(closed: ['date' => $date->format('Y-m-d'), 'samples' => 288, 'failed' => $failed, 'interval' => 5], incidents: []);
			$date   = $date->modify('+1 day');
		}

		$period = EnvironmentHealthService::period(days: $days, from: new DateTimeImmutable('2026-11-13'), to: new DateTimeImmutable('2026-12-12'));

		$this->assertSame(99.88, $period['uptimePercent']);
		$this->assertSame(50, $period['downMinutes']);
	}//end testThirtyRolledUpDaysReadAsTheSpecSays()

	public function testTheSameResultSavedAgainCountsNothing(): void {
		$stored = $this->probe(state: 'failed', at: '2026-11-26T14:10:00+00:00') + ['dayDate' => '2026-11-26', 'daySamples' => 5, 'dayFailedSamples' => 1];

		$this->assertSame(['patch' => [], 'closed' => null], (new AvailabilityRollup())->count(old: $stored, new: $stored + AvailabilityRollup::EMPTY_COUNTERS));
	}//end testTheSameResultSavedAgainCountsNothing()

	public function testALateResultForAnEarlierDayIsLeftAlone(): void {
		$stored = $this->probe(state: 'ok', at: '2026-11-27T00:05:00+00:00') + ['dayDate' => '2026-11-27', 'daySamples' => 2, 'dayFailedSamples' => 0];
		$late   = $this->probe(state: 'failed', at: '2026-11-26T23:55:00+00:00');

		$this->assertSame(['patch' => [], 'closed' => null], (new AvailabilityRollup())->count(old: $stored, new: $late));
	}//end testALateResultForAnEarlierDayIsLeftAlone()

	public function testOtherServicesAreNotCounted(): void {
		$mail = ['service' => 'mail', 'state' => 'failed', 'checkedAt' => '2026-11-26T14:10:00+00:00'];

		$this->assertSame(['patch' => [], 'closed' => null], (new AvailabilityRollup())->count(old: [], new: $mail));
	}//end testOtherServicesAreNotCounted()

	public function testTheDayIsTheUtcDate(): void {
		$decision = (new AvailabilityRollup())->count(old: [], new: $this->probe(state: 'ok', at: '2026-11-27T00:30:00+01:00'));

		$this->assertSame('2026-11-26', $decision['patch']['dayDate']);
	}//end testTheDayIsTheUtcDate()

	public function testTheDailyJobClosesYesterdayOfAQuietCheck(): void {
		$quiet = $this->probe(state: 'ok', at: '2026-11-26T23:55:00+00:00') + ['dayDate' => '2026-11-26', 'daySamples' => 288, 'dayFailedSamples' => 3];

		$this->assertSame(['date' => '2026-11-26', 'samples' => 288, 'failed' => 3, 'interval' => 5], (new AvailabilityRollup())->stale(check: $quiet, today: '2026-11-27'));
		$this->assertNull((new AvailabilityRollup())->stale(check: $quiet, today: '2026-11-26'), 'today is still being counted');
		$this->assertNull((new AvailabilityRollup())->stale(check: AvailabilityRollup::EMPTY_COUNTERS + $quiet, today: '2026-11-27'), 'nothing counted, nothing to close');
	}//end testTheDailyJobClosesYesterdayOfAQuietCheck()

	public function testADayIsNeverMoreThanADayDown(): void {
		$day = (new AvailabilityRollup())->day(closed: ['date' => '2026-11-26', 'samples' => 300, 'failed' => 300, 'interval' => 5], incidents: []);

		$this->assertSame(1440, $day['downMinutes']);
		$this->assertEquals(0.0, $day['uptimePercent']);
	}//end testADayIsNeverMoreThanADayDown()

	public function testAResaveOfAFailedCheckOpensNoIncident(): void {
		$stored = ['service' => 'workplace', 'state' => 'failed', 'checkedAt' => '2026-11-26T23:55:00+00:00', 'failingSince' => '2026-11-26T23:55:00+00:00', 'incidentEvent' => ''];

		$this->assertSame(
			['patch' => [], 'event' => null],
			(new IncidentTransition())->decide(old: $stored, new: $stored + AvailabilityRollup::EMPTY_COUNTERS, eventId: 'unused')
		);
	}//end testAResaveOfAFailedCheckOpensNoIncident()

	public function testOnlyTheWorkplaceCheckHasADayToClose(): void {
		$backup = ['service' => 'backup', 'state' => 'ok', 'dayDate' => '2026-11-26', 'daySamples' => 288, 'dayFailedSamples' => 0];

		$this->assertNull((new AvailabilityRollup())->stale(check: $backup, today: '2026-11-27'));
	}//end testOnlyTheWorkplaceCheckHasADayToClose()

	public function testANonTextDayDateCountsAsNoDay(): void {
		$broken = ['service' => 'workplace', 'state' => 'ok', 'dayDate' => 1, 'daySamples' => 288, 'dayFailedSamples' => 0];

		$this->assertNull((new AvailabilityRollup())->stale(check: $broken, today: '2026-11-27'));
	}//end testANonTextDayDateCountsAsNoDay()

	public function testAnUnreadableTimeHasNoDate(): void {
		$this->assertNull((new AvailabilityRollup())->dateOf(time: 'not a time'));
		$this->assertSame([], (new AvailabilityRollup())->incidentsOn(date: '2026-11-26', events: [['type' => 'incident', 'occurredAt' => 'yesterday-ish']]));
	}//end testAnUnreadableTimeHasNoDate()
}//end class
