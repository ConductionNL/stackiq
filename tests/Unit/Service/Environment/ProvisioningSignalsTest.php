<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\ProvisioningSignals;
use PHPUnit\Framework\TestCase;

/**
 * Tests that one reading of the pull request, Argo and the install answers the questions the status decision asks.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md
 */
class ProvisioningSignalsTest extends TestCase {
	private const NOW = '2026-12-28T12:00:00+00:00';

	/**
	 * A reading.
	 *
	 * @param array      $pr        The pull request.
	 * @param array|null $argo      Argo's reading, null when it does not know the environment.
	 * @param bool|null  $installed Whether the instance reports installed, null when unknown.
	 *
	 * @return ProvisioningSignals
	 */
	private function signals(array $pr = [], ?array $argo = null, ?bool $installed = null): ProvisioningSignals {
		return new ProvisioningSignals($pr, $argo, $installed, new DateTimeImmutable(self::NOW));
	}//end signals()

	/**
	 * The pull request state is text, empty when it has none; its number counts only as an integer.
	 *
	 * @return void
	 */
	public function testThePullRequestStateAndNumber(): void {
		$this->assertSame('merged', $this->signals(['state' => 'merged', 'number' => 12])->prState());
		$this->assertSame(['pullRequest' => 12], $this->signals(['number' => 12])->prNumber());
		$this->assertSame('', $this->signals()->prState());
		$this->assertSame([], $this->signals(['number' => '12'])->prNumber());
		$this->assertSame([], $this->signals()->prNumber());
	}//end testThePullRequestStateAndNumber()

	/**
	 * Argo is known only when it answered, and degraded only for the Degraded health.
	 *
	 * @return void
	 */
	public function testArgoIsKnownAndDegraded(): void {
		$this->assertFalse($this->signals()->argoKnows());
		$this->assertTrue($this->signals([], [])->argoKnows());
		$this->assertTrue($this->signals([], ['health' => 'Degraded'])->isDegraded());
		$this->assertFalse($this->signals([], ['health' => 'Healthy'])->isDegraded());
		$this->assertFalse($this->signals()->isDegraded());
	}//end testArgoIsKnownAndDegraded()

	/**
	 * An environment is live only when Argo is Healthy and Synced and the instance reports installed.
	 *
	 * @return void
	 */
	public function testLiveNeedsHealthySyncedAndInstalled(): void {
		$argo = ['health' => 'Healthy', 'sync' => 'Synced'];
		$this->assertTrue($this->signals([], $argo, true)->isLive());
		$this->assertFalse($this->signals([], $argo, false)->isLive());
		$this->assertFalse($this->signals([], $argo, null)->isLive());
		$this->assertFalse($this->signals([], ['health' => 'Healthy', 'sync' => 'OutOfSync'], true)->isLive());
		$this->assertFalse($this->signals([], ['health' => 'Progressing', 'sync' => 'Synced'], true)->isLive());
		$this->assertFalse($this->signals(installed: true)->isLive());
	}//end testLiveNeedsHealthySyncedAndInstalled()

	/**
	 * The stamp is the reading's time, and the seconds since a moment count from it; unreadable moments count as 0.
	 *
	 * @return void
	 */
	public function testTheStampAndTheSecondsSince(): void {
		$signals = $this->signals();
		$this->assertSame(self::NOW, $signals->stamp());
		$this->assertSame(3600, $signals->since('2026-12-28T11:00:00+00:00'));
		$this->assertSame(-60, $signals->since('2026-12-28T12:01:00+00:00'));
		$this->assertSame(0, $signals->since(''));
		$this->assertSame(0, $signals->since(null));
		$this->assertSame(0, $signals->since(12345));
		$this->assertSame(0, $signals->since('not a date'));
	}//end testTheStampAndTheSecondsSince()
}//end class
