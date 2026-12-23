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

use DateTimeImmutable;
use Exception;

/**
 * The status flow of design D2, as a pure decision: given the stored request, the signals
 * read from the portal (pull request, Argo) and the status probe, and the time, it returns
 * the fields to change. An empty patch means nothing changed. A ready or failed request
 * does not move: a retry is a new order with a new pull request.
 *
 * Signals: `pr` = {state: open|merged|closed, number?: int}, `argo` = {health, sync} or null
 * while Argo does not have the application, `installed` = what status.php answered, or null.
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
	 * The statuses a request does not leave.
	 */
	public const FINAL = ['ready', 'failed'];

	/**
	 * Decide the patch for one request.
	 *
	 * @param array<string, mixed> $request The stored request.
	 * @param array<string, mixed> $signals The signals: pr, argo, installed.
	 * @param DateTimeImmutable    $now     The time of the reading.
	 *
	 * @return array<string, mixed> The fields to change; empty when nothing changes.
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function decide(array $request, array $signals, DateTimeImmutable $now): array {
		$status = (string) ($request['status'] ?? 'requested');
		if (in_array($status, self::FINAL, true) === true) {
			return [];
		}

		$state = array_merge($request, $this->fromPullRequest(request: $request, pr: (array) ($signals['pr'] ?? []), now: $now));
		if (in_array($state['status'], ['approved', 'syncing'], true) === true) {
			$state = array_merge($state, $this->fromDeployment(request: $state, signals: $signals, now: $now));
		}

		return $this->changed(before: $request, after: $state);
	}//end decide()

	/**
	 * The fields the pull request moves: open gives pr-open with its number, merged gives
	 * approved with its time, closed without merging fails the request.
	 *
	 * @param array<string, mixed> $request The request.
	 * @param array<string, mixed> $pr      The pull request signal.
	 * @param DateTimeImmutable    $now     The time.
	 *
	 * @return array<string, mixed> The fields, always with status.
	 */
	private function fromPullRequest(array $request, array $pr, DateTimeImmutable $now): array {
		$status = (string) ($request['status'] ?? 'requested');
		$fields = ['status' => $status];
		if (is_int($pr['number'] ?? null) === true) {
			$fields['pullRequest'] = $pr['number'];
		}

		if (in_array($status, ['requested', 'pr-open'], true) === false) {
			return $fields;
		}

		$moves = [
			'closed' => ['status' => 'failed', 'reason' => 'pull request closed'],
			'merged' => ['status' => 'approved', 'approvedAt' => $now->format(DATE_ATOM)],
			'open'   => ['status' => 'pr-open'],
		];
		$move  = ($moves[(string) ($pr['state'] ?? '')] ?? []);
		if ($move === [] && isset($fields['pullRequest']) === true) {
			$move = $moves['open'];
		}

		return array_merge($fields, $move);
	}//end fromPullRequest()

	/**
	 * The fields Argo and the probe move once the pull request is merged.
	 *
	 * @param array<string, mixed> $request The request, already approved or syncing.
	 * @param array<string, mixed> $signals The signals.
	 * @param DateTimeImmutable    $now     The time.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function fromDeployment(array $request, array $signals, DateTimeImmutable $now): array {
		$argo = $signals['argo'] ?? null;
		if (is_array($argo) === true
			&& ($argo['health'] ?? null) === 'Healthy'
			&& ($argo['sync'] ?? null) === 'Synced'
			&& ($signals['installed'] ?? null) === true
		) {
			return ['status' => 'ready', 'readyAt' => $now->format(DATE_ATOM), 'degradedSince' => null];
		}

		$fields = $this->degraded(request: $request, argo: $argo, now: $now);
		if (($fields['status'] ?? null) === 'failed') {
			return $fields;
		}

		if ($this->since(value: $request['approvedAt'] ?? null, now: $now) >= self::READY_SECONDS) {
			return ['status' => 'failed', 'reason' => 'not ready within 2 hours'];
		}

		if (is_array($argo) === true) {
			$fields['status'] = 'syncing';
		}

		return $fields;
	}//end fromDeployment()

	/**
	 * Track since when Argo reports Degraded, and fail after 30 minutes of it.
	 *
	 * @param array<string, mixed> $request The request.
	 * @param mixed                $argo    The Argo signal.
	 * @param DateTimeImmutable    $now     The time.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function degraded(array $request, mixed $argo, DateTimeImmutable $now): array {
		if (is_array($argo) === false || ($argo['health'] ?? null) !== 'Degraded') {
			return ['degradedSince' => null];
		}

		$since = ($request['degradedSince'] ?? null);
		if (is_string($since) === false || $since === '') {
			return ['degradedSince' => $now->format(DATE_ATOM)];
		}

		if ($this->since(value: $since, now: $now) >= self::DEGRADED_SECONDS) {
			return ['status' => 'failed', 'reason' => 'Argo reports the application Degraded for 30 minutes'];
		}

		return [];
	}//end degraded()

	/**
	 * Seconds from a stored time until now; 0 when the value is not a time.
	 *
	 * @param mixed             $value The stored time.
	 * @param DateTimeImmutable $now   The time.
	 *
	 * @return integer
	 */
	private function since(mixed $value, DateTimeImmutable $now): int {
		if (is_string($value) === false || $value === '') {
			return 0;
		}

		try {
			$then = new DateTimeImmutable($value);
		} catch (Exception) {
			return 0;
		}

		return ($now->getTimestamp() - $then->getTimestamp());
	}//end since()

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
