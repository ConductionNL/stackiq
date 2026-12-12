<?php

/**
 * Stackiq EnvironmentEventWriter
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
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * The deferred writes after an environment, a check or a window changed.
 *
 * Runs from EnvironmentEventsJob, outside the write that changed the
 * object (ADR-078): the change log, the day's availability and the
 * incident events.
 *
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
 */
class EnvironmentEventWriter {

	/**
	 * The label of an incident on the workplace.
	 */
	private const INCIDENT_LABEL = 'Storing werkplek';

	/**
	 * Constructor.
	 *
	 * @param EnvironmentRecords $records The environment records.
	 */
	public function __construct(
		private readonly EnvironmentRecords $records,
	) {
	}//end __construct()

	/**
	 * Write one event per difference between the stored inventory and the one before the write.
	 *
	 * @param string               $environmentId The environment.
	 * @param array<string, mixed> $before        `{apps, nextcloudVersion}` before the write.
	 * @param string               $occurredAt    When the write happened.
	 *
	 * @return integer The number of events written.
	 *
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
	 */
	public function inventoryChanged(string $environmentId, array $before, string $occurredAt): int {
		$environment = $this->records->find(slug: 'environment', id: $environmentId);
		if ($environment === null) {
			return 0;
		}

		$written = 0;
		foreach (InventoryDiff::events(before: $before, after: $environment, occurredAt: $occurredAt) as $event) {
			$this->records->save(slug: 'environmentEvent', data: $event + ['environment' => $environmentId]);
			$written++;
		}

		return $written;
	}//end inventoryChanged()

	/**
	 * Count a workplace result into its day, and open or close an incident.
	 *
	 * @param string                    $checkId The check.
	 * @param array<string, mixed>|null $before  `{state, failingSince, checkedAt}` before the write, null on create.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-004-an-outage-is-logged-as-an-incident-event
	 */
	public function workplaceResult(string $checkId, ?array $before): void {
		$check = $this->records->find(slug: 'environmentCheck', id: $checkId);
		if ($check === null || ($check['service'] ?? '') !== 'workplace') {
			return;
		}

		$environmentId = EnvironmentRowRules::idOf(value: ($check['environment'] ?? null));
		$checkedAt     = Freshness::parse(value: (string) ($check['checkedAt'] ?? ''));
		if ($environmentId === '' || $checkedAt === null) {
			return;
		}

		$this->countIntoDay(environmentId: $environmentId, check: $check, date: $checkedAt->format('Y-m-d'));

		$wasFailing = (($before['state'] ?? '') === 'failed');
		$isFailing  = (($check['state'] ?? '') === 'failed');
		if ($wasFailing === true && $isFailing === true) {
			$this->openIncident(environmentId: $environmentId, startedAt: (string) ($check['failingSince'] ?? ($before['failingSince'] ?? $before['checkedAt'] ?? $check['checkedAt'])));
		}

		if ($wasFailing === true && $isFailing === false) {
			$this->closeIncident(environmentId: $environmentId, endedAt: $checkedAt);
		}
	}//end workplaceResult()

	/**
	 * Log a completed environment window, once.
	 *
	 * @param string $windowId The window.
	 *
	 * @return bool True when the event was written.
	 *
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-008-a-completed-environment-window-is-logged
	 */
	public function windowCompleted(string $windowId): bool {
		$window = $this->records->find(slug: 'maintenanceWindow', id: $windowId);
		if ($window === null || ($window['status'] ?? '') !== 'completed') {
			return false;
		}

		$environmentId = EnvironmentRowRules::idOf(value: ($window['environment'] ?? null));
		if ($environmentId === '') {
			return false;
		}

		$source = 'maintenance:' . $windowId;
		if ($this->records->search(slug: 'environmentEvent', filters: ['environment' => $environmentId, 'source' => $source], limit: 1) !== []) {
			return false;
		}

		$this->records->save(slug: 'environmentEvent', data: self::completedEvent(window: $window, environmentId: $environmentId, source: $source));
		return true;
	}//end windowCompleted()

	/**
	 * The maintenance-completed event of a window: its release and changes, at its end.
	 *
	 * @param array<string, mixed> $window        The window.
	 * @param string               $environmentId The environment.
	 * @param string               $source        The source marker.
	 *
	 * @return array<string, mixed>
	 */
	public static function completedEvent(array $window, string $environmentId, string $source): array {
		$release = trim((string) ($window['release'] ?? ''));
		$label   = 'Onderhoud afgerond';
		if ($release !== '') {
			$label = 'Onderhoud release ' . $release . ' afgerond';
		}

		$changes = [];
		foreach ((array) ($window['changes'] ?? []) as $change) {
			if (is_array($change) === true && (string) ($change['target'] ?? '') !== '') {
				$changes[] = $change['target'] . ' naar ' . ($change['toVersion'] ?? '?');
			}
		}

		if ($changes !== []) {
			$label .= ': ' . implode(', ', $changes);
		}

		return [
			'environment' => $environmentId,
			'type' => 'maintenance-completed',
			'label' => mb_substr($label, 0, 255),
			'occurredAt' => (string) ($window['endsAt'] ?? (new DateTimeImmutable())->format(DateTimeInterface::ATOM)),
			'tone' => 'change',
			'source' => $source,
		];
	}//end completedEvent()

	/**
	 * Count one result into the environment's day.
	 *
	 * @param string               $environmentId The environment.
	 * @param array<string, mixed> $check         The workplace check.
	 * @param string               $date          The day.
	 *
	 * @return void
	 */
	private function countIntoDay(string $environmentId, array $check, string $date): void {
		$day     = $this->day(environmentId: $environmentId, date: $date);
		$updated = Availability::withResult(day: $day, check: $check, date: $date);
		if ($updated === null) {
			return;
		}

		$this->records->save(slug: 'availabilityDay', data: $updated + ['environment' => $environmentId], id: ($day['id'] ?? null));
	}//end countIntoDay()

	/**
	 * Open an incident unless one is open.
	 *
	 * @param string $environmentId The environment.
	 * @param string $startedAt     When the failures started.
	 *
	 * @return void
	 */
	private function openIncident(string $environmentId, string $startedAt): void {
		if ($this->openIncidentOf(environmentId: $environmentId) !== null) {
			return;
		}

		$this->records->save(slug: 'environmentEvent', data: [
			'environment' => $environmentId,
			'type' => 'incident',
			'label' => self::INCIDENT_LABEL,
			'occurredAt' => $startedAt,
			'tone' => 'incident',
			'source' => 'health',
		]);
	}//end openIncident()

	/**
	 * Close the open incident with its duration, and add it to its day.
	 *
	 * @param string            $environmentId The environment.
	 * @param DateTimeImmutable $endedAt       When the check passed again.
	 *
	 * @return void
	 */
	private function closeIncident(string $environmentId, DateTimeImmutable $endedAt): void {
		$incident = $this->openIncidentOf(environmentId: $environmentId);
		if ($incident === null) {
			return;
		}

		$startedAt = Freshness::parse(value: (string) ($incident['occurredAt'] ?? ''));
		if ($startedAt === null) {
			return;
		}

		$minutes = max(0, (int) round(($endedAt->getTimestamp() - $startedAt->getTimestamp()) / 60));
		$incident['endedAt']         = $endedAt->format(DateTimeInterface::ATOM);
		$incident['durationMinutes'] = $minutes;
		$incident['label']           = self::INCIDENT_LABEL . ', ' . $minutes . ' minuten';
		$this->records->save(slug: 'environmentEvent', data: $incident, id: (string) $incident['id']);

		$date = $startedAt->format('Y-m-d');
		$day  = $this->day(environmentId: $environmentId, date: $date);
		$this->records->save(
			slug: 'availabilityDay',
			data: Availability::withIncident(day: $day, date: $date, incident: ['startedAt' => $incident['occurredAt'], 'minutes' => $minutes, 'text' => self::INCIDENT_LABEL]) + ['environment' => $environmentId],
			id: ($day['id'] ?? null)
		);
	}//end closeIncident()

	/**
	 * The incident of an environment that has not ended, or null.
	 *
	 * @param string $environmentId The environment.
	 *
	 * @return array<string, mixed>|null
	 */
	private function openIncidentOf(string $environmentId): ?array {
		foreach ($this->records->search(slug: 'environmentEvent', filters: ['environment' => $environmentId, 'type' => 'incident'], limit: 50) as $event) {
			if ((string) ($event['endedAt'] ?? '') === '') {
				return $event;
			}
		}

		return null;
	}//end openIncidentOf()

	/**
	 * The stored day row of an environment, or null.
	 *
	 * @param string $environmentId The environment.
	 * @param string $date          The day.
	 *
	 * @return array<string, mixed>|null
	 */
	private function day(string $environmentId, string $date): ?array {
		return ($this->records->search(slug: 'availabilityDay', filters: ['environment' => $environmentId, 'date' => $date], limit: 1)[0] ?? null);
	}//end day()
}//end class
