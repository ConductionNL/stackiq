<?php

/**
 * Stale data reads as stale, never as passing.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-003-every-source-has-an-interval-and-late-data-reads-as-stale
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\Freshness;
use PHPUnit\Framework\TestCase;

/**
 * REQ-EHB-002 and REQ-ESF-003.
 */
class FreshnessTest extends TestCase {

	/**
	 * Scenario "The feed stops": a five-minute check from 09.12 read at 09.40 is stale, last result 09.12.
	 *
	 * @return void
	 */
	public function testTheFeedStops(): void {
		$check = Freshness::check(
			check: ['service' => 'workplace', 'state' => 'ok', 'checkedAt' => '2026-12-12T09:12:00+01:00', 'expectedIntervalMinutes' => 5],
			now: new DateTimeImmutable('2026-12-12T09:40:00+01:00')
		);

		$this->assertSame('stale', $check['state']);
		$this->assertSame('stale', $check['freshness']);
		$this->assertSame('2026-12-12T09:12:00+01:00', $check['lastResultAt']);
	}//end testTheFeedStops()

	/**
	 * A check within twice its interval keeps its state.
	 *
	 * @return void
	 */
	public function testARecentCheckKeepsItsState(): void {
		$check = Freshness::check(
			check: ['state' => 'ok', 'checkedAt' => '2026-12-12T09:12:00+01:00', 'expectedIntervalMinutes' => 5],
			now: new DateTimeImmutable('2026-12-12T09:20:00+01:00')
		);

		$this->assertSame('ok', $check['state']);
		$this->assertSame('current', $check['freshness']);
	}//end testARecentCheckKeepsItsState()

	/**
	 * Scenario "The instance stops answering": an inventory of 08.00 read at 10.30 is stale; a self-hosted report lasts 8 days.
	 *
	 * @return void
	 */
	public function testTheInstanceStopsAnswering(): void {
		$now = new DateTimeImmutable('2026-12-12T10:30:00+01:00');
		$this->assertSame('stale', Freshness::inventory(environment: ['reportSource' => 'instance', 'lastReportedAt' => '2026-12-12T08:00:00+01:00'], now: $now));
		$this->assertSame('current', Freshness::inventory(environment: ['reportSource' => 'self-report', 'lastReportedAt' => '2026-12-08T08:00:00+01:00'], now: $now));
		$this->assertSame('manual', Freshness::inventory(environment: [], now: $now));
	}//end testTheInstanceStopsAnswering()

	/**
	 * A missing or broken time is stale.
	 *
	 * @return void
	 */
	public function testAMissingTimeIsStale(): void {
		$this->assertSame('stale', Freshness::freshness(at: '', limitMinutes: 10, now: new DateTimeImmutable()));
		$this->assertSame('stale', Freshness::freshness(at: 'not a time', limitMinutes: 10, now: new DateTimeImmutable()));
	}//end testAMissingTimeIsStale()
}//end class
