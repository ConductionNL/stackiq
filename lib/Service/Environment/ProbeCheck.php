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
	public static function interval(mixed $interval): int {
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
	 * @param int                           $interval    The probe interval in seconds.
	 * @param DateTimeImmutable             $now         The time of the result.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	public static function row(array $environment, array $verdict, ?int $latencyMs, int $interval, DateTimeImmutable $now): array {
		$row = [
			'environment'             => (string) ($environment['uuid'] ?? ''),
			'service'                 => IncidentTransition::SERVICE,
			'state'                   => $verdict['state'],
			'text'                    => $verdict['text'],
			'checkedAt'               => $now->format(DATE_ATOM),
			'expectedIntervalMinutes' => (int) ceil($interval / 60),
		];
		if (is_string($environment['client'] ?? null) === true && $environment['client'] !== '') {
			$row['client'] = $environment['client'];
		}

		if ($latencyMs !== null) {
			$row['latencyMs'] = $latencyMs;
		}

		return $row;
	}//end row()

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
	public static function isDue(array $probe, ?string $checkedAt, DateTimeImmutable $now): bool {
		if (($probe['paused'] ?? false) === true || is_string($probe['url'] ?? null) === false) {
			return false;
		}

		if ($checkedAt === null || strtotime($checkedAt) === false) {
			return true;
		}

		return ($now->getTimestamp() - strtotime($checkedAt)) >= self::interval(interval: ($probe['intervalSeconds'] ?? null));
	}//end isDue()

	/**
	 * The fixed uuid of an environment's probed workplace check.
	 *
	 * @param string $environment The environment uuid.
	 *
	 * @return string A version-5 style uuid.
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	public static function checkId(string $environment): string {
		$hash = sha1('stackiq:environment-workplace-probe:'.strtolower($environment));

		return sprintf(
			'%s-%s-5%s-%x%s-%s',
			substr($hash, 0, 8),
			substr($hash, 8, 4),
			substr($hash, 13, 3),
			((hexdec(substr($hash, 16, 1)) & 0x3) | 0x8),
			substr($hash, 17, 3),
			substr($hash, 20, 12)
		);
	}//end checkId()
}//end class
