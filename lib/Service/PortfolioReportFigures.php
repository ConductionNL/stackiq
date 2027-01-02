<?php

/**
 * Portfolio Rationalization Report — per-row figures and quadrant totals.
 *
 * Extracted from `PortfolioReportService` to keep that class's method count,
 * class complexity and coupling under the project's PHPMD thresholds.
 * Pure: no I/O.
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
 * Derives a report row's EOL, hosting and cost fields, and folds rows into
 * per-quadrant totals.
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
 */
final class PortfolioReportFigures {
	/**
	 * Constructor.
	 *
	 * @param PortfolioReportDerivation $derivation EOL and contract-cost derivation.
	 */
	public function __construct(
		private readonly PortfolioReportDerivation $derivation,
	) {
	}//end __construct()

	/**
	 * The CSV document for a set of report rows.
	 *
	 * @param array<int,array<string,mixed>> $rows             The report rows.
	 * @param string                         $organisationUuid The exported organisation UUID.
	 *
	 * @return string The CSV document.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-csv-export-of-the-portfolio-report
	 */
	public function csv(array $rows, string $organisationUuid): string {
		return (new PortfolioReportCsv(derivation: $this->derivation))->document(rows: $rows, organisationUuid: $organisationUuid);
	}//end csv()

	/**
	 * The reference component ids a usage names.
	 *
	 * @param array<string,mixed> $usage The usage.
	 *
	 * @return array<int,string> The component ids.
	 *
	 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
	 */
	public function componentIds(array $usage): array {
		return (new PortfolioOverlapRows(relations: $this->derivation))->componentIds(usage: $usage);
	}//end componentIds()

	/**
	 * Report rows with their reference components and overlaps added.
	 *
	 * @param array<int,array<string,mixed>> $rows           The report rows.
	 * @param array<int,array<string,mixed>> $usages         The usages, in row order.
	 * @param array<string,string>           $componentNames Component names by id.
	 *
	 * @return array<int,array<string,mixed>> The rows.
	 *
	 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
	 */
	public function withOverlap(array $rows, array $usages, array $componentNames): array {
		return (new PortfolioOverlapRows(relations: $this->derivation))->rows(rows: $rows, usages: $usages, componentNames: $componentNames);
	}//end withOverlap()

	/**
	 * The end-of-support state of a moduleVersie.
	 *
	 * @param array<string,mixed>|null $moduleVersion The moduleVersie data bag, or null.
	 * @param DateTimeImmutable        $now           Reference moment.
	 *
	 * @return array{eol: array<string,mixed>, eolApproaching: bool}
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
	 */
	public function eolFields(?array $moduleVersion, DateTimeImmutable $now): array {
		return [
			'eol' => $this->derivation->deriveEolState(moduleVersion: $moduleVersion, now: $now),
			'eolApproaching' => $this->derivation->isEolApproaching(moduleVersion: $moduleVersion, now: $now),
		];
	}//end eolFields()

	/**
	 * The hosting models of a gebruik, as a list of non-empty strings.
	 *
	 * @param array<string,mixed> $usage The gebruik data bag.
	 *
	 * @return array<int,string> The hosting models.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
	 */
	public function hostingModelOf(array $usage): array {
		$hostingModel = $usage['cloudServiceModel'] ?? [];
		if (is_array($hostingModel) === false) {
			// A scalar (non-array) stored value — normalise to a one-element
			// list so the row/aggregate code always iterates an array.
			$hostingModel = [$hostingModel];
		}

		return array_values(array_filter($hostingModel, static fn ($v) => is_string($v) === true && $v !== ''));
	}//end hostingModelOf()

	/**
	 * The summed annualised and one-off cost of a gebruik's contracts.
	 *
	 * @param array<int,array<string,mixed>> $contracts Contract data bags.
	 *
	 * @return array{annualisedCost: float, oneOffCost: float}
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
	 */
	public function costFields(array $contracts): array {
		$cost = ['annualisedCost' => 0.0, 'oneOffCost' => 0.0];
		foreach ($contracts as $contract) {
			$c = $this->derivation->annualisedCost(contract: $contract);
			$cost['annualisedCost'] = $cost['annualisedCost'] + $c['annual'];
			$cost['oneOffCost'] = $cost['oneOffCost'] + $c['oneOff'];
		}

		return $cost;
	}//end costFields()

	/**
	 * Aggregate report rows into per-quadrant figures (count, EOL exposure,
	 * cloud-transition share, summed annualised/one-off cost).
	 *
	 * @param array<int,array<string,mixed>> $rows Report rows.
	 *
	 * @return array<string,array<string,mixed>> Quadrant key → aggregate figures.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
	 */
	public function aggregateQuadrants(array $rows): array {
		$quadrants = $this->emptyQuadrants();
		foreach ($rows as $row) {
			$quadrants[$row['quadrant']] = $this->mergeRowIntoQuadrant(
				quadrant: $quadrants[$row['quadrant']] ?? $quadrants[PortfolioReportService::QUADRANT_UNCLASSIFIED],
				row: $row
			);
		}

		return $quadrants;
	}//end aggregateQuadrants()

	/**
	 * The quadrant figures as a list in quadrant order, each entry naming its quadrant,
	 * so a table or chart can bind to it directly.
	 *
	 * @param array<string, array<string, mixed>> $quadrants The figures keyed by quadrant (aggregateQuadrants()).
	 *
	 * @return array<int, array<string, mixed>> One entry per quadrant: `quadrant` and its figures.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
	 */
	public function quadrantSummary(array $quadrants): array {
		$summary = [];
		foreach (PortfolioReportService::QUADRANTS as $quadrant) {
			if (isset($quadrants[$quadrant]) === true) {
				$summary[] = ['quadrant' => $quadrant] + $quadrants[$quadrant];
			}
		}

		return $summary;
	}//end quadrantSummary()

	/**
	 * Every quadrant in rendered order, with zeroed figures.
	 *
	 * @return array<string,array<string,mixed>> Quadrant key → empty aggregate.
	 */
	private function emptyQuadrants(): array {
		$quadrants = [];
		foreach (PortfolioReportService::QUADRANTS as $quadrant) {
			$quadrants[$quadrant] = [
				'count' => 0,
				'eolExposedCount' => 0,
				'cloudTransition' => [],
				'annualisedCost' => 0.0,
				'oneOffCost' => 0.0,
			];
		}

		return $quadrants;
	}//end emptyQuadrants()

	/**
	 * Fold one report row's figures into a quadrant's running aggregate.
	 *
	 * @param array<string,mixed> $quadrant The quadrant's current aggregate.
	 * @param array<string,mixed> $row      The row to fold in.
	 *
	 * @return array<string,mixed> The updated aggregate.
	 */
	private function mergeRowIntoQuadrant(array $quadrant, array $row): array {
		$quadrant['count']++;
		if ($row['eol']['passed'] === true || $row['eolApproaching'] === true) {
			$quadrant['eolExposedCount']++;
		}

		foreach ($row['hostingModel'] as $model) {
			$quadrant['cloudTransition'][$model] = ($quadrant['cloudTransition'][$model] ?? 0) + 1;
		}

		$quadrant['annualisedCost'] += $row['annualisedCost'];
		$quadrant['oneOffCost'] += $row['oneOffCost'];

		return $quadrant;
	}//end mergeRowIntoQuadrant()
}//end class
