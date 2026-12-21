<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\Stackiq\EventListener\EnvironmentIncidentListener;
use OCA\Stackiq\Service\Environment\IncidentTransition;
use PHPUnit\Framework\TestCase;

/**
 * An outage and its recovery: two failed workplace results from 14.10 on
 * 26 November, passing again at 15.00, give one incident from 14.10 of 50 minutes.
 *
 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-004-an-outage-is-logged-as-an-incident-event
 */
class IncidentTransitionTest extends TestCase {

	private const EVENT = '5a4b3c2d-1e0f-4a9b-8c7d-6e5f4a3b2c1d';

	private function probe(string $state, string $at, array $extra = []): array {
		return ['service' => 'workplace', 'state' => $state, 'checkedAt' => $at] + $extra;
	}//end probe()

	public function testAnOutageAndItsRecovery(): void {
		$ok     = $this->probe(state: 'ok', at: '2026-11-26T14:05:00+01:00');
		$first  = $this->probe(state: 'failed', at: '2026-11-26T14:10:00+01:00');
		$step1  = (new IncidentTransition())->decide(old: $ok, new: $first, eventId: 'unused');
		$this->assertNull($step1['event'], 'one failure is no incident yet');
		$this->assertSame('2026-11-26T14:10:00+01:00', $step1['patch']['failingSince']);

		$stored = $first + $step1['patch'];
		$second = $this->probe(state: 'failed', at: '2026-11-26T14:15:00+01:00');
		$step2  = (new IncidentTransition())->decide(old: $stored, new: $second, eventId: self::EVENT);
		$this->assertSame(
			['uuid' => self::EVENT, 'type' => 'incident', 'tone' => 'incident', 'label' => 'Workplace outage', 'occurredAt' => '2026-11-26T14:10:00+01:00'],
			$step2['event']
		);
		$this->assertSame(self::EVENT, $step2['patch']['incidentEvent']);

		$stored = $second + $step2['patch'];
		$third  = $this->probe(state: 'failed', at: '2026-11-26T14:20:00+01:00');
		$step3  = (new IncidentTransition())->decide(old: $stored, new: $third, eventId: 'other');
		$this->assertNull($step3['event'], 'a third failure opens no second incident');
		$this->assertSame(['failingSince' => '2026-11-26T14:10:00+01:00', 'incidentEvent' => self::EVENT], $step3['patch']);

		$stored = $third + $step3['patch'];
		$back   = (new IncidentTransition())->decide(old: $stored, new: $this->probe(state: 'ok', at: '2026-11-26T15:00:00+01:00'), eventId: 'other');
		$this->assertSame(['failingSince' => '', 'incidentEvent' => ''], $back['patch']);
		$this->assertSame(self::EVENT, $back['event']['uuid'], 'the same event gets its duration');
		$this->assertSame(50, $back['event']['durationMinutes']);
		$this->assertSame('Workplace outage, 50 minutes', $back['event']['label']);
		$this->assertSame('2026-11-26T14:10:00+01:00', $back['event']['occurredAt']);
	}//end testAnOutageAndItsRecovery()

	public function testOneFailureThatRecoversLeavesNoIncident(): void {
		$stored = $this->probe(state: 'failed', at: '2026-11-26T14:10:00+01:00', extra: ['failingSince' => '2026-11-26T14:10:00+01:00']);
		$back   = (new IncidentTransition())->decide(old: $stored, new: $this->probe(state: 'ok', at: '2026-11-26T14:15:00+01:00'), eventId: self::EVENT);
		$this->assertNull($back['event']);
		$this->assertSame(['failingSince' => '', 'incidentEvent' => ''], $back['patch']);
	}//end testOneFailureThatRecoversLeavesNoIncident()

	public function testOtherServicesAndUnknownResultsChangeNothing(): void {
		$failed = ['service' => 'mail', 'state' => 'failed', 'checkedAt' => '2026-11-26T14:10:00+01:00'];
		$this->assertSame(['patch' => [], 'event' => null], (new IncidentTransition())->decide(old: $failed, new: $failed, eventId: self::EVENT));
		$this->assertSame(
			['patch' => [], 'event' => null],
			(new IncidentTransition())->decide(old: $this->probe(state: 'failed', at: 'x'), new: $this->probe(state: 'unknown', at: 'y'), eventId: self::EVENT)
		);
	}//end testOtherServicesAndUnknownResultsChangeNothing()

	public function testTheListenerMakesVersionFourUuids(): void {
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', EnvironmentIncidentListener::uuid());
	}//end testTheListenerMakesVersionFourUuids()

	public function testARecoveryWithoutAReadableTimeClosesTheIncidentWithoutADuration(): void {
		$open = $this->probe(state: 'failed', at: '2026-11-26T14:15:00+01:00', extra: ['failingSince' => '2026-11-26T14:10:00+01:00', 'incidentEvent' => self::EVENT]);

		foreach (['not a time', ''] as $at) {
			$back = (new IncidentTransition())->decide(old: $open, new: $this->probe(state: 'warning', at: $at), eventId: 'other');
			$this->assertSame(['failingSince' => '', 'incidentEvent' => ''], $back['patch'], $at);
			$this->assertSame('Workplace outage', $back['event']['label'], $at);
			$this->assertArrayNotHasKey('durationMinutes', $back['event']);
		}
	}//end testARecoveryWithoutAReadableTimeClosesTheIncidentWithoutADuration()
}//end class
