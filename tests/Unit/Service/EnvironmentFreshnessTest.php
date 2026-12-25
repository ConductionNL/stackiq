<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\EnvironmentFreshness;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-003-every-source-has-an-interval-and-late-data-reads-as-stale
 */
class EnvironmentFreshnessTest extends TestCase {

	public function testTheInstanceStopsAnswering(): void {
		$read = (new EnvironmentFreshness())->ofEnvironment(
			environment: ['kind' => 'instance', 'lastReportedAt' => '2026-12-14T08:00:00+01:00', 'reportSource' => 'instance'],
			now: new DateTimeImmutable('2026-12-14T10:30:00+01:00')
		);

		$this->assertTrue($read['stale']);
		$this->assertSame('2026-12-14T08:00:00+01:00', $read['lastReportedAt']);
		$this->assertSame(120, $read['staleAfterMinutes']);
	}//end testTheInstanceStopsAnswering()

	public function testInventoryWithinTwoHoursIsCurrent(): void {
		$read = (new EnvironmentFreshness())->ofEnvironment(
			environment: ['kind' => 'platform', 'lastReportedAt' => '2026-12-14T08:31:00+01:00'],
			now: new DateTimeImmutable('2026-12-14T10:30:00+01:00')
		);

		$this->assertFalse($read['stale']);
		$this->assertSame('platform', $read['source']);
	}//end testInventoryWithinTwoHoursIsCurrent()

	public function testLimitsPerSource(): void {
		$now = new DateTimeImmutable('2026-12-14T12:00:00+00:00');

		$this->assertFalse((new EnvironmentFreshness())->read('2026-12-14T11:51:00+00:00', 'check', $now)['stale']);
		$this->assertTrue((new EnvironmentFreshness())->read('2026-12-14T11:49:00+00:00', 'check', $now)['stale']);
		$this->assertFalse((new EnvironmentFreshness())->read('2026-12-13T10:01:00+00:00', 'backup', $now)['stale']);
		$this->assertTrue((new EnvironmentFreshness())->read('2026-12-13T09:59:00+00:00', 'backup', $now)['stale']);
		$this->assertFalse((new EnvironmentFreshness())->read('2026-12-07T12:01:00+00:00', 'self-report', $now)['stale']);
		$this->assertTrue((new EnvironmentFreshness())->read('2026-12-06T11:59:00+00:00', 'self-report', $now)['stale']);
	}//end testLimitsPerSource()

	public function testExactlyTheLimitIsStillCurrent(): void {
		$now = new DateTimeImmutable('2026-12-14T12:00:00+00:00');

		$this->assertFalse((new EnvironmentFreshness())->read('2026-12-14T11:50:00+00:00', 'check', $now)['stale']);
		$this->assertTrue((new EnvironmentFreshness())->read('2026-12-14T11:49:59+00:00', 'check', $now)['stale']);
	}//end testExactlyTheLimitIsStillCurrent()

	public function testSelfHostedIsJudgedByItsReport(): void {
		$this->assertSame('self-report', (new EnvironmentFreshness())->sourceOf(environment: ['kind' => 'self-hosted']));
	}//end testSelfHostedIsJudgedByItsReport()

	public function testNoTimeIsStaleAndManualNeverIs(): void {
		$now = new DateTimeImmutable('2026-12-14T12:00:00+00:00');

		$this->assertTrue((new EnvironmentFreshness())->ofEnvironment(environment: ['kind' => 'instance'], now: $now)['stale']);
		$this->assertTrue((new EnvironmentFreshness())->read('not a date', 'instance', $now)['stale']);
		$manual = (new EnvironmentFreshness())->read(null, null, $now);
		$this->assertFalse($manual['stale']);
		$this->assertNull($manual['staleAfterMinutes']);
	}//end testNoTimeIsStaleAndManualNeverIs()

	public function testStampSetsTimeAndSource(): void {
		$row = (new EnvironmentFreshness())->stamp(row: ['nextcloudVersion' => '31.0.4'], source: 'self-report', now: new DateTimeImmutable('2026-12-14T09:00:00+00:00'));

		$this->assertSame(['nextcloudVersion' => '31.0.4', 'lastReportedAt' => '2026-12-14T09:00:00+00:00', 'reportSource' => 'self-report'], $row);
	}//end testStampSetsTimeAndSource()
}//end class
