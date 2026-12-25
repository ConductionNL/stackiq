<?php

/**
 * Tests for the provisioning status flow.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\ProvisioningSignals;
use OCA\Stackiq\Service\Environment\ProvisioningStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The status flow of design D2.
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
 */
#[CoversClass(ProvisioningStatus::class)]
#[CoversClass(ProvisioningSignals::class)]
class ProvisioningStatusTest extends TestCase {

	private const NOW = '2026-12-23T12:00:00+00:00';

	/**
	 * Decide with a fixed time.
	 *
	 * @param array<string, mixed> $request The request.
	 * @param array<string, mixed> $signals The signals.
	 * @param string               $now     The time.
	 *
	 * @return array<string, mixed>
	 */
	private function decide(array $request, array $signals, string $now=self::NOW): array {
		$reading = new ProvisioningSignals(
			pr: (array) ($signals['pr'] ?? []),
			argo: ($signals['argo'] ?? null),
			installed: ($signals['installed'] ?? null),
			now: new DateTimeImmutable($now)
		);
		return (new ProvisioningStatus())->decide(request: $request, signals: $reading);
	}

	/**
	 * Scenario "The portal opens the PR": requested with PR 812 is pr-open and shows 812.
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-002-the-portal-writes-the-tenant-file-stackiq-never-does
	 *
	 * @return void
	 */
	public function testAnOpenPullRequestMovesTheRequestToPrOpen(): void {
		$patch = $this->decide(request: ['status' => 'requested'], signals: ['pr' => ['state' => 'open', 'number' => 812]]);

		self::assertSame(['status' => 'pr-open', 'pullRequest' => 812], $patch);
	}

	/**
	 * A number without a state still means the portal opened the PR.
	 *
	 * @return void
	 */
	public function testAPullRequestNumberAloneMeansPrOpen(): void {
		$patch = $this->decide(request: ['status' => 'requested'], signals: ['pr' => ['number' => 9]]);

		self::assertSame('pr-open', $patch['status']);
	}

	/**
	 * Scenario "A closed PR fails the request".
	 *
	 * @return void
	 */
	public function testAClosedPullRequestFailsTheRequest(): void {
		$patch = $this->decide(request: ['status' => 'pr-open', 'pullRequest' => 812], signals: ['pr' => ['state' => 'closed', 'number' => 812]]);

		self::assertSame(['status' => 'failed', 'reason' => 'pull request closed'], $patch);
	}

	/**
	 * A merged PR approves the request and stamps the time.
	 *
	 * @return void
	 */
	public function testAMergedPullRequestApproves(): void {
		$patch = $this->decide(request: ['status' => 'pr-open', 'pullRequest' => 812], signals: ['pr' => ['state' => 'merged', 'number' => 812]]);

		self::assertSame(['status' => 'approved', 'approvedAt' => self::NOW], $patch);
	}

	/**
	 * Argo having the application, not yet Healthy and Synced, is syncing.
	 *
	 * @return void
	 */
	public function testArgoNotYetHealthyIsSyncing(): void {
		$patch = $this->decide(
			request: ['status' => 'approved', 'approvedAt' => self::NOW],
			signals: ['pr' => ['state' => 'merged'], 'argo' => ['health' => 'Progressing', 'sync' => 'OutOfSync']]
		);

		self::assertSame(['status' => 'syncing'], $patch);
	}

	/**
	 * Scenario "The environment becomes ready": Healthy, Synced and installed true.
	 *
	 * @return void
	 */
	public function testHealthySyncedAndInstalledIsReady(): void {
		$patch = $this->decide(
			request: ['status' => 'syncing', 'approvedAt' => self::NOW],
			signals: ['argo' => ['health' => 'Healthy', 'sync' => 'Synced'], 'installed' => true]
		);

		self::assertSame(['status' => 'ready', 'readyAt' => self::NOW], $patch);
	}

	/**
	 * Healthy and Synced while status.php does not answer installed is not ready yet.
	 *
	 * @return void
	 */
	public function testHealthyWithoutTheProbeIsNotReady(): void {
		$patch = $this->decide(
			request: ['status' => 'syncing', 'approvedAt' => self::NOW],
			signals: ['argo' => ['health' => 'Healthy', 'sync' => 'Synced'], 'installed' => false]
		);

		self::assertSame([], $patch);
	}

	/**
	 * The first Degraded reading only marks since when.
	 *
	 * @return void
	 */
	public function testTheFirstDegradedReadingMarksTheTime(): void {
		$patch = $this->decide(
			request: ['status' => 'syncing', 'approvedAt' => self::NOW],
			signals: ['argo' => ['health' => 'Degraded', 'sync' => 'Synced']]
		);

		self::assertSame(['degradedSince' => self::NOW], $patch);
	}

	/**
	 * Degraded for 30 minutes fails the request.
	 *
	 * @return void
	 */
	public function testDegradedForThirtyMinutesFails(): void {
		$patch = $this->decide(
			request: ['status' => 'syncing', 'approvedAt' => '2026-12-23T11:00:00+00:00', 'degradedSince' => '2026-12-23T11:30:00+00:00'],
			signals: ['argo' => ['health' => 'Degraded', 'sync' => 'Synced']]
		);

		self::assertSame(['status' => 'failed', 'reason' => 'Argo reports the application Degraded for 30 minutes'], $patch);
	}

	/**
	 * Degraded for 29 minutes is still syncing.
	 *
	 * @return void
	 */
	public function testDegradedForLessThanThirtyMinutesWaits(): void {
		$patch = $this->decide(
			request: ['status' => 'syncing', 'approvedAt' => '2026-12-23T11:00:00+00:00', 'degradedSince' => '2026-12-23T11:31:00+00:00'],
			signals: ['argo' => ['health' => 'Degraded', 'sync' => 'Synced']]
		);

		self::assertSame([], $patch);
	}

	/**
	 * Leaving Degraded clears the mark.
	 *
	 * @return void
	 */
	public function testRecoveringClearsTheDegradedMark(): void {
		$patch = $this->decide(
			request: ['status' => 'syncing', 'approvedAt' => self::NOW, 'degradedSince' => self::NOW],
			signals: ['argo' => ['health' => 'Progressing', 'sync' => 'Synced']]
		);

		self::assertSame(['degradedSince' => null], $patch);
	}

	/**
	 * No ready within 2 hours of approval fails the request.
	 *
	 * @return void
	 */
	public function testNotReadyWithinTwoHoursFails(): void {
		$patch = $this->decide(
			request: ['status' => 'syncing', 'approvedAt' => '2026-12-23T10:00:00+00:00'],
			signals: ['argo' => ['health' => 'Progressing', 'sync' => 'OutOfSync']]
		);

		self::assertSame(['status' => 'failed', 'reason' => 'not ready within 2 hours'], $patch);
	}

	/**
	 * Merged, Healthy, Synced and installed in one reading goes straight to ready.
	 *
	 * @return void
	 */
	public function testOneReadingCanCarryARequestToReady(): void {
		$patch = $this->decide(
			request: ['status' => 'pr-open', 'pullRequest' => 5],
			signals: ['pr' => ['state' => 'merged', 'number' => 5], 'argo' => ['health' => 'Healthy', 'sync' => 'Synced'], 'installed' => true]
		);

		self::assertSame('ready', $patch['status']);
		self::assertSame(self::NOW, $patch['approvedAt']);
	}

	/**
	 * Ready and failed requests do not move.
	 *
	 * @return void
	 */
	public function testFinalRequestsDoNotMove(): void {
		$signals = ['pr' => ['state' => 'closed', 'number' => 1]];

		self::assertSame([], $this->decide(request: ['status' => 'ready'], signals: $signals));
		self::assertSame([], $this->decide(request: ['status' => 'failed'], signals: $signals));
	}

	/**
	 * An approved request ignores a later pull request state.
	 *
	 * @return void
	 */
	public function testAnApprovedRequestIgnoresThePullRequestState(): void {
		$patch = $this->decide(request: ['status' => 'approved', 'approvedAt' => self::NOW], signals: ['pr' => ['state' => 'closed']]);

		self::assertSame([], $patch);
	}

	/**
	 * An unreadable approval time does not fail the request.
	 *
	 * @return void
	 */
	public function testAnUnreadableApprovalTimeDoesNotFail(): void {
		$patch = $this->decide(
			request: ['status' => 'syncing', 'approvedAt' => 'not a time'],
			signals: ['argo' => ['health' => 'Progressing', 'sync' => 'OutOfSync']]
		);

		self::assertSame([], $patch);
	}

	/**
	 * A requested request without any pull request signal stays requested.
	 *
	 * @return void
	 */
	public function testNoPullRequestSignalLeavesARequestAsItIs(): void {
		self::assertSame([], $this->decide(request: ['status' => 'requested'], signals: []));
	}

	/**
	 * An empty approval time does not fail the request.
	 *
	 * @return void
	 */
	public function testAnEmptyApprovalTimeDoesNotFail(): void {
		$patch = $this->decide(
			request: ['status' => 'syncing', 'approvedAt' => ''],
			signals: ['argo' => ['health' => 'Progressing', 'sync' => 'OutOfSync']]
		);

		self::assertSame([], $patch);
	}
}
