<?php

/**
 * The status a gebruik should have by its start dates.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl
 * @version   GIT: <git_id>
 * @link      https://github.com/conduction/nextcloud-software-catalog
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use DateTime;
use Exception;
use Psr\Log\LoggerInterface;

/**
 * Reads a gebruik's status start dates and picks the status of the latest one that has begun.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class GebruikStatusDates {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logs a start date that does not parse.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Build the status → start-date map from a gebruik payload.
	 *
	 * @param array $gebruikData The decoded gebruik object data
	 *
	 * @return array<string,string|null> The status-to-date-string map
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function statusDates(array $gebruikData): array {
		return [
			'Acquisition' => $gebruikData['startDateAcquisition'] ?? null,
			'Planned' => $gebruikData['startDatePlanned'] ?? null,
			'In production' => $gebruikData['startDateInProduction'] ?? null,
			'To be phased out' => $gebruikData['startDateOutPhasing'] ?? null,
			'Phased out' => $gebruikData['startDateOutPhased'] ?? null,
		];
	}//end statusDates()

	/**
	 * Pick the status whose start-date is the latest non-future one.
	 *
	 * Logs (and skips) entries with an unparseable date string.
	 *
	 * @param array<string,string|null> $statusDates The status-to-date map
	 * @param string $gebruikUuid The gebruik UUID (for logging)
	 *
	 * @return array{0: string|null, 1: DateTime|null} Tuple of [targetStatus, targetDate]
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function latestEligible(array $statusDates, string $gebruikUuid): array {
		$now = new DateTime();
		$target = [null, null];

		foreach ($statusDates as $status => $dateString) {
			$entry = ['gebruikId' => $gebruikUuid, 'status' => $status, 'dateString' => $dateString];
			$date = $this->eligibleDate(entry: $entry, now: $now);
			if ($date !== null && ($target[1] === null || $date > $target[1])) {
				$target = [$status, $date];
			}
		}

		return $target;
	}//end latestEligible()

	/**
	 * The start date of one status, when it is set, parses and is not in the future.
	 *
	 * @param array{gebruikId: string, status: string, dateString: string|null} $entry The gebruik UUID, the status
	 *                                                                                 and its date string.
	 * @param DateTime                                                          $now   The reference moment.
	 *
	 * @return DateTime|null
	 */
	private function eligibleDate(array $entry, DateTime $now): ?DateTime {
		if (empty($entry['dateString']) === true) {
			return null;
		}

		$date = $this->parsedStatusDate(entry: $entry);
		if ($date === null || $date > $now) {
			return null;
		}

		return $date;
	}//end eligibleDate()

	/**
	 * Parse a status date string, logging and skipping one that does not parse.
	 *
	 * @param array{gebruikId: string, status: string, dateString: string} $entry The gebruik UUID, the status and
	 *                                                                            its date string.
	 *
	 * @return DateTime|null
	 */
	private function parsedStatusDate(array $entry): ?DateTime {
		try {
			return new DateTime($entry['dateString']);
		} catch (Exception $e) {
			$this->logger->warning('Invalid date format', ['app' => 'stackiq'] + $entry + ['error' => $e->getMessage()]);
			return null;
		}
	}//end parsedStatusDate()
}//end class
