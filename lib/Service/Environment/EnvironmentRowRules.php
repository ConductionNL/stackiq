<?php

/**
 * Stackiq EnvironmentRowRules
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
 * What the pre-save guard does to a write on an environment or on one of its rows.
 *
 * Pure: the guard reads the stored objects and applies the patch or the refusal.
 *
 * @spec openspec/changes/client-environment-installation/design.md
 */
final class EnvironmentRowRules {

	/**
	 * The schemas whose rows hang off an environment and carry its client.
	 *
	 * @var list<string>
	 */
	public const CHILD_SCHEMAS = ['environmentEvent', 'environmentCheck', 'availabilityDay', 'backupRun', 'maintenanceWindow'];

	/**
	 * The child schemas a self-hosted environment has no rows of.
	 *
	 * @var list<string>
	 */
	public const HOSTED_ONLY = ['environmentCheck', 'availabilityDay', 'backupRun'];

	/**
	 * The fields staff own: a feed never writes them.
	 *
	 * @var list<string>
	 */
	public const STAFF_FIELDS = ['client', 'clientName', 'status', 'packageName', 'subscription', 'supportTier', 'supportContract', 'hostingParty'];

	/**
	 * The report sources a feed or report stamps.
	 *
	 * @var list<string>
	 */
	public const FEED_SOURCES = ['platform', 'instance', 'probe', 'self-report'];

	/**
	 * The environment statuses a portal and keepiq see.
	 *
	 * @var list<string>
	 */
	public const LIVE_STATUSES = ['active', 'suspended'];

	/**
	 * The patch or refusal for a row that hangs off an environment.
	 *
	 * The client comes from the environment, never from the request. A
	 * planned or retired environment gives its new rows no client, so no
	 * portal reads them.
	 *
	 * @param string                    $schema      The row's schema slug.
	 * @param array<string, mixed>      $row         The row as written.
	 * @param array<string, mixed>|null $environment The environment it names, null when it names none or it is gone.
	 *
	 * @return array{refusal: string|null, patch: array<string, mixed>}
	 *
	 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-006-a-self-hosted-environment-has-no-health-or-back-up-rows
	 */
	public static function childPatch(string $schema, array $row, ?array $environment): array {
		if ($environment === null) {
			if ($schema === 'maintenanceWindow') {
				return ['refusal' => null, 'patch' => []];
			}

			return ['refusal' => 'The environment this row names does not exist.', 'patch' => []];
		}

		if (in_array($schema, self::HOSTED_ONLY, true) === true && ($environment['kind'] ?? '') === 'self-hosted') {
			return ['refusal' => 'A self-hosted environment has no health, availability or back-up rows.', 'patch' => []];
		}

		$client = null;
		if (in_array(($environment['status'] ?? ''), self::LIVE_STATUSES, true) === true) {
			$client = ($environment['client'] ?? null);
		}

		$patch = [];
		if (($row['client'] ?? null) !== $client) {
			$patch['client'] = $client;
		}

		return ['refusal' => null, 'patch' => $patch];
	}//end childPatch()

	/**
	 * The patch for an environment write: a feed never writes what staff own, and a new feed environment waits for a client.
	 *
	 * A write is a feed write when it stamps a new report time with a feed source.
	 *
	 * @param array<string, mixed>|null $stored  The stored environment, null on create.
	 * @param array<string, mixed>      $written The environment as written.
	 *
	 * @return array<string, mixed> The fields to overwrite.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-002-integriq-never-writes-what-staff-own-and-a-new-source-waits-for-a-client
	 */
	public static function feedPatch(?array $stored, array $written): array {
		if (self::isFeedWrite(stored: $stored, written: $written) === false) {
			return [];
		}

		if ($stored === null) {
			return ['status' => 'planned', 'client' => null, 'clientName' => null];
		}

		$patch = [];
		foreach (self::STAFF_FIELDS as $field) {
			$value = ($stored[$field] ?? null);
			if (($written[$field] ?? null) !== $value) {
				$patch[$field] = $value;
			}
		}

		return $patch;
	}//end feedPatch()

	/**
	 * Whether a write comes from a feed: it carries a feed source and a report time that changed.
	 *
	 * @param array<string, mixed>|null $stored  The stored environment.
	 * @param array<string, mixed>      $written The environment as written.
	 *
	 * @return bool
	 */
	public static function isFeedWrite(?array $stored, array $written): bool {
		if (in_array(($written['reportSource'] ?? ''), self::FEED_SOURCES, true) === false) {
			return false;
		}

		$reportedAt = (string) ($written['lastReportedAt'] ?? '');
		return $reportedAt !== '' && $reportedAt !== (string) ($stored['lastReportedAt'] ?? '');
	}//end isFeedWrite()

	/**
	 * The `failingSince` of a check as written: set on the first failure, kept while it fails, cleared on a pass.
	 *
	 * @param array<string, mixed>|null $stored  The stored check.
	 * @param array<string, mixed>      $written The check as written.
	 *
	 * @return array<string, mixed> The patch.
	 *
	 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-004-an-outage-is-logged-as-an-incident-event
	 */
	public static function checkPatch(?array $stored, array $written): array {
		$failing = null;
		if (($written['state'] ?? '') === 'failed') {
			$failing = (string) ($written['checkedAt'] ?? '');
			if (($stored['state'] ?? '') === 'failed' && (string) ($stored['failingSince'] ?? '') !== '') {
				$failing = (string) $stored['failingSince'];
			}
		}

		if (($written['failingSince'] ?? null) === $failing) {
			return [];
		}

		return ['failingSince' => $failing];
	}//end checkPatch()

	/**
	 * The id a relation value names: a plain id, or an object carrying `id` or `uuid`.
	 *
	 * @param mixed $value The stored relation.
	 *
	 * @return string The id, '' when it names none.
	 */
	public static function idOf(mixed $value): string {
		if (is_string($value) === true) {
			return trim($value);
		}

		if (is_array($value) === true) {
			foreach (['id', 'uuid'] as $key) {
				if (is_string($value[$key] ?? null) === true && $value[$key] !== '') {
					return $value[$key];
				}
			}
		}

		return '';
	}//end idOf()
}//end class
