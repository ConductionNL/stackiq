<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\IncidentTransition;
use OCA\Stackiq\Service\Environment\ProbeCheck;
use PHPUnit\Framework\TestCase;

/**
 * A probe result becomes the environment's workplace check, and only due,
 * unpaused probes run; two failed results then open an incident as REQ-EHB-004 states.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */
class ProbeCheckTest extends TestCase {

	private const ENV = '7f1c2d3e-4a5b-4c6d-8e7f-0a1b2c3d4e5f';

	public function testAResultBecomesTheWorkplaceCheck(): void {
		$row = (new ProbeCheck())->row(
			environment: ['uuid' => self::ENV, 'client' => 'client-1'],
			verdict: ['state' => 'ok', 'text' => 'HTTP 200'],
			latencyMs: 212,
			interval: 60,
			now: new DateTimeImmutable('2026-12-18T09:12:00+01:00')
		);
		$this->assertSame(
			[
				'environment'             => self::ENV,
				'service'                 => 'workplace',
				'state'                   => 'ok',
				'text'                    => 'HTTP 200',
				'checkedAt'               => '2026-12-18T09:12:00+01:00',
				'expectedIntervalMinutes' => 1,
				'client'                  => 'client-1',
				'latencyMs'               => 212,
			],
			$row
		);
	}//end testAResultBecomesTheWorkplaceCheck()

	public function testNoAnswerHasNoLatencyAndNoClientIsLeftOut(): void {
		$row = (new ProbeCheck())->row(
			environment: ['uuid' => self::ENV],
			verdict: ['state' => 'failed', 'text' => 'timeout after 10 s'],
			latencyMs: null,
			interval: 300,
			now: new DateTimeImmutable('2026-12-18T09:12:00+01:00')
		);
		$this->assertArrayNotHasKey('latencyMs', $row);
		$this->assertArrayNotHasKey('client', $row);
		$this->assertSame(5, $row['expectedIntervalMinutes']);
	}//end testNoAnswerHasNoLatencyAndNoClientIsLeftOut()

	public function testTheIntervalDefaultsAndHasAFloor(): void {
		$this->assertSame(60, (new ProbeCheck())->interval(interval: null));
		$this->assertSame(30, (new ProbeCheck())->interval(interval: 5));
		$this->assertSame(120, (new ProbeCheck())->interval(interval: 120));
	}//end testTheIntervalDefaultsAndHasAFloor()

	public function testOnlyDueUnpausedProbesRun(): void {
		$now   = new DateTimeImmutable('2026-12-18T09:12:00+00:00');
		$probe = ['url' => 'https://zuiddrecht.commonground.nu/status.php', 'intervalSeconds' => 60];
		$this->assertTrue((new ProbeCheck())->isDue(probe: $probe, checkedAt: null, now: $now));
		$this->assertTrue((new ProbeCheck())->isDue(probe: $probe, checkedAt: '2026-12-18T09:11:00+00:00', now: $now));
		$this->assertFalse((new ProbeCheck())->isDue(probe: $probe, checkedAt: '2026-12-18T09:11:30+00:00', now: $now));
		$this->assertFalse((new ProbeCheck())->isDue(probe: ['paused' => true] + $probe, checkedAt: null, now: $now));
		$this->assertFalse((new ProbeCheck())->isDue(probe: [], checkedAt: null, now: $now));
	}//end testOnlyDueUnpausedProbesRun()

	public function testTheCheckIdIsStablePerEnvironment(): void {
		$this->assertSame((new ProbeCheck())->checkId(environment: self::ENV), (new ProbeCheck())->checkId(environment: strtoupper(self::ENV)));
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (new ProbeCheck())->checkId(environment: self::ENV));
	}//end testTheCheckIdIsStablePerEnvironment()

	public function testTwoFailedProbeResultsOpenAnIncident(): void {
		$first  = (new ProbeCheck())->row(environment: ['uuid' => self::ENV], verdict: ['state' => 'failed', 'text' => 'HTTP 500'], latencyMs: 40, interval: 60, now: new DateTimeImmutable('2026-12-18T14:10:00+00:00'));
		$step1  = (new IncidentTransition())->decide(old: ['service' => 'workplace', 'state' => 'ok', 'checkedAt' => '2026-12-18T14:09:00+00:00'], new: $first, eventId: 'unused');
		$this->assertNull($step1['event']);

		$second = (new ProbeCheck())->row(environment: ['uuid' => self::ENV], verdict: ['state' => 'failed', 'text' => 'HTTP 500'], latencyMs: 41, interval: 60, now: new DateTimeImmutable('2026-12-18T14:11:00+00:00'));
		$step2  = (new IncidentTransition())->decide(old: $first + $step1['patch'], new: $second, eventId: 'incident-1');
		$this->assertSame('2026-12-18T14:10:00+00:00', $step2['event']['occurredAt']);
	}//end testTwoFailedProbeResultsOpenAnIncident()
}//end class
