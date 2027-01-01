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
	 * @return float|null
	 *
	 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-vendor-rollup-and-the-organisation-report-are-backend-answers
	 */
	public function forUsages(array $usageIds, array $rows): ?float {
		$total    = 0.0;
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
	 * @param float|null $amount The amount, or null when it is no number.
	 * @param mixed          $period The cost period.
	 *
	 * @return float
	 */
	private static function yearly(float|null $amount, mixed $period): float {
		if ($amount === null) {
			return 0.0;
		}

		return match ($period) {
			'Monthly'  => ($amount * 12.0),
			'Annually' => $amount,
			default    => 0.0,
		};
	}//end yearly()

	/**
	 * A cost as a number: a finite number as it is, a non-empty numeric string with a decimal comma read, else null.
	 *
	 * @param mixed $value The raw cost.
	 *
	 * @return float|null
	 */
	private static function amount(mixed $value): ?float {
		if (is_int($value) === true || is_float($value) === true) {
			return self::finite(value: (float)$value);
		}

		if (is_string($value) === false) {
			return null;
		}

		return self::numericText(text: $value);
	}//end amount()

	/**
	 * A numeric string as a number, its first comma read as the decimal point; null when it is no finite number.
	 *
	 * @param string $text The text.
	 *
	 * @return float|null
	 */
	private static function numericText(string $text): ?float {
		$text = preg_replace('/,/', '.', $text, 1);
		if (trim((string)$text) === '' || is_numeric($text) === false) {
			return null;
		}

		return self::finite(value: (float)$text);
	}//end numericText()

	/**
	 * A number, or null when it is infinite or not a number.
	 *
	 * @param float $value The number.
	 *
	 * @return float|null
	 */
	private static function finite(float $value): ?float {
		if (is_finite($value) === false) {
			return null;
		}

		return $value;
	}//end finite()
}//end class
