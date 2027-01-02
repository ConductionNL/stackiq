<?php

/**
 * The seat rows of the licence posture.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\LicensePosture
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/licence-seats/spec.md#requirement-req-lsc-003-the-license-posture-page-shall-list-every-counted-licence-contract-with-its-seat-state-over-use-first
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\LicensePosture;

/**
 * One row per counted licence contract, as `seatRows` in `src/utils/licensePosture.js` gives them.
 *
 * @spec openspec/specs/licence-seats/spec.md#requirement-req-lsc-003-the-license-posture-page-shall-list-every-counted-licence-contract-with-its-seat-state-over-use-first
 */
final class LicensePostureSeats {
	use LicenseRecords;

	/**
	 * Metrics that do not count seats.
	 */
	public const UNCOUNTED_METRICS = ['Per organisation', 'Other'];

	/**
	 * The seat row of every contract that counts its licences, over-licence rows first (most over first).
	 * A contract is left out when its metric is uncounted or empty, or when `licencesBought` is empty.
	 *
	 * @param array<int, array<string, mixed>> $contracts The contract records.
	 * @param array<int, array<string, mixed>> $usages    The usage records, to find the application and the organisation.
	 *
	 * @return array<int, array{contractId: string, contractNumber: string, moduleId: string, consumerId: string,
	 *     metric: string, bought: int, inUse: int|null, state: string, over: int}>
	 *
	 * @spec openspec/specs/licence-seats/spec.md#requirement-req-lsc-003-the-license-posture-page-shall-list-every-counted-licence-contract-with-its-seat-state-over-use-first
	 */
	public function rows(array $contracts, array $usages): array {
		$usageIndex = $this->usageIndex(usages: $usages);
		$rows       = [];
		foreach ($contracts as $record) {
			$row = $this->row(record: $record, usageIndex: $usageIndex);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		usort($rows, static fn (array $left, array $right): int => self::compare(left: $left, right: $right));

		return $rows;
	}//end rows()

	/**
	 * Over-licence rows first, the most over first.
	 *
	 * @param array<string, mixed> $left  A seat row.
	 * @param array<string, mixed> $right Another seat row.
	 *
	 * @return int
	 */
	private static function compare(array $left, array $right): int {
		$byRank = (self::rank(row: $left) <=> self::rank(row: $right));
		if ($byRank !== 0) {
			return $byRank;
		}

		return ($right['over'] <=> $left['over']);
	}//end compare()

	/**
	 * The usage data by usage id.
	 *
	 * @param array<int, array<string, mixed>> $usages The usage records.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function usageIndex(array $usages): array {
		$index = [];
		foreach ($usages as $record) {
			$id = self::recordId(record: $record);
			if ($id !== '') {
				$index[$id] = self::dataOf(record: $record);
			}
		}

		return $index;
	}//end usageIndex()

	/**
	 * The seat row of one contract, null when it counts no seats.
	 *
	 * @param mixed                                $record     The contract record.
	 * @param array<string, array<string, mixed>> $usageIndex The usage data by id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function row(mixed $record, array $usageIndex): ?array {
		$data   = self::dataOf(record: $record);
		$metric = $data['licenceMetric'] ?? '';
		$bought = self::seatCount(value: ($data['licencesBought'] ?? null));
		if (is_string($metric) === false || $metric === '' || $bought === null || in_array($metric, self::UNCOUNTED_METRICS, true) === true) {
			return null;
		}

		$usage = ($usageIndex[self::relationId(value: ($data['usage'] ?? null))] ?? []);

		return $this->rowOf(record: $record, counts: ['metric' => $metric, 'bought' => $bought, 'usage' => $usage]);
	}//end row()

	/**
	 * The seat row of a counted contract.
	 *
	 * @param mixed                $record The contract record.
	 * @param array<string, mixed> $counts The metric, the licences bought and the contract's usage data.
	 *
	 * @return array<string, mixed>
	 */
	private function rowOf(mixed $record, array $counts): array {
		$data  = self::dataOf(record: $record);
		$inUse = self::seatCount(value: ($data['licencesInUse'] ?? null));

		return [
			'contractId'     => self::recordId(record: $record),
			'contractNumber' => (string)($data['contractNumber'] ?? ''),
			'moduleId'       => self::relationId(value: ($counts['usage']['module'] ?? null)),
			'consumerId'     => self::relationId(value: ($counts['usage']['consumer'] ?? null)),
			'metric'         => $counts['metric'],
			'bought'         => $counts['bought'],
			'inUse'          => $inUse,
			'state'          => self::state(inUse: $inUse, bought: $counts['bought']),
			'over'           => self::over(inUse: $inUse, bought: $counts['bought']),
		];
	}//end rowOf()

	/**
	 * Where a counted contract stands: in use against bought.
	 *
	 * @param int|null $inUse  The licences in use, null when unknown.
	 * @param int      $bought The licences bought.
	 *
	 * @return string `unknown` without a count in use, `over` above what was bought, else `within`.
	 */
	private static function state(?int $inUse, int $bought): string {
		if ($inUse === null) {
			return 'unknown';
		}

		if ($inUse > $bought) {
			return 'over';
		}

		return 'within';
	}//end state()

	/**
	 * How many licences are in use above what was bought, 0 when none or not counted.
	 *
	 * @param int|null $inUse  The licences in use, null when unknown.
	 * @param int      $bought The licences bought.
	 *
	 * @return int
	 */
	private static function over(?int $inUse, int $bought): int {
		if ($inUse === null || $inUse <= $bought) {
			return 0;
		}

		return ($inUse - $bought);
	}//end over()

	/**
	 * The sort rank of a row: over-licence rows first.
	 *
	 * @param array<string, mixed> $row A seat row.
	 *
	 * @return int 0 for an over-licence row, else 1.
	 */
	private static function rank(array $row): int {
		if ($row['state'] === 'over') {
			return 0;
		}

		return 1;
	}//end rank()

	/**
	 * A licence count: a whole number of zero or more, or null when empty or not one.
	 *
	 * @param mixed $value The raw field value.
	 *
	 * @return int|null
	 */
	private static function seatCount(mixed $value): ?int {
		if (is_numeric($value) === false || (float)$value < 0 || floor((float)$value) !== (float)$value) {
			return null;
		}

		return (int)$value;
	}//end seatCount()

	/**
	 * The id of a record, in the envelope or the data bag.
	 *
	 * @param mixed $record A record.
	 *
	 * @return string The id, or '' when it has none.
	 */
	private static function recordId(mixed $record): string {
		if (is_array($record) === false) {
			return '';
		}

		return self::relationId(value: ($record['id'] ?? $record['uuid'] ?? $record['@self']['id'] ?? self::dataOf(record: $record)['id'] ?? ''));
	}//end recordId()
}//end class
