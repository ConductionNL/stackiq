<?php

/**
 * Provisioning signals.
 *
 * One reading of the portal's pull request, Argo and the status probe for a provisioning request.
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
 * A reading at one moment: `pr` = {state: open|merged|closed, number?: int}, `argo` =
 * {health, sync} or null while Argo does not have the application, `installed` = what
 * status.php answered, or null when the probe has not read it.
 *
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
 */
final class ProvisioningSignals {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>      $pr        The pull request signal.
	 * @param array<string, mixed>|null $argo      The Argo signal, null while Argo does not have the application.
	 * @param bool|null                 $installed What status.php answered, null when unread.
	 * @param DateTimeImmutable         $now       The time of the reading.
	 */
	public function __construct(
		public readonly array $pr,
		public readonly ?array $argo,
		public readonly ?bool $installed,
		public readonly DateTimeImmutable $now,
	) {
	}//end __construct()

	/**
	 * The reading the status flow stored on a request, with the probe result and the time of this run.
	 *
	 * An empty Argo reading (no health and no sync) means Argo does not have the application yet.
	 * A pull request number that arrived as a numeric text is read as a number.
	 *
	 * @param array<string, mixed> $request   The stored request, with its signals field.
	 * @param bool|null            $installed What status.php answered, null when unread.
	 * @param DateTimeImmutable    $now       The time of this run.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public static function fromRequest(array $request, ?bool $installed, DateTimeImmutable $now): self {
		$signals = (array) ($request['signals'] ?? []);
		$pr      = array_filter((array) ($signals['pr'] ?? []), static fn ($value): bool => $value !== null && $value !== '');
		if (is_string($pr['number'] ?? null) === true && ctype_digit($pr['number']) === true) {
			$pr['number'] = (int) $pr['number'];
		}

		$argo = array_filter((array) ($signals['argo'] ?? []), static fn ($value): bool => $value !== null && $value !== '');
		if ($argo === []) {
			$argo = null;
		}

		return new self(pr: $pr, argo: $argo, installed: $installed, now: $now);
	}//end fromRequest()

	/**
	 * The state of the pull request: open, merged, closed or ''.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function prState(): string {
		return (string) ($this->pr['state'] ?? '');
	}//end prState()

	/**
	 * The pull request number as a request field, or nothing when the portal gave none.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function prNumber(): array {
		if (is_int($this->pr['number'] ?? null) === false) {
			return [];
		}

		return ['pullRequest' => $this->pr['number']];
	}//end prNumber()

	/**
	 * Whether Argo has the application at all.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function argoKnows(): bool {
		return $this->argo !== null;
	}//end argoKnows()

	/**
	 * Whether Argo reports the application Degraded.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function isDegraded(): bool {
		return ($this->argo['health'] ?? null) === 'Degraded';
	}//end isDegraded()

	/**
	 * Whether the environment is live: Argo Healthy and Synced, and status.php installed.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function isLive(): bool {
		$argo = ($this->argo ?? []);
		return ($argo['health'] ?? null) === 'Healthy' && ($argo['sync'] ?? null) === 'Synced' && $this->installed === true;
	}//end isLive()

	/**
	 * The time of the reading as stored.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function stamp(): string {
		return $this->now->format(DATE_ATOM);
	}//end stamp()

	/**
	 * Seconds from a stored time until this reading; 0 when the value is not a time.
	 *
	 * @param mixed $value The stored time.
	 *
	 * @return integer
	 *
	 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-003-readiness-comes-from-the-pr-argo-and-the-status-probe
	 */
	public function since(mixed $value): int {
		if (is_string($value) === false || $value === '') {
			return 0;
		}

		try {
			$then = new DateTimeImmutable($value);
		} catch (Exception) {
			return 0;
		}

		return ($this->now->getTimestamp() - $then->getTimestamp());
	}//end since()
}//end class
