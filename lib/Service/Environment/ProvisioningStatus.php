<?php

/**
 * Provisioning status.
 *
 * Decides where a provisioning request goes from the portal's pull request, Argo and the status probe.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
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

namespace OCA\Stackiq\Service\Environment;

/**
 * The status flow of design D2, as a pure decision: given the stored request, the signals
 * read from the portal (pull request, Argo) and the status probe, and the time, it returns
 * the fields to change. An empty patch means nothing changed. A ready or failed request
 * does not move: a retry is a new order with a new pull request.
 *
 * The signals are one ProvisioningSignals reading.
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
 */
class ProvisioningStatus {

	/**
	 * How long Argo may report the application Degraded before the request fails (design D2).
	 */
	public const DEGRADED_SECONDS = 1800;

	/**
	 * How long after approval the environment may take to become ready (design D2).
	 */
	public const READY_SECONDS = 7200;

	/**
	 * The statuses a request is still moving through, which the status run and the status flow read.
	 */
	public const OPEN = ['requested', 'pr-open', 'approved', 'syncing'];

	/**
	 * The statuses a request does not leave.
	 */
	public const FINAL = ['ready', 'failed'];

	/**
	 * Decide the patch for one request.
	 *
	 * @param array<string, mixed> $request The stored request.
	 * @param ProvisioningSignals  $signals The reading.
	 *
	 * @return array<string, mixed> The fields to change; empty when nothing changes.
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function decide(array $request, ProvisioningSignals $signals): array {
		if (in_array(($request['status'] ?? 'requested'), self::FINAL, true) === true) {
			return [];
		}

		$state = array_merge($request, $this->fromPullRequest(request: $request, signals: $signals));
		if (in_array($state['status'], ['approved', 'syncing'], true) === true) {
			$state = array_merge($state, $this->fromDeployment(request: $state, signals: $signals));
		}

		return $this->changed(before: $request, after: $state);
	}//end decide()

	/**
	 * The fields the pull request moves, always with status.
	 *
	 * @param array<string, mixed> $request The request.
	 * @param ProvisioningSignals  $signals The reading.
	 *
	 * @return array<string, mixed>
	 */
	private function fromPullRequest(array $request, ProvisioningSignals $signals): array {
		$status = (string) ($request['status'] ?? 'requested');
		$fields = array_merge(['status' => $status], $signals->prNumber());
		if (in_array($status, ['requested', 'pr-open'], true) === false) {
			return $fields;
		}

		return array_merge($fields, $this->pullRequestMove(signals: $signals));
	}//end fromPullRequest()

	/**
	 * Open (or only a number) gives pr-open, merged gives approved with its time, closed fails the request.
	 *
	 * @param ProvisioningSignals $signals The reading.
	 *
	 * @return array<string, mixed>
	 */
	private function pullRequestMove(ProvisioningSignals $signals): array {
		$moves = [
			'closed' => ['status' => 'failed', 'reason' => 'pull request closed'],
			'merged' => ['status' => 'approved', 'approvedAt' => $signals->stamp()],
			'open'   => ['status' => 'pr-open'],
		];
		if (isset($moves[$signals->prState()]) === true) {
			return $moves[$signals->prState()];
		}

		if ($signals->prNumber() !== []) {
			return $moves['open'];
		}

		return [];
	}//end pullRequestMove()

	/**
	 * The fields Argo and the probe move once the pull request is merged.
	 *
	 * @param array<string, mixed> $request The request, already approved or syncing.
	 * @param ProvisioningSignals  $signals The reading.
	 *
	 * @return array<string, mixed>
	 */
	private function fromDeployment(array $request, ProvisioningSignals $signals): array {
		if ($signals->isLive() === true) {
			return ['status' => 'ready', 'readyAt' => $signals->stamp(), 'degradedSince' => null];
		}

		$fields = $this->degraded(request: $request, signals: $signals);
		if (($fields['status'] ?? null) === 'failed') {
			return $fields;
		}

		if ($signals->since(value: $request['approvedAt'] ?? null) >= self::READY_SECONDS) {
			return ['status' => 'failed', 'reason' => 'not ready within 2 hours'];
		}

		return array_merge($fields, $this->syncing(signals: $signals));
	}//end fromDeployment()

	/**
	 * Syncing once Argo has the application; nothing while it does not.
	 *
	 * @param ProvisioningSignals $signals The reading.
	 *
	 * @return array<string, string>
	 */
	private function syncing(ProvisioningSignals $signals): array {
		if ($signals->argoKnows() === false) {
			return [];
		}

		return ['status' => 'syncing'];
	}//end syncing()

	/**
	 * Track since when Argo reports Degraded, and fail after 30 minutes of it.
	 *
	 * @param array<string, mixed> $request The request.
	 * @param ProvisioningSignals  $signals The reading.
	 *
	 * @return array<string, mixed>
	 */
	private function degraded(array $request, ProvisioningSignals $signals): array {
		if ($signals->isDegraded() === false) {
			return ['degradedSince' => null];
		}

		$since = $this->text(value: $request['degradedSince'] ?? null);
		if ($since === '') {
			return ['degradedSince' => $signals->stamp()];
		}

		if ($signals->since(value: $since) >= self::DEGRADED_SECONDS) {
			return ['status' => 'failed', 'reason' => 'Argo reports the application Degraded for 30 minutes'];
		}

		return [];
	}//end degraded()

	/**
	 * A stored text, or '' when it is not one.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string
	 */
	private function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return $value;
	}//end text()

	/**
	 * The fields of $after that differ from $before; a null clears a field only when it was set.
	 *
	 * @param array<string, mixed> $before The stored request.
	 * @param array<string, mixed> $after  The decided request.
	 *
	 * @return array<string, mixed> The patch.
	 */
	private function changed(array $before, array $after): array {
		$patch = [];
		foreach ($after as $key => $value) {
			if (($before[$key] ?? null) !== $value) {
				$patch[$key] = $value;
			}
		}

		return $patch;
	}//end changed()
}//end class
