<?php

/**
 * Last ArchiMate round-trip check.
 *
 * Keeps the report of the last round-trip check in stackiq's app configuration,
 * so the Data tab's ArchiMate card can say when the model was last checked and
 * what came back (board SkSettingsData). Only the report is kept: the
 * AMEF register is never written.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\ArchiMate
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\ArchiMate;

use DateTimeInterface;
use OCA\Stackiq\Service\AppConfigJson;
use OCP\IAppConfig;

/**
 * Stores and reads the report of the last round-trip check.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */
class LastRoundTripCheck {

	/**
	 * The app configuration key that holds the last report.
	 */
	public const CONFIG_KEY = 'archimate_last_round_trip_check';

	/**
	 * The most examples kept per category, so the stored report stays small.
	 */
	public const MAX_EXAMPLES = 10;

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
	 * Keep a report as the last check, with when it ran and on which file.
	 *
	 * @param array<string, mixed> $report    The report the check answered.
	 * @param string               $fileName  The name of the checked exchange file.
	 * @param DateTimeInterface    $checkedAt When the check ran.
	 *
	 * @return array<string, mixed> The report as stored.
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
	 */
	public function record(array $report, string $fileName, DateTimeInterface $checkedAt): array {
		$stored = self::trimmed(report: $report);
		$stored['fileName'] = $fileName;
		$stored['checkedAt'] = $checkedAt->format(DateTimeInterface::ATOM);

		$this->store()->write(value: $stored);

		return $stored;
	}//end record()

	/**
	 * The last check's report, or null when no check has run yet.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
	 */
	public function read(): ?array {
		$decoded = $this->store()->read();
		if ($decoded === null || isset($decoded['checkedAt']) === false) {
			return null;
		}

		return $decoded;
	}//end read()

	/**
	 * The app config value the report lives in.
	 *
	 * @return AppConfigJson
	 */
	private function store(): AppConfigJson {
		return new AppConfigJson(config: $this->config, key: self::CONFIG_KEY);
	}//end store()

	/**
	 * The report without the success flag and with at most MAX_EXAMPLES examples per category.
	 *
	 * @param array<string, mixed> $report The report the check answered.
	 *
	 * @return array<string, mixed>
	 */
	private static function trimmed(array $report): array {
		unset($report['success']);

		$categories = $report['categories'] ?? null;
		if (is_array($categories) === false) {
			return $report;
		}

		foreach ($categories as $key => $category) {
			if (is_array($category) === true && is_array($category['examples'] ?? null) === true) {
				$categories[$key]['examples'] = array_slice($category['examples'], 0, self::MAX_EXAMPLES);
			}
		}

		$report['categories'] = $categories;

		return $report;
	}//end trimmed()
}//end class
