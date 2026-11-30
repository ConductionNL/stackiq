<?php

/**
 * The overdue count of the standards bulk update.
 *
 * Keeps how many applications' standards are out of step with their
 * compliance claims, as the last dry run (the daily job) or the last Update
 * all counted it, so the Data tab's bulk update card reads one stored value
 * instead of running the sync (board SkSettingsData, Achterstallig).
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use DateTimeInterface;
use JsonException;
use OCP\IAppConfig;

/**
 * Stores and reads the overdue count.
 *
 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */
class StandardsOverdueRecord {

	/**
	 * The app configuration key that holds the count.
	 */
	public const CONFIG_KEY = 'standards_overdue';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $config The app configuration.
	 */
	public function __construct(
		private readonly IAppConfig $config,
	) {
	}//end __construct()

	/**
	 * Keep the overdue count of a bulk sync result.
	 *
	 * A dry run's `modulesUpdated` are the overdue applications. After a real
	 * run those are up to date, so only the modules that failed stay overdue.
	 *
	 * @param array<string, mixed> $results   The bulk sync's results.
	 * @param bool                 $dryRun    Whether the run saved nothing.
	 * @param DateTimeInterface    $checkedAt When it ran.
	 *
	 * @return array{overdue: int, checkedAt: string} The count as stored.
	 *
	 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
	 */
	public function record(array $results, bool $dryRun, DateTimeInterface $checkedAt): array {
		$overdue = 0;
		if ($dryRun === true) {
			$overdue = (int) ($results['modulesUpdated'] ?? 0);
		}

		if ($dryRun === false && is_array($results['errors'] ?? null) === true) {
			$overdue = count($results['errors']);
		}

		$stored = ['overdue' => $overdue, 'checkedAt' => $checkedAt->format(DateTimeInterface::ATOM)];
		$this->config->setValueString(
			app: 'stackiq',
			key: self::CONFIG_KEY,
			value: json_encode($stored, JSON_THROW_ON_ERROR),
			lazy: true
		);

		return $stored;
	}//end record()

	/**
	 * The stored count, or null when nothing has counted yet.
	 *
	 * @return array{overdue: int, checkedAt: string}|null
	 *
	 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
	 */
	public function read(): ?array {
		$raw = $this->config->getValueString(app: 'stackiq', key: self::CONFIG_KEY, default: '', lazy: true);
		if ($raw === '') {
			return null;
		}

		try {
			$decoded = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			return null;
		}

		if (is_array($decoded) === false || isset($decoded['overdue'], $decoded['checkedAt']) === false) {
			return null;
		}

		return ['overdue' => (int) $decoded['overdue'], 'checkedAt' => (string) $decoded['checkedAt']];
	}//end read()
}//end class
