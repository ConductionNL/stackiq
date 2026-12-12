<?php

/**
 * Stackiq InventoryDiff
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

/**
 * Compares two inventories of one environment: the apps it reports and its Nextcloud version.
 *
 * Pure: no I/O. The deferred writer turns the result into environmentEvent rows,
 * the pre-save guard uses stampApps() to keep each app's first-seen and updated time.
 *
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
 */
final class InventoryDiff {

	/**
	 * The events between two inventories, one per difference.
	 *
	 * The first inventory of an environment (no apps and no version before)
	 * writes no events: it is a first sight, not a change.
	 *
	 * @param array<string, mixed> $before     The stored environment.
	 * @param array<string, mixed> $after      The environment as written.
	 * @param string               $occurredAt When the change was seen, ISO 8601.
	 *
	 * @return list<array<string, mixed>> Event data without environment and client.
	 *
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
	 */
	public static function events(array $before, array $after, string $occurredAt): array {
		$old = self::appsById(apps: ($before['apps'] ?? []));
		$new = self::appsById(apps: ($after['apps'] ?? []));
		$oldVersion = (string) ($before['nextcloudVersion'] ?? '');
		if ($old === [] && $oldVersion === '') {
			return [];
		}

		$events = [];
		foreach ($new as $appId => $app) {
			$event = self::appEvent(appId: $appId, old: ($old[$appId] ?? null), new: $app);
			if ($event !== null) {
				$events[] = $event + ['occurredAt' => $occurredAt, 'tone' => 'change', 'source' => 'inventory'];
			}
		}

		foreach ($old as $appId => $app) {
			if (isset($new[$appId]) === false) {
				$events[] = [
					'type' => 'app-removed',
					'appId' => $appId,
					'label' => self::nameOf(app: $app, appId: $appId) . ' verwijderd',
					'fromVersion' => (string) ($app['installedVersion'] ?? ''),
					'occurredAt' => $occurredAt,
					'tone' => 'change',
					'source' => 'inventory',
				];
			}
		}

		$newVersion = (string) ($after['nextcloudVersion'] ?? '');
		if ($newVersion !== '' && $newVersion !== $oldVersion) {
			$events[] = [
				'type' => 'nextcloud-updated',
				'label' => 'Nextcloud bijgewerkt naar ' . $newVersion,
				'fromVersion' => $oldVersion,
				'toVersion' => $newVersion,
				'occurredAt' => $occurredAt,
				'tone' => 'change',
				'source' => 'inventory',
			];
		}

		return $events;
	}//end events()

	/**
	 * The apps as written, each with the time it was first seen and the time its version last changed.
	 *
	 * @param array<int, mixed> $before The stored apps.
	 * @param array<int, mixed> $after  The apps as written.
	 * @param string            $now    The time of the write, ISO 8601.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-002-an-environment-holds-its-nextcloud-version-and-its-apps-with-installed-versions
	 */
	public static function stampApps(array $before, array $after, string $now): array {
		$old     = self::appsById(apps: $before);
		$stamped = [];
		foreach (self::appsById(apps: $after) as $appId => $app) {
			$known = ($old[$appId] ?? null);
			$app['firstSeenAt'] = (string) ($known['firstSeenAt'] ?? ($app['firstSeenAt'] ?? $now));
			$app['updatedAt']   = self::updatedAt(known: $known, app: $app, now: $now);
			$stamped[] = $app;
		}

		return $stamped;
	}//end stampApps()

	/**
	 * The apps of a list keyed by app id; entries without an app id are dropped.
	 *
	 * @param mixed $apps The stored or written list.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function appsById(mixed $apps): array {
		$byId = [];
		foreach ((is_array($apps) === true ? $apps : []) as $app) {
			if (is_array($app) === false) {
				continue;
			}

			$appId = trim((string) ($app['appId'] ?? ''));
			if ($appId !== '') {
				$byId[$appId] = $app;
			}
		}

		return $byId;
	}//end appsById()

	/**
	 * The event for one app present after the write, or null when it did not change.
	 *
	 * @param string                    $appId The app id.
	 * @param array<string, mixed>|null $old   The stored app, null when new.
	 * @param array<string, mixed>      $new   The written app.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function appEvent(string $appId, ?array $old, array $new): ?array {
		$name       = self::nameOf(app: $new, appId: $appId);
		$newVersion = (string) ($new['installedVersion'] ?? '');
		if ($old === null) {
			return [
				'type' => 'app-installed',
				'appId' => $appId,
				'label' => trim($name . ' ' . $newVersion) . ' geïnstalleerd',
				'toVersion' => $newVersion,
			];
		}

		$oldVersion = (string) ($old['installedVersion'] ?? '');
		if ($oldVersion === $newVersion) {
			return null;
		}

		return [
			'type' => 'app-updated',
			'appId' => $appId,
			'label' => $name . ' bijgewerkt naar ' . $newVersion,
			'fromVersion' => $oldVersion,
			'toVersion' => $newVersion,
		];
	}//end appEvent()

	/**
	 * The updated time of an app: kept while its version stays, now when it changed or is new.
	 *
	 * @param array<string, mixed>|null $known The stored app.
	 * @param array<string, mixed>      $app   The written app.
	 * @param string                    $now   The time of the write.
	 *
	 * @return string
	 */
	private static function updatedAt(?array $known, array $app, string $now): string {
		if ($known !== null && (string) ($known['installedVersion'] ?? '') === (string) ($app['installedVersion'] ?? '')) {
			return (string) ($known['updatedAt'] ?? $now);
		}

		return $now;
	}//end updatedAt()

	/**
	 * The display name of an app, falling back to its id.
	 *
	 * @param array<string, mixed> $app   The app.
	 * @param string               $appId Its id.
	 *
	 * @return string
	 */
	private static function nameOf(array $app, string $appId): string {
		$name = trim((string) ($app['name'] ?? ''));
		if ($name === '') {
			return $appId;
		}

		return $name;
	}//end nameOf()
}//end class
