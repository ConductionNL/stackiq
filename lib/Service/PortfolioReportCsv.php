<?php

/**
 * Portfolio Rationalization Report — CSV export.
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

/**
 * Renders portfolio report rows as a spreadsheet-safe CSV document.
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-csv-export-of-the-portfolio-report
 */
final class PortfolioReportCsv {
	/**
	 * The CSV export's header line, in column order.
	 */
	public const HEADER = [
		'organisation',
		'module',
		'timeClassification',
		'timeRationale',
		'timeReviewDate',
		'lifecyclePhase',
		'eolStatus',
		'hostingModel',
		'annualisedCost',
		'oneOffCost',
		'businessValue',
		'technicalFit',
		'riskScore',
		'scoredOn',
		'suggestedTimeClassification',
		'timeMismatch',
		'overlapsWith',
	];

	/**
	 * Constructor.
	 *
	 * @param PortfolioReportDerivation $derivation Cell escaping.
	 */
	public function __construct(
		private readonly PortfolioReportDerivation $derivation,
	) {
	}//end __construct()


	/**
	 * The CSV document for a set of report rows: header plus one line per row.
	 *
	 * @param array<int,array<string,mixed>> $rows             The report rows.
	 * @param string                         $organisationUuid The exported organisation UUID.
	 *
	 * @return string The CSV document.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-csv-export-of-the-portfolio-report
	 */
	public function document(array $rows, string $organisationUuid): string {
		$lines = [self::HEADER];
		foreach ($rows as $row) {
			$lines[] = $this->line(row: $row, organisationUuid: $organisationUuid);
		}

		return $this->render(lines: $lines);
	}//end document()

	/**
	 * Write CSV lines to a document.
	 *
	 * @param array<int,array<int,string>> $lines The lines, header first.
	 *
	 * @return string The CSV document, or '' when the buffer cannot be read.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-csv-export-of-the-portfolio-report
	 */
	public function render(array $lines): string {
		$handle = fopen('php://temp', 'r+');
		foreach ($lines as $line) {
			fputcsv($handle, $line);
		}

		rewind($handle);
		$csv = stream_get_contents($handle);
		fclose($handle);

		if ($csv === false) {
			return '';
		}

		return $csv;
	}//end render()

	/**
	 * One CSV data line for a report row, every cell made spreadsheet-safe.
	 *
	 * @param array<string,mixed> $row              The report row.
	 * @param string              $organisationUuid The exported organisation UUID.
	 *
	 * @return array<int,string> The cells.
	 */
	private function line(array $row, string $organisationUuid): array {
		return array_map(
			fn ($cell): string => $this->derivation->csvSafeCell(value: (string)$cell),
			array_merge(
				$this->classificationCells(row: $row, organisationUuid: $organisationUuid),
				$this->figureCells(row: $row)
			)
		);
	}//end line()

	/**
	 * The organisation, module, classification, lifecycle and hosting cells of a row.
	 *
	 * @param array<string,mixed> $row              The report row.
	 * @param string              $organisationUuid The exported organisation UUID.
	 *
	 * @return array<int,mixed> The raw cells.
	 */
	private function classificationCells(array $row, string $organisationUuid): array {
		return [
			$organisationUuid,
			$row['moduleName'],
			$row['timeClassification'] ?? '',
			$row['timeRationale'] ?? '',
			$row['timeReviewDate'] ?? '',
			$row['lifecyclePhase'],
			$this->eolStatusLabel(row: $row),
			implode('|', $row['hostingModel']),
		];
	}//end classificationCells()

	/**
	 * The cost, score and suggestion cells of a row.
	 *
	 * @param array<string,mixed> $row The report row.
	 *
	 * @return array<int,mixed> The raw cells.
	 */
	private function figureCells(array $row): array {
		return [
			(string)$row['annualisedCost'],
			(string)$row['oneOffCost'],
			(string)($row['businessValue'] ?? ''),
			(string)($row['technicalFit'] ?? ''),
			(string)($row['riskScore'] ?? ''),
			$row['scoredOn'] ?? '',
			$row['suggestedTimeClassification'] ?? '',
			$this->mismatchLabel(row: $row),
			(new PortfolioOverlapRows(relations: $this->derivation))->label(row: $row),
		];
	}//end figureCells()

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
}//end class
