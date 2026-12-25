<?php

/**
 * Stackiq environment change diff.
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
 * Compares the stored and the incoming state of an environment and names every
 * difference in its apps and Nextcloud version as an environment event.
 *
 * Pure: no I/O. A source that only reports "now" still yields a change log,
 * because the history is the difference between two reports (design.md D3).
 *
 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
 */
class EnvironmentChangeDiff {

	/**
	 * The events for the change from $old to $new.
	 *
	 * @param array<string, mixed> $old        The environment as stored before the write.
	 * @param array<string, mixed> $new        The environment as stored after the write.
	 * @param string               $occurredAt When the change was seen (ISO 8601).
	 *
	 * @return list<array<string, mixed>> One environmentEvent payload per difference, without environment and client.
	 *
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
	 */
	public function events(array $old, array $new, string $occurredAt): array {
		$events = [];
		$before = $this->appVersions(apps: ($old['apps'] ?? []));
		$after  = $this->appVersions(apps: ($new['apps'] ?? []));

		foreach ($after as $appId => $app) {
			if (array_key_exists($appId, $before) === false) {
				$label    = $app['name'].' '.$app['version'].' installed';
				$events[] = $this->event(
					fields: [
						'type'        => 'app-installed',
						'label'       => $label,
						'occurredAt'  => $occurredAt,
						'appId'       => $appId,
						'fromVersion' => null,
						'toVersion'   => $app['version'],
					]
				);
				continue;
			}

			if ($before[$appId]['version'] !== $app['version']) {
				$from     = $before[$appId]['version'];
				$label    = $app['name'].' updated from '.$from.' to '.$app['version'];
				$events[] = $this->event(
					fields: [
						'type'        => 'app-updated',
						'label'       => $label,
						'occurredAt'  => $occurredAt,
						'appId'       => $appId,
						'fromVersion' => $from,
						'toVersion'   => $app['version'],
					]
				);
			}
		}

		foreach ($before as $appId => $app) {
			if (array_key_exists($appId, $after) === false) {
				$label    = $app['name'].' removed';
				$events[] = $this->event(
					fields: [
						'type'        => 'app-removed',
						'label'       => $label,
						'occurredAt'  => $occurredAt,
						'appId'       => $appId,
						'fromVersion' => $app['version'],
						'toVersion'   => null,
					]
				);
			}
		}

		$fromVersion = $this->text(value: ($old['nextcloudVersion'] ?? null));
		$toVersion   = $this->text(value: ($new['nextcloudVersion'] ?? null));
		if ($fromVersion !== null && $toVersion !== null && $fromVersion !== $toVersion) {
			$label    = 'Nextcloud updated from '.$fromVersion.' to '.$toVersion;
			$events[] = $this->event(
				fields: [
					'type'        => 'nextcloud-updated',
					'label'       => $label,
					'occurredAt'  => $occurredAt,
					'appId'       => null,
					'fromVersion' => $fromVersion,
					'toVersion'   => $toVersion,
				]
			);
		}

		return $events;
	}//end events()

	/**
	 * The installed apps keyed by app id, with their name and version.
	 *
	 * @param mixed $apps The apps list of an environment.
	 *
	 * @return array<string, array{name: string, version: string}> Apps by id.
	 */
	private function appVersions(mixed $apps): array {
		if (is_array($apps) === false) {
			return [];
		}

		$byId = [];
		foreach ($apps as $app) {
			if (is_array($app) === false) {
				continue;
			}

			$appId = $this->text(value: ($app['appId'] ?? null));
			if ($appId === null) {
				continue;
			}

			$byId[$appId] = [
				'name'    => ($this->text(value: ($app['name'] ?? null)) ?? $appId),
				'version' => ($this->text(value: ($app['installedVersion'] ?? null)) ?? ''),
			];
		}

		return $byId;
	}//end appVersions()

	/**
	 * A trimmed non-empty string, or null.
	 *
	 * @param mixed $value Any value.
	 *
	 * @return string|null The text.
	 */
	private function text(mixed $value): ?string {
		if (is_string($value) === false && is_int($value) === false && is_float($value) === false) {
			return null;
		}

		$text = trim((string) $value);
		if ($text === '') {
			return null;
		}

		return $text;
	}//end text()

	/**
	 * One event payload: the given fields with the change tone, nulls left out.
	 *
	 * @param array<string, string|null> $fields The type, label, occurredAt, appId, fromVersion and toVersion.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function event(array $fields): array {
		$payload = array_slice($fields, 0, 3, true) + ['tone' => 'change'] + $fields;

		return array_filter(
			$payload,
			static fn ($value): bool => $value !== null
		);
	}//end event()
}//end class
