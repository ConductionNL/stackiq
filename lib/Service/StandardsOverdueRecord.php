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
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use DateTimeInterface;
use OCP\IAppConfig;

/**
 * Stores and reads the overdue count.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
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
	 * Keep a dry run's count: the modules it would update are overdue.
	 *
	 * @param array<string, mixed> $results   The dry run's results (ModuleStandardsPreview).
	 * @param DateTimeInterface    $checkedAt When it ran.
	 *
	 * @return array{overdue: int, checkedAt: string} The count as stored.
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
	 */
	public function recordPreview(array $results, DateTimeInterface $checkedAt): array {
		return $this->write(overdue: (int) ($results['modulesUpdated'] ?? 0), checkedAt: $checkedAt);
	}//end recordPreview()

	/**
	 * Keep the count after Update all: only the modules that failed stay overdue.
	 *
	 * @param array<string, mixed> $results   The bulk sync's results.
	 * @param DateTimeInterface    $checkedAt When it ran.
	 *
	 * @return array{overdue: int, checkedAt: string} The count as stored.
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
	 */
	public function recordRun(array $results, DateTimeInterface $checkedAt): array {
		$overdue = 0;
		if (is_array($results['errors'] ?? null) === true) {
			$overdue = count($results['errors']);
		}

		return $this->write(overdue: $overdue, checkedAt: $checkedAt);
	}//end recordRun()

	/**
	 * The stored count, or null when nothing has counted yet.
	 *
	 * @return array{overdue: int, checkedAt: string}|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
	 */
	public function read(): ?array {
		$decoded = (new AppConfigJson(config: $this->config, key: self::CONFIG_KEY))->read();
		if ($decoded === null || isset($decoded['overdue'], $decoded['checkedAt']) === false) {
			return null;
		}

		return ['overdue' => (int) $decoded['overdue'], 'checkedAt' => (string) $decoded['checkedAt']];
	}//end read()

	/**
	 * Store one count.
	 *
	 * @param int               $overdue   The overdue applications.
	 * @param DateTimeInterface $checkedAt When it was counted.
	 *
	 * @return array{overdue: int, checkedAt: string} The count as stored.
	 */
	private function write(int $overdue, DateTimeInterface $checkedAt): array {
		$stored = ['overdue' => $overdue, 'checkedAt' => $checkedAt->format(DateTimeInterface::ATOM)];
		(new AppConfigJson(config: $this->config, key: self::CONFIG_KEY))->write(value: $stored);

		return $stored;
	}//end write()
}//end class
