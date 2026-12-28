<?php

/**
 * Stackiq maintenance completed event.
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

/**
 * The `maintenance-completed` event of an environment window that has just
 * been set to completed. Pure. The window never changes the environment's
 * inventory; the next report does (design D5).
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-008-a-completed-environment-window-is-logged
 */
class MaintenanceCompletedEvent {

	/**
	 * The event payload, or null when this save did not complete an environment window.
	 *
	 * @param array<string, mixed> $old The window before the save.
	 * @param array<string, mixed> $new The window after the save.
	 * @param string               $now The current time (ISO 8601), used when the window has no end.
	 *
	 * @return array<string, mixed>|null The payload, without environment and client.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-008-a-completed-environment-window-is-logged
	 */
	public function for(array $old, array $new, string $now): ?array {
		if ($this->completesWindow(old: $old, new: $new) === false) {
			return null;
		}

		$occurredAt = $now;
		if (is_string($new['endsAt'] ?? null) === true && $new['endsAt'] !== '') {
			$occurredAt = $new['endsAt'];
		}

		return [
			'type'       => 'maintenance-completed',
			'label'      => $this->label(window: $new),
			'occurredAt' => $occurredAt,
			'tone'       => 'change',
			'source'     => 'maintenance',
		];
	}//end for()

	/**
	 * Whether this save moves an environment window to completed.
	 *
	 * @param array<string, mixed> $old The window before the save.
	 * @param array<string, mixed> $new The window after the save.
	 *
	 * @return bool True when the window names an environment and just became completed.
	 */
	private function completesWindow(array $old, array $new): bool {
		$environment = ($new['environment'] ?? null);
		if (is_string($environment) === false || $environment === '') {
			return false;
		}

		return ($new['status'] ?? null) === 'completed' && ($old['status'] ?? null) !== 'completed';
	}//end completesWindow()

	/**
	 * "Release 2026.12 completed: nextcloud 31.0.4 to 32.0.0, dossiq 2.4.1 to 2.5.0".
	 *
	 * @param array<string, mixed> $window The window.
	 *
	 * @return string The label.
	 */
	private function label(array $window): string {
		$label = $this->heading(window: $window);
		$parts = $this->changeParts(window: $window);
		if ($parts === []) {
			return $label;
		}

		return $label.': '.implode(', ', $parts);
	}//end label()

	/**
	 * The start of the label: the release, else the title, else a plain default.
	 *
	 * @param array<string, mixed> $window The window.
	 *
	 * @return string The heading.
	 */
	private function heading(array $window): string {
		if (is_string($window['release'] ?? null) === true && $window['release'] !== '') {
			return 'Release '.$window['release'].' completed';
		}

		if (is_string($window['title'] ?? null) === true && $window['title'] !== '') {
			return $window['title'].' completed';
		}

		return 'Maintenance completed';
	}//end heading()

	/**
	 * One "target from to to" part per change that names a target.
	 *
	 * @param array<string, mixed> $window The window.
	 *
	 * @return array<int, string> The parts.
	 */
	private function changeParts(array $window): array {
		$parts = [];
		$changes = [];
		if (is_array($window['changes'] ?? null) === true) {
			$changes = $window['changes'];
		}

		foreach ($changes as $change) {
			if (is_array($change) === false || is_string($change['target'] ?? null) === false) {
				continue;
			}

			$parts[] = trim($change['target'].' '.($change['fromVersion'] ?? '').' to '.($change['toVersion'] ?? ''));
		}

		return $parts;
	}//end changeParts()
}//end class
