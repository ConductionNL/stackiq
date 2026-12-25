<?php

/**
 * Stackiq incident transition.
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
use Throwable;

/**
 * What a new workplace result means for an outage (design D5): the first
 * failure marks failingSince, the second consecutive failure opens an
 * incident event from that time, and the first passing result after it
 * closes the incident with its duration. Pure: the listener applies it.
 *
 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-004-an-outage-is-logged-as-an-incident-event
 */
class IncidentTransition {

	/**
	 * The service whose outages become incidents.
	 */
	public const SERVICE = 'workplace';

	/**
	 * Decide the patch on the check and the event to write.
	 *
	 * @param array<string, mixed> $old     The stored check.
	 * @param array<string, mixed> $new     The check as it will be stored.
	 * @param string               $eventId A fresh uuid for an incident that opens now.
	 *
	 * @return array{patch: array<string, mixed>, event: array<string, mixed>|null}
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-004-an-outage-is-logged-as-an-incident-event
	 */
	public function decide(array $old, array $new, string $eventId): array {
		$none = ['patch' => [], 'event' => null];
		if (($new['service'] ?? null) !== self::SERVICE) {
			return $none;
		}

		// A save without a new result (stackiq resetting the day counters, an edit) is no result.
		$checkedAt = $this->text(value: $new['checkedAt'] ?? null);
		if ($checkedAt !== null && $checkedAt === $this->text(value: $old['checkedAt'] ?? null)) {
			return $none;
		}

		if (($new['state'] ?? null) === 'failed') {
			return $this->whileFailing(old: $old, new: $new, eventId: $eventId);
		}

		return $this->onRecovery(old: $old, new: $new);
	}//end decide()

	/**
	 * The step for a failed result: start counting, open the incident, or keep it open.
	 *
	 * @param array<string, mixed> $old     The check as it is stored now.
	 * @param array<string, mixed> $new     The check as it will be stored.
	 * @param string               $eventId A fresh uuid for an incident that opens now.
	 *
	 * @return array{patch: array<string, mixed>, event: array<string, mixed>|null}
	 */
	private function whileFailing(array $old, array $new, string $eventId): array {
		$since = $this->text(value: $old['failingSince'] ?? null);
		$open  = $this->text(value: $old['incidentEvent'] ?? null);
		if (($old['state'] ?? null) !== 'failed') {
			return ['patch' => ['failingSince' => (string) ($new['checkedAt'] ?? ''), 'incidentEvent' => ''], 'event' => null];
		}

		if ($open === null) {
			$start = ($since ?? $this->text(value: $old['checkedAt'] ?? null));
			return [
				'patch' => ['failingSince' => (string) $start, 'incidentEvent' => $eventId],
				'event' => $this->event(id: $eventId, start: $start, minutes: null),
			];
		}

		return ['patch' => ['failingSince' => (string) $since, 'incidentEvent' => (string) $open], 'event' => null];
	}//end whileFailing()

	/**
	 * The step for a non-failed result: an ok or warning result closes any open incident.
	 *
	 * @param array<string, mixed> $old The check as it is stored now.
	 * @param array<string, mixed> $new The check as it will be stored.
	 *
	 * @return array{patch: array<string, mixed>, event: array<string, mixed>|null}
	 */
	private function onRecovery(array $old, array $new): array {
		if (in_array(($new['state'] ?? null), ['ok', 'warning'], true) === false) {
			return ['patch' => [], 'event' => null];
		}

		$since = $this->text(value: $old['failingSince'] ?? null);
		$open  = $this->text(value: $old['incidentEvent'] ?? null);
		$patch = ['failingSince' => '', 'incidentEvent' => ''];
		if ($open === null || $since === null) {
			return ['patch' => $patch, 'event' => null];
		}

		return ['patch' => $patch, 'event' => $this->event(id: $open, start: $since, minutes: $this->minutes(from: $since, to: $new['checkedAt'] ?? null))];
	}//end onRecovery()

	/**
	 * The incident event: open without a duration, closed with one.
	 *
	 * @param string       $id      The event uuid.
	 * @param string|null  $start   When the outage began.
	 * @param integer|null $minutes How long it lasted, null while open.
	 *
	 * @return array<string, mixed> The event; durationMinutes only once it is closed.
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-004-an-outage-is-logged-as-an-incident-event
	 */
	public function event(string $id, ?string $start, ?int $minutes): array {
		$event = [
			'uuid'       => $id,
			'type'       => 'incident',
			'tone'       => 'incident',
			'label'      => self::outageLabel(minutes: $minutes),
			'occurredAt' => $start,
		];
		if ($minutes !== null) {
			$event['durationMinutes'] = $minutes;
		}

		return $event;
	}//end event()

	/**
	 * The label of an outage event, with its duration when it is known.
	 *
	 * @param int|null $minutes The outage length in minutes, or null when it is still open
	 *
	 * @return string The label
	 */
	private static function outageLabel(?int $minutes): string {
		if ($minutes === null) {
			return 'Workplace outage';
		}

		return 'Workplace outage, '.$minutes.' minutes';
	}//end outageLabel()

	/**
	 * Whole minutes between two times, or null when either does not parse.
	 *
	 * @param string     $from The start.
	 * @param mixed      $to   The end.
	 *
	 * @return integer|null
	 */
	private function minutes(string $from, mixed $to): ?int {
		if (is_string($to) === false || $to === '') {
			return null;
		}

		try {
			$seconds = ((new DateTimeImmutable($to))->getTimestamp() - (new DateTimeImmutable($from))->getTimestamp());
		} catch (Throwable) {
			return null;
		}

		return max(0, (int) round($seconds / 60));
	}//end minutes()

	/**
	 * A non-empty string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function text(mixed $value): ?string {
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end text()
}//end class
