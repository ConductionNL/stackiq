<?php

/**
 * Stackiq probe check.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateTimeImmutable;

/**
 * The workplace check a probe result writes (design D2), under a fixed uuid per
 * environment so each result replaces the last and the incident and availability
 * listeners see the stored row as the old one. Pure: the runner saves it.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */
class ProbeCheck {

	/**
	 * The interval a probe runs at when it names none, in seconds.
	 */
	public const DEFAULT_INTERVAL = 60;

	/**
	 * The shortest interval a probe may run at, in seconds.
	 */
	public const MIN_INTERVAL = 30;

	/**
	 * The probe interval in seconds, defaulted and held at the minimum.
	 *
	 * @param mixed $interval The stored interval.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-001-an-environment-can-carry-one-http-probe
	 */
	public function interval(mixed $interval): int {
		if (is_int($interval) === false) {
			return self::DEFAULT_INTERVAL;
		}

		return max(self::MIN_INTERVAL, $interval);
	}//end interval()

	/**
	 * The check row for one judged result.
	 *
	 * @param array<string, mixed>          $environment The environment row (uuid, client).
	 * @param array{state: string, text: string} $verdict     What ProbeExpectation::judge() answered.
	 * @param int|null                      $latencyMs   The answer time, null when no answer came.
	 * @param DateTimeImmutable             $now         The time of the result.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	public function row(array $environment, array $verdict, ?int $latencyMs, DateTimeImmutable $now): array {
		$interval = $this->interval(interval: ($environment['probe']['intervalSeconds'] ?? null));
		$row = [
			'environment'             => (string) ($environment['uuid'] ?? ''),
			'service'                 => IncidentTransition::SERVICE,
			'state'                   => $verdict['state'],
			'text'                    => $verdict['text'],
			'checkedAt'               => $now->format(DATE_ATOM),
			'expectedIntervalMinutes' => (int) ceil($interval / 60),
		];
		return $row + $this->optionalFields(environment: $environment, latencyMs: $latencyMs);
	}//end row()

	/**
	 * The row fields that are only present when known.
	 *
	 * @param array<string, mixed> $environment The environment object.
	 * @param int|null             $latencyMs   The measured latency.
	 *
	 * @return array<string, mixed>
	 */
	private function optionalFields(array $environment, ?int $latencyMs): array {
		$fields = [];
		if (is_string($environment['client'] ?? null) === true && $environment['client'] !== '') {
			$fields['client'] = $environment['client'];
		}

		if ($latencyMs !== null) {
			$fields['latencyMs'] = $latencyMs;
		}

		return $fields;
	}//end optionalFields()

	/**
	 * Whether a probe is due: not paused and its last result older than its interval.
	 *
	 * @param array<string, mixed> $probe     The environment's probe.
	 * @param string|null          $checkedAt The time of the last stored result, if any.
	 * @param DateTimeImmutable    $now       Now.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	public function isDue(array $probe, ?string $checkedAt, DateTimeImmutable $now): bool {
		if (self::isActive(probe: $probe) === false) {
			return false;
		}

		if ($checkedAt === null || strtotime($checkedAt) === false) {
			return true;
		}

		return ($now->getTimestamp() - strtotime($checkedAt)) >= $this->interval(interval: ($probe['intervalSeconds'] ?? null));
	}//end isDue()

	/**
	 * Whether a probe is active: not paused and with a URL to check.
	 *
	 * @param array<string, mixed> $probe The probe.
	 *
	 * @return bool True for an active probe.
	 */
	private static function isActive(array $probe): bool {
		return ($probe['paused'] ?? false) !== true && is_string($probe['url'] ?? null) === true;
	}//end isActive()

	/**
	 * The fixed uuid of an environment's probed workplace check.
	 *
	 * @param string $environment The environment uuid.
	 *
	 * @return string A version-5 style uuid.
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	public function checkId(string $environment): string {
		$hex = sha1('stackiq:environment-workplace-probe:'.strtolower($environment));
		$hex[12] = '5';
		$hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);

		return implode('-', [substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12)]);
	}//end checkId()
}//end class
