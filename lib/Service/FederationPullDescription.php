<?php

/**
 * What a federation pull says about the federation connection.
 *
 * Nothing when federation is switched off; otherwise why a pull did not run,
 * or how many peers answered, naming the first that did not. Pure.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Describes a federation pull for the connection report.
 *
 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
 */
final class FederationPullDescription {

	/**
	 * What a federation pull says about the connection.
	 *
	 * @param array<string, mixed> $pull The result of FederationService::pullAllPeers().
	 *
	 * @return array{0: string, 1: string}|null The status and the message, or null when federation is switched off.
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 */
	public function describe(array $pull): ?array {
		if (($pull['ok'] ?? false) !== true) {
			return $this->describeFailedPull(reason: (string) ($pull['reason'] ?? ''));
		}

		return $this->describePeerAnswers(peers: array_values((array) ($pull['peers'] ?? [])));
	}//end describe()

	/**
	 * What a pull that did not run says: nothing when federation is off, else why it was blocked or failed.
	 *
	 * @param string $reason The pull's reason.
	 *
	 * @return array{0: string, 1: string}|null The status and the message, or null when federation is switched off.
	 */
	private function describeFailedPull(string $reason): ?array {
		if ($reason === ConnectionReportService::PULL_REASON_SWITCHED_OFF) {
			return null;
		}

		if ($reason === 'OpenCatalogi unavailable') {
			return ['unavailable', 'Federation needs the OpenCatalogi app, and it is not installed.'];
		}

		return ['error', 'The last federation pull failed: ' . (new ReportText())->shorten(text: $reason)];
	}//end describeFailedPull()

	/**
	 * What the peers of a pull that ran answered.
	 *
	 * @param array<int, mixed> $peers The per-peer results.
	 *
	 * @return array{0: string, 1: string} The status and the message.
	 */
	private function describePeerAnswers(array $peers): array {
		if ($peers === []) {
			return ['unconfigured', 'Federation is on, and no peer catalog is added yet.'];
		}

		$failed = $this->failedPeers(peers: $peers);
		if ($failed === []) {
			return $this->allPeersAnswered(peerCount: count($peers));
		}

		return $this->somePeersFailed(failed: $failed, peerCount: count($peers));
	}//end describePeerAnswers()

	/**
	 * The peer results that are arrays and did not answer.
	 *
	 * @param array<int, mixed> $peers The per-peer results.
	 *
	 * @return array<int, array<string, mixed>> The failed peers, reindexed.
	 */
	private function failedPeers(array $peers): array {
		return array_values(
			array_filter($peers, static fn (mixed $peer): bool => is_array($peer) === true && ($peer['ok'] ?? false) !== true)
		);
	}//end failedPeers()

	/**
	 * The message for a pull every peer answered.
	 *
	 * @param int $peerCount The number of peers.
	 *
	 * @return array{0: string, 1: string} The status and the message.
	 */
	private function allPeersAnswered(int $peerCount): array {
		if ($peerCount === 1) {
			return ['configured', 'The peer catalog answered the last pull.'];
		}

		return ['configured', 'All ' . $peerCount . ' peer catalogs answered the last pull.'];
	}//end allPeersAnswered()

	/**
	 * The message for a pull where at least one peer did not answer, naming the first.
	 *
	 * @param array<int, array<string, mixed>> $failed    The failed peers.
	 * @param int                              $peerCount The number of peers.
	 *
	 * @return array{0: string, 1: string} The status and the message.
	 */
	private function somePeersFailed(array $failed, int $peerCount): array {
		$first = (new ReportText())->peerHost(url: (string) ($failed[0]['peer'] ?? ''))
			. ' did not: ' . (new ReportText())->shorten(text: (string) ($failed[0]['reason'] ?? ''));
		if (count($failed) === $peerCount) {
			return ['error', 'No peer catalog answered the last pull. ' . $first];
		}

		$answered = ($peerCount - count($failed));

		return ['limited', $answered . ' of ' . $peerCount . ' peer catalogs answered the last pull. ' . $first];
	}//end somePeersFailed()
}//end class
