<?php

/**
 * Portfolio Rationalization Report — pure derivation helpers.
 *
 * Extracted from `PortfolioReportService` to keep that class's cyclomatic/
 * class complexity under the project's PHPMD threshold (mirrors
 * `ViewQueryBuilder`, extracted from `ViewService` for the same reason).
 * Every method here is a pure function over its arguments — no I/O, no
 * OpenRegister calls — mirroring `src/utils/lifecyclePhase.js` and
 * `src/utils/contractCost.js` so the frontend roadmap/cost views and this
 * backend aggregate agree on the same rules for the same inputs
 * (design.md Decision 3).
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use DateTimeImmutable;

/**
 * Pure derivation helpers for the portfolio rationalization report.
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md
 */
class PortfolioReportDerivation {
	use ParsesStoredDates;

	/**
	 * End-of-support "approaching" look-ahead window in days, matching
	 * `application-lifecycle-tracking`'s default `eol_warning_window_days`.
	 */
	public const EOL_WINDOW_DAYS = 180;

	/**
	 * The TIME class per business value band and technical fit band.
	 */
	private const TIME_CLASSIFICATION = [
		'high' => [
			'high' => 'Invest',
			'low' => 'Migrate',
		],
		'low' => [
			'high' => 'Tolerate',
			'low' => 'Eliminate',
		],
	];

	/**
	 * Derive the lifecycle phase of a gebruik — the most advanced phase
	 * whose start date is in the past. Mirrors `src/utils/lifecyclePhase.js`
	 * `derivePhase()`.
	 *
	 * @param array<string,mixed> $usage The gebruik data bag.
	 * @param DateTimeImmutable $now Reference moment.
	 *
	 * @return string The derived phase.
	 *
	 * @spec openspec/specs/application-lifecycle-tracking/spec.md
	 */
	public function deriveLifecyclePhase(array $usage, DateTimeImmutable $now): string {
		$steps = [
			'Phased out' => 'startDateOutPhased',
			'To be phased out' => 'startDateOutPhasing',
			'In production' => 'startDateInProduction',
			'Planned' => 'startDatePlanned',
			'Acquisition' => 'startDateAcquisition',
		];

		foreach ($steps as $phase => $field) {
			$date = $this->parseDate(value: $usage[$field] ?? null);
			if ($date !== null && $date <= $now) {
				return $phase;
			}
		}

		return 'Onbekend';
	}//end deriveLifecyclePhase()

	/**
	 * Derive end-of-support state from a moduleVersie. Mirrors
	 * `src/utils/lifecyclePhase.js` `endOfSupportState()`.
	 *
	 * @param array<string,mixed>|null $moduleVersion The linked moduleVersie data bag.
	 * @param DateTimeImmutable $now Reference moment.
	 *
	 * @return array{passed: bool, withdrawn: bool, endDate: string|null, withdrawnDate: string|null}
	 *
	 * @spec openspec/specs/application-lifecycle-tracking/spec.md
	 */
	public function deriveEolState(?array $moduleVersion, DateTimeImmutable $now): array {
		$endRaw = $moduleVersion['dateEndSupport'] ?? null;
		$withdrawnRaw = $this->withdrawnDate(value: $moduleVersion['dateWithdrawn'] ?? null);
		$endDate = $this->stringOrNull(value: $endRaw);

		$end = $this->parseDate(value: $endRaw);

		return [
			'passed' => $end !== null && $end <= $now,
			'withdrawn' => $withdrawnRaw !== null,
			'endDate' => $endDate,
			'withdrawnDate' => $withdrawnRaw,
		];
	}//end deriveEolState()

	/**
	 * The withdrawn date as recorded, or null when it is not a non-blank string.
	 *
	 * @param mixed $value The raw `dateWithdrawn`.
	 *
	 * @return string|null The withdrawn date, or null.
	 */
	private function withdrawnDate(mixed $value): ?string {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return $value;
	}//end withdrawnDate()

	/**
	 * A value when it is a string, else null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null The string, or null.
	 */
	private function stringOrNull(mixed $value): ?string {
		if (is_string($value) === true) {
			return $value;
		}

		return null;
	}//end stringOrNull()

	/**
	 * Whether a moduleVersie's end-of-support falls within the approaching
	 * window. Mirrors `src/utils/lifecyclePhase.js` `isEolApproaching()`.
	 *
	 * @param array<string,mixed>|null $moduleVersion The linked moduleVersie data bag.
	 * @param DateTimeImmutable $now Reference moment.
	 *
	 * @return bool True when end-of-support is within `self::EOL_WINDOW_DAYS`.
	 *
	 * @spec openspec/specs/application-lifecycle-tracking/spec.md
	 */
	public function isEolApproaching(?array $moduleVersion, DateTimeImmutable $now): bool {
		$end = $this->parseDate(value: $moduleVersion['dateEndSupport'] ?? null);
		if ($end === null) {
			return false;
		}

		$horizon = $now->modify('+' . self::EOL_WINDOW_DAYS . ' days');

		return $end > $now && $end <= $horizon;
	}//end isEolApproaching()

	/**
	 * Render a report row's EOL status as a short CSV label.
	 *
	 * @param array<string,mixed> $row A report row (carries `eol.passed` and `eolApproaching`).
	 *
	 * @return string One of `passed`, `approaching`, `ok`.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-csv-export-of-the-portfolio-report
	 */
	public function eolStatusLabel(array $row): string {
		if ($row['eol']['passed'] === true) {
			return 'passed';
		}

		if ($row['eolApproaching'] === true) {
			return 'approaching';
		}

		return 'ok';
	}//end eolStatusLabel()

	/**
	 * Annualised cost of a single contract. Mirrors
	 * `src/utils/contractCost.js` `annualisedCost()`.
	 *
	 * @param array<string,mixed> $contract The contract data bag.
	 *
	 * @return array{annual: float, oneOff: float}
	 *
	 * @spec openspec/specs/contract-administration/spec.md
	 */
	public function annualisedCost(array $contract): array {
		$amount = $contract['cost'] ?? null;
		if (is_numeric($amount) === false) {
			return ['annual' => 0.0, 'oneOff' => 0.0];
		}

		$amount = (float)$amount;

		return match ($contract['costPeriod'] ?? null) {
			'Monthly' => ['annual' => $amount * 12.0, 'oneOff' => 0.0],
			'Annually' => ['annual' => $amount, 'oneOff' => 0.0],
			'One-off' => ['annual' => 0.0, 'oneOff' => $amount],
			default => ['annual' => 0.0, 'oneOff' => 0.0],
		};
	}//end annualisedCost()

	/**
	 * Resolve the uuid of a relation value that may be a plain string, a
	 * nested object (`{id: ...}` / `{uuid: ...}`), or null. Mirrors
	 * `src/utils/lifecyclePhase.js` `resolveUuid()`.
	 *
	 * @param mixed $value A relation value.
	 *
	 * @return string The resolved uuid, or '' when unresolved.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
	 */
	public function resolveRelationId(mixed $value): string {
		if (is_string($value) === true) {
			return trim($value);
		}

		if (is_array($value) === true) {
			$id = $value['uuid'] ?? $value['id'] ?? ($value['@self']['id'] ?? null);
			if (is_string($id) === true) {
				return trim($id);
			}

			return (string)($id ?? '');
		}

		return '';
	}//end resolveRelationId()

	/**
	 * Parse a date value, or null when blank/unparseable. Fails closed —
	 * never throws.
	 *
	 * @param mixed $value A raw date string.
	 *
	 * @return DateTimeImmutable|null The parsed date, or null.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
	 */
	public function parseDate(mixed $value): ?DateTimeImmutable {
		return $this->storedDate(value: $value);
	}//end parseDate()

	/**
	 * Normalize OpenRegister search results (ObjectEntity or plain array)
	 * into plain data-bag arrays.
	 *
	 * An entity's getObject() holds its properties only, so the organisation
	 * that owns the row is carried over as `_organisation`: the report costs
	 * only the contracts the reporting organisation owns, and without it every
	 * contract read from an entity was dropped.
	 *
	 * @param array<int,mixed> $results Raw search results.
	 *
	 * @return array<int,array<string,mixed>> Normalized data bags.
	 *
	 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/application-value-assessment/spec.md#requirement-the-portfolio-report-shows-each-usage-s-yearly-cost-beside-its-value-and-risk-scores-req-clr-016
	 */
	public function normalizeResults(array $results): array {
		return array_map(
			static function ($object) {
				if (is_array($object) === true) {
					return $object;
				}

				if (is_object($object) === false || method_exists($object, 'getObject') === false) {
					return [];
				}

				$data = $object->getObject();
				if (isset($data['_organisation']) === false
					&& isset($data['@self']['organisation']) === false
					&& method_exists($object, 'getOrganisation') === true
				) {
					$data['_organisation'] = $object->getOrganisation();
				}

				return $data;
			},
			$results
		);
	}//end normalizeResults()
	/**
	 * Read a 1 to 5 score, or null when it is absent or out of range.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return int|null The score.
	 *
	 * @spec openspec/specs/application-value-assessment/spec.md#requirement-req-ava-001-an-organisation-scores-each-application-it-uses-on-value-fit-and-risk
	 */
	private function score(mixed $value): ?int {
		if (is_numeric($value) === false) {
			return null;
		}

		$score = (int)$value;
		if ($score < 1 || $score > 5) {
			return null;
		}

		return $score;
	}//end score()

	/**
	 * The TIME class business value and technical fit point to. The same rule as
	 * the usage schema's `suggestedTimeClassification` calculation
	 * (`lib/Settings/register.d/value-assessment.json`), used when a usage was
	 * saved before that calculation existed.
	 *
	 * @param int|null $businessValue The business value, 1 to 5.
	 * @param int|null $technicalFit  The technical fit, 1 to 5.
	 *
	 * @return string|null Invest, Migrate, Tolerate or Eliminate; null while a score is missing.
	 *
	 * @spec openspec/specs/application-value-assessment/spec.md#requirement-req-ava-001-an-organisation-scores-each-application-it-uses-on-value-fit-and-risk
	 */
	public function suggestTimeClassification(?int $businessValue, ?int $technicalFit): ?string {
		// No class while either score is missing.
		if (in_array(null, [$businessValue, $technicalFit], true) === true) {
			return null;
		}

		return self::TIME_CLASSIFICATION[$this->scoreBand(score: $businessValue)][$this->scoreBand(score: $technicalFit)];
	}//end suggestTimeClassification()

	/**
	 * Whether a 1 to 5 score is high (3 or more) or low.
	 *
	 * @param int $score The score.
	 *
	 * @return string 'high' or 'low'.
	 */
	private function scoreBand(int $score): string {
		if ($score >= 3) {
			return 'high';
		}

		return 'low';
	}//end scoreBand()

	/**
	 * The value assessment of one gebruik: its scores, the suggested TIME class
	 * (the stored calculation, else the same rule over the scores) and whether
	 * the recorded class differs from that suggestion.
	 *
	 * @param array<string,mixed> $usage            The gebruik data bag.
	 * @param string|null         $classification   The recorded TIME class.
	 * @param string|null         $storedSuggestion The materialised suggestion, normalised.
	 *
	 * @return array<string,mixed> The score fields of the row.
	 *
	 * @spec openspec/specs/application-value-assessment/spec.md#requirement-req-ava-003-the-portfolio-report-plots-value-against-fit-and-flags-classes-the-scores-contradict
	 */
	public function valueAssessment(array $usage, ?string $classification, ?string $storedSuggestion): array {
		$value = $this->score(value: $usage['businessValue'] ?? null);
		$fit   = $this->score(value: $usage['technicalFit'] ?? null);

		$suggested = $storedSuggestion;
		if ($suggested === null) {
			$suggested = $this->suggestTimeClassification(businessValue: $value, technicalFit: $fit);
		}

		$scoredOn = null;
		if (is_string($usage['scoredOn'] ?? null) === true && $usage['scoredOn'] !== '') {
			$scoredOn = $usage['scoredOn'];
		}

		return [
			'businessValue' => $value,
			'technicalFit' => $fit,
			'riskScore' => $this->score(value: $usage['riskScore'] ?? null),
			'scoredOn' => $scoredOn,
			'suggestedTimeClassification' => $suggested,
			'timeMismatch' => $classification !== null && $suggested !== null && $classification !== $suggested,
		];
	}//end valueAssessment()

	/**
	 * The CSV cell for the mismatch flag.
	 *
	 * @param array<string,mixed> $row A report row.
	 *
	 * @return string "yes" or "no".
	 *
	 * @spec openspec/specs/application-value-assessment/spec.md#requirement-req-ava-003-the-portfolio-report-plots-value-against-fit-and-flags-classes-the-scores-contradict
	 */
	public function mismatchLabel(array $row): string {
		if (($row['timeMismatch'] ?? false) === true) {
			return 'yes';
		}

		return 'no';
	}//end mismatchLabel()

	/**
	 * Mark the rows whose application shares a reference component with another
	 * application in use (architecture-reference-component-coverage D4).
	 *
	 * A row counts when its usage status is not one of
	 * {@see ReferenceComponentCoverageDerivation::NOT_COUNTING}; two rows of the same
	 * module are one application. Each row gains `referenceComponents` (the names
	 * of the components its usage names) and `overlapsWith`: per shared component,
	 * the other applications that cover it.
	 *
	 * @param array<int,array<string,mixed>> $rows           The report rows, each with `moduleId` and `moduleName`.
	 * @param array<int,array<string,mixed>> $usages         The usages the rows were built from, in the same order.
	 * @param array<string,string>           $componentNames Component names by id.
	 *
	 * @return array<int,array<string,mixed>> The rows with `referenceComponents` and `overlapsWith`.
	 *
	 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
	 */
	public function withOverlap(array $rows, array $usages, array $componentNames): array {
		$componentIds = [];
		$counting = [];
		$applications = [];
		foreach ($rows as $index => $row) {
			$usage = ($usages[$index] ?? []);
			$componentIds[$index] = $this->componentIdsOf(usage: $usage);
			$counting[$index] = in_array((string)($usage['status'] ?? ''), ReferenceComponentCoverageDerivation::NOT_COUNTING, true) === false;
			if ($counting[$index] === false) {
				continue;
			}

			foreach ($componentIds[$index] as $componentId) {
				$applications[$componentId][(string)$row['moduleId']] = (string)$row['moduleName'];
			}
		}

		foreach ($rows as $index => $row) {
			$rows[$index]['referenceComponents'] = array_map(
				static fn (string $id): string => ($componentNames[$id] ?? $id),
				$componentIds[$index]
			);
			$rows[$index]['overlapsWith'] = [];
			if ($counting[$index] === false) {
				continue;
			}

			foreach ($componentIds[$index] as $componentId) {
				$others = ($applications[$componentId] ?? []);
				unset($others[(string)$row['moduleId']]);
				if ($others === []) {
					continue;
				}

				$rows[$index]['overlapsWith'][] = [
					'componentId' => $componentId,
					'component' => ($componentNames[$componentId] ?? $componentId),
					'modules' => array_values($others),
				];
			}
		}//end foreach

		return $rows;
	}//end withOverlap()

	/**
	 * The `overlapsWith` CSV cell: `component: module | module`, one component
	 * after another separated by `; `, empty without overlap.
	 *
	 * @param array<string,mixed> $row The report row.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
	 */
	public function overlapLabel(array $row): string {
		$parts = [];
		foreach (($row['overlapsWith'] ?? []) as $overlap) {
			$parts[] = $overlap['component'] . ': ' . implode(' | ', $overlap['modules']);
		}

		return implode('; ', $parts);
	}//end overlapLabel()

	/**
	 * The distinct reference component ids a usage names.
	 *
	 * @param array<string,mixed> $usage The usage.
	 *
	 * @return array<int,string>
	 */
	public function componentIdsOf(array $usage): array {
		$values = ($usage['usedForReferenceComponents'] ?? []);
		if (is_array($values) === false) {
			return [];
		}

		$ids = array_map(fn (mixed $value): string => $this->resolveRelationId(value: $value), $values);

		return array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== '')));
	}//end componentIdsOf()
}//end class
