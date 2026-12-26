<?php

/**
 * Tests for reading the signals the provisioning status flow stores on a request.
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
 * Reading the signals the status flow stored on a request.
 */
#[CoversClass(ProvisioningSignals::class)]
class ProvisioningSignalsTest extends TestCase {

	/**
	 * A stored reading becomes the pull request, Argo and probe signals, and a numeric text becomes a number.
	 *
	 * @return void
	 */
	public function testAStoredReadingIsReadBack(): void {
		$request = ['signals' => ['pr' => ['state' => 'merged', 'number' => '812'], 'argo' => ['health' => 'Healthy', 'sync' => 'Synced']]];

		$signals = ProvisioningSignals::fromRequest(request: $request, installed: true, now: new DateTimeImmutable('2026-12-26T12:00:00+00:00'));

		$this->assertSame('merged', $signals->prState());
		$this->assertSame(['pullRequest' => 812], $signals->prNumber());
		$this->assertTrue($signals->argoKnows());
		$this->assertTrue($signals->isLive());
		$this->assertSame('2026-12-26T12:00:00+00:00', $signals->stamp());
	}//end testAStoredReadingIsReadBack()

	/**
	 * An empty Argo reading means Argo does not have the application, and empty pull request fields are no signal.
	 *
	 * @return void
	 */
	public function testEmptyFieldsAreNoSignal(): void {
		$request = ['signals' => ['pr' => ['state' => '', 'number' => ''], 'argo' => ['health' => '', 'sync' => null]]];

		$signals = ProvisioningSignals::fromRequest(request: $request, installed: null, now: new DateTimeImmutable());

		$this->assertSame('', $signals->prState());
		$this->assertSame([], $signals->prNumber());
		$this->assertFalse($signals->argoKnows());
		$this->assertFalse($signals->isLive());
	}//end testEmptyFieldsAreNoSignal()

	/**
	 * A request without a stored reading gives no signals, so its status does not move.
	 *
	 * @return void
	 */
	public function testARequestWithoutAReadingDoesNotMove(): void {
		$request = ['status' => 'pr-open', 'pullRequest' => 812];

		$signals = ProvisioningSignals::fromRequest(request: $request, installed: null, now: new DateTimeImmutable());

		$this->assertSame([], (new ProvisioningStatus())->decide(request: $request, signals: $signals));
	}//end testARequestWithoutAReadingDoesNotMove()

	/**
	 * Scenario "The environment becomes ready": a stored Healthy and Synced reading plus installed true moves syncing to ready.
	 *
	 * @return void
	 */
	public function testAStoredLiveReadingMakesASyncingRequestReady(): void {
		$request = [
			'status'     => 'syncing',
			'approvedAt' => '2026-12-26T11:30:00+00:00',
			'signals'    => ['pr' => ['state' => 'merged', 'number' => 812], 'argo' => ['health' => 'Healthy', 'sync' => 'Synced']],
		];

		$signals = ProvisioningSignals::fromRequest(request: $request, installed: true, now: new DateTimeImmutable('2026-12-26T12:00:00+00:00'));
		$patch   = (new ProvisioningStatus())->decide(request: $request, signals: $signals);

		$this->assertSame('ready', $patch['status']);
		$this->assertSame('2026-12-26T12:00:00+00:00', $patch['readyAt']);
	}//end testAStoredLiveReadingMakesASyncingRequestReady()
}//end class
