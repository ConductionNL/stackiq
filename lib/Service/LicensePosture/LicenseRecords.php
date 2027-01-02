<?php

/**
 * What the licence posture classes read from a record.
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
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\LicensePosture;

use DateTimeImmutable;
use Throwable;

/**
 * Reading modules, usages and relations out of the records OpenRegister answers, in every id and wrapping shape.
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
 */
trait LicenseRecords {
	public const OPEN = 'Open source';

	public const CLOSED = 'Closed source';

	public const UNKNOWN = 'Unknown';

	/**
	 * The contracts as the rows the cost is added up from: the usage they belong to, the amount and the period.
	 *
	 * @param array<int, array<string, mixed>> $contracts The contract records.
	 *
	 * @return array<int, array{usage: string, cost: mixed, period: mixed}>
	 */
	private function costRows(array $contracts): array {
		$rows = [];
		foreach ($contracts as $record) {
			$contract = self::dataOf(record: $record);
			$rows[]   = [
				'usage'  => self::relationId(value: ($contract['usage'] ?? null)),
				'cost'   => ($contract['cost'] ?? null),
				'period' => ($contract['costPeriod'] ?? null),
			];
		}

		return $rows;
	}//end costRows()

	/**
	 * The module data bags by module id, skipping a module without an id.
	 *
	 * @param array<int, array<string, mixed>> $modules The module records.
	 *
	 * @return array<string, array<string, mixed>> The module data by id.
	 */
	private function moduleIndex(array $modules): array {
		$index = [];
		foreach ($modules as $module) {
			$id = self::relationId(value: ($module['uuid'] ?? $module['id'] ?? ($module['@self']['id'] ?? null)));
			if ($id !== '') {
				$index[$id] = self::dataOf(record: $module);
			}
		}

		return $index;
	}//end moduleIndex()

	/**
	 * Whether a usage has started in production and is not phased out.
	 *
	 * @param array<string, mixed> $usage The usage data.
	 *
	 * @return boolean True when it is in production.
	 */
	private function inProduction(array $usage): bool {
		$started  = self::dated(value: ($usage['startDateInProduction'] ?? null));
		$finished = self::dated(value: ($usage['startDateOutPhased'] ?? null));

		return $started === true && $finished === false;
	}//end inProduction()

	/**
	 * Whether a value is a parseable date.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return boolean True when it is a non-blank, parseable date string.
	 */
	private static function dated(mixed $value): bool {
		if (is_string($value) === false || trim($value) === '') {
			return false;
		}

		try {
			new DateTimeImmutable($value);
		} catch (Throwable) {
			return false;
		}

		return true;
	}//end dated()

	/**
	 * The record's own data when it wraps it in `object`, else the record.
	 *
	 * @param mixed $record A record.
	 *
	 * @return array<string, mixed> The data bag.
	 */
	private static function dataOf(mixed $record): array {
		if (is_array($record) === false) {
			return [];
		}

		if (is_array($record['object'] ?? null) === true) {
			return $record['object'];
		}

		return $record;
	}//end dataOf()

	/**
	 * The id a relation value names: a string as it is, an object by its uuid or id.
	 *
	 * @param mixed $value A relation value.
	 *
	 * @return string The id, or '' when it names none.
	 */
	private static function relationId(mixed $value): string {
		if (is_string($value) === true) {
			return trim($value);
		}

		if (is_array($value) === false) {
			return '';
		}

		$id = ($value['uuid'] ?? $value['id'] ?? ($value['@self']['id'] ?? null));

		if (is_scalar($id) === true) {
			return trim((string)$id);
		}

		return '';
	}//end relationId()

	/**
	 * A licence type on the open, closed or unknown axis.
	 *
	 * @param mixed $value The raw `licentietype`.
	 *
	 * @return string One of the type constants.
	 */
	private static function licenseType(mixed $value): string {
		if ($value === self::OPEN || $value === self::CLOSED) {
			return $value;
		}

		return self::UNKNOWN;
	}//end licenseType()
}//end trait
