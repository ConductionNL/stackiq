<?php

/**
 * Stackiq ReportPayload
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
 * The fields a report may carry, and nothing else. Pure.
 *
 * A self-hosted report carries the Nextcloud version and the apps. An
 * operator-run instance may also report a back-up run (the AIO back-up
 * script); a self-hosted environment never has back-up rows.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
 */
final class ReportPayload {

	/**
	 * The most apps one report may list.
	 */
	public const MAX_APPS = 500;

	/**
	 * The back-up kinds a report may name.
	 *
	 * @var list<string>
	 */
	private const BACKUP_KINDS = ['daily', 'database', 'offsite-copy', 'restore-test'];

	/**
	 * The back-up results a report may name.
	 *
	 * @var list<string>
	 */
	private const BACKUP_RESULTS = ['succeeded', 'failed', 'running'];

	/**
	 * The whitelisted report, or a refusal.
	 *
	 * @param array<string, mixed> $body The decoded request body.
	 *
	 * @return array{refusal: string|null, inventory: array<string, mixed>, backupRun: array<string, mixed>|null}
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
	 */
	public static function parse(array $body): array {
		$inventory = [];
		$version   = $body['nextcloudVersion'] ?? null;
		if ($version !== null) {
			if (is_string($version) === false || preg_match('/^\d+(\.\d+){0,3}$/', trim($version)) !== 1) {
				return self::refused(why: 'nextcloudVersion must be a version such as 31.0.4.');
			}

			$inventory['nextcloudVersion'] = trim($version);
		}

		if (array_key_exists('apps', $body) === true) {
			$apps = self::apps(apps: $body['apps']);
			if ($apps === null) {
				return self::refused(why: 'apps must be a list of {id, version, enabled}, at most ' . self::MAX_APPS . '.');
			}

			$inventory['apps'] = $apps;
		}

		$backup = null;
		if (array_key_exists('backupRun', $body) === true) {
			$backup = self::backupRun(run: $body['backupRun']);
			if ($backup === null) {
				return self::refused(why: 'backupRun must have a kind, a result and a startedAt time.');
			}
		}

		if ($inventory === [] && $backup === null) {
			return self::refused(why: 'A report names a nextcloudVersion, apps or a backupRun.');
		}

		return ['refusal' => null, 'inventory' => $inventory, 'backupRun' => $backup];
	}//end parse()

	/**
	 * The apps as stored, or null when the list is malformed.
	 *
	 * @param mixed $apps The reported list.
	 *
	 * @return list<array<string, mixed>>|null
	 */
	private static function apps(mixed $apps): ?array {
		if (is_array($apps) === false || array_is_list($apps) === false || count($apps) > self::MAX_APPS) {
			return null;
		}

		$stored = [];
		foreach ($apps as $app) {
			$id = (is_array($app) === true) ? ($app['id'] ?? null) : null;
			if (is_string($id) === false || preg_match('/^[a-z0-9_\-]{1,64}$/i', $id) !== 1) {
				return null;
			}

			$stored[] = [
				'appId' => $id,
				'installedVersion' => substr((string) (is_scalar($app['version'] ?? null) === true ? $app['version'] : ''), 0, 64),
				'enabled' => (($app['enabled'] ?? true) !== false),
			];
		}

		return $stored;
	}//end apps()

	/**
	 * The back-up run as stored, or null when it is malformed.
	 *
	 * @param mixed $run The reported run.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function backupRun(mixed $run): ?array {
		if (is_array($run) === false
			|| in_array(($run['kind'] ?? null), self::BACKUP_KINDS, true) === false
			|| in_array(($run['result'] ?? null), self::BACKUP_RESULTS, true) === false
			|| Freshness::parse(value: (string) (is_string($run['startedAt'] ?? null) === true ? $run['startedAt'] : '')) === null
		) {
			return null;
		}

		$stored = ['kind' => $run['kind'], 'result' => $run['result'], 'startedAt' => $run['startedAt']];
		if (is_string($run['finishedAt'] ?? null) === true && Freshness::parse(value: $run['finishedAt']) !== null) {
			$stored['finishedAt'] = $run['finishedAt'];
		}

		if (is_int($run['sizeBytes'] ?? null) === true && $run['sizeBytes'] >= 0) {
			$stored['sizeBytes'] = $run['sizeBytes'];
		}

		return $stored;
	}//end backupRun()

	/**
	 * A refusal.
	 *
	 * @param string $why Why.
	 *
	 * @return array{refusal: string, inventory: array<string, mixed>, backupRun: null}
	 */
	private static function refused(string $why): array {
		return ['refusal' => $why, 'inventory' => [], 'backupRun' => null];
	}//end refused()
}//end class
