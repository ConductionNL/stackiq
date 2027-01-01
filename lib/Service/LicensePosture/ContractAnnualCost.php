<?php

/**
 * The yearly cost of the contracts of a set of usages.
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
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-vendor-rollup-and-the-organisation-report-are-backend-answers
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\LicensePosture;

/**
 * Adds contract costs up as `annualisedCost` and `totalAnnualisedCost` in `src/utils/contractCost.js` do.
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-vendor-rollup-and-the-organisation-report-are-backend-answers
 */
final class ContractAnnualCost {
	/**
	 * The annualised cost of the contracts of the given usages, or null when none applies.
	 *
	 * @param array<string, bool>                                    $usageIds The usage uuids, as keys.
	 * @param array<int, array{usage: string, cost: mixed, period: mixed}> $rows     The contracts' usage, cost and period.
	 *
	 * @return float|int|null
	 *
	 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-vendor-rollup-and-the-organisation-report-are-backend-answers
	 */
	public function forUsages(array $usageIds, array $rows): float|int|null {
		$total    = 0;
		$relevant = false;
		foreach ($rows as $row) {
			if ($row['usage'] === '' || isset($usageIds[$row['usage']]) === false) {
				continue;
			}

			$relevant = true;
			$total   += self::yearly(amount: self::amount(value: $row['cost']), period: $row['period']);
		}

		if ($relevant === false) {
			return null;
		}

		return $total;
	}//end forUsages()

	/**
	 * One contract's yearly amount: monthly times twelve, annual as it is, one-off and unknown periods zero.
	 *
	 * @param float|int|null $amount The amount, or null when it is no number.
	 * @param mixed          $period The cost period.
	 *
	 * @return float|int
	 */
	private static function yearly(float|int|null $amount, mixed $period): float|int {
		if ($amount === null) {
			return 0;
		}

		return match ($period) {
			'Monthly'  => ($amount * 12),
			'Annually' => $amount,
			default    => 0,
		};
	}//end yearly()

	/**
	 * A cost as a number: a finite number as it is, a non-empty numeric string with a decimal comma read, else null.
	 *
	 * @param mixed $value The raw cost.
	 *
	 * @return float|int|null
	 */
	private static function amount(mixed $value): float|int|null {
		if (is_int($value) === true || (is_float($value) === true && is_finite($value) === true)) {
			return $value;
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		$text = preg_replace('/,/', '.', $value, 1);
		if (is_numeric($text) === false || is_finite((float)$text) === false) {
			return null;
		}

		return ($text + 0);
	}//end amount()
}//end class
