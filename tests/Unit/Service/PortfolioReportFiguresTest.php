<?php

/**
 * PortfolioReportFigures derives hosting, cost and per-quadrant figures for the portfolio report.
 *
 * @category Tests
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Stackiq\Service\ParsesStoredDates;
use OCA\Stackiq\Service\PortfolioReportDerivation;
use OCA\Stackiq\Service\PortfolioReportFigures;
use OCA\Stackiq\Service\PortfolioReportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PortfolioReportFigures.
 */
#[CoversClass(PortfolioReportFigures::class)]
#[UsesClass(PortfolioReportDerivation::class)]
#[UsesTrait(ParsesStoredDates::class)]
class PortfolioReportFiguresTest extends TestCase {

	/**
	 * The figures under test, on the real (pure) derivation.
	 *
	 * @var PortfolioReportFigures
	 */
	private PortfolioReportFigures $figures;

	/**
	 * Build the figures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->figures = new PortfolioReportFigures(derivation: new PortfolioReportDerivation());
	}//end setUp()

	/**
	 * A row as the aggregate reads it.
	 *
	 * @param string $quadrant Quadrant key.
	 * @param array  $overrides Fields to replace.
	 *
	 * @return array<string,mixed> The row.
	 */
	private function row(string $quadrant, array $overrides = []): array {
		return array_merge(
			[
				'quadrant' => $quadrant,
				'eol' => ['passed' => false],
				'eolApproaching' => false,
				'hostingModel' => [],
				'annualisedCost' => 0.0,
				'oneOffCost' => 0.0,
			],
			$overrides
		);
	}//end row()

	/**
	 * Only non-empty strings survive as hosting models.
	 *
	 * @return void
	 */
	public function testHostingModelKeepsOnlyNonEmptyStrings(): void {
		$usage = ['cloudServiceModel' => ['SaaS', '', 3, null, 'IaaS']];

		$this->assertSame(['SaaS', 'IaaS'], $this->figures->hostingModelOf(usage: $usage));
	}//end testHostingModelKeepsOnlyNonEmptyStrings()

	/**
	 * A scalar stored value becomes a one-element list; a missing value an empty one.
	 *
	 * @return void
	 */
	public function testHostingModelNormalisesScalarAndMissingValues(): void {
		$this->assertSame(['SaaS'], $this->figures->hostingModelOf(usage: ['cloudServiceModel' => 'SaaS']));
		$this->assertSame([], $this->figures->hostingModelOf(usage: ['cloudServiceModel' => '']));
		$this->assertSame([], $this->figures->hostingModelOf(usage: []));
	}//end testHostingModelNormalisesScalarAndMissingValues()

	/**
	 * Contract costs are summed by period: monthly x12, annual as is, one-off apart, the rest ignored.
	 *
	 * @return void
	 */
	public function testCostFieldsSumContractsByPeriod(): void {
		$contracts = [
			['cost' => 100, 'costPeriod' => 'Monthly'],
			['cost' => '500.50', 'costPeriod' => 'Annually'],
			['cost' => 2000, 'costPeriod' => 'One-off'],
			['cost' => 9999, 'costPeriod' => 'Weekly'],
			['cost' => 'n/a', 'costPeriod' => 'Monthly'],
		];

		$cost = $this->figures->costFields(contracts: $contracts);

		$this->assertEqualsWithDelta(1700.50, $cost['annualisedCost'], 0.001);
		$this->assertEqualsWithDelta(2000.0, $cost['oneOffCost'], 0.001);
	}//end testCostFieldsSumContractsByPeriod()

	/**
	 * No contracts give zero cost.
	 *
	 * @return void
	 */
	public function testCostFieldsWithoutContractsAreZero(): void {
		$this->assertSame(['annualisedCost' => 0.0, 'oneOffCost' => 0.0], $this->figures->costFields(contracts: []));
	}//end testCostFieldsWithoutContractsAreZero()

	/**
	 * The EOL fields carry the derived state and the approaching flag, and no version gives neither.
	 *
	 * @return void
	 */
	public function testEolFieldsHaveBothKeysAndNoApproachingWithoutAVersion(): void {
		$fields = $this->figures->eolFields(moduleVersion: null, now: new DateTimeImmutable('2026-12-29'));

		$this->assertSame(['eol', 'eolApproaching'], array_keys($fields));
		$this->assertIsArray($fields['eol']);
		$this->assertFalse($fields['eolApproaching']);
	}//end testEolFieldsHaveBothKeysAndNoApproachingWithoutAVersion()

	/**
	 * Every quadrant is present, in rendered order, with zeroed figures, when there are no rows.
	 *
	 * @return void
	 */
	public function testAggregateWithoutRowsListsEveryQuadrantZeroed(): void {
		$quadrants = $this->figures->aggregateQuadrants(rows: []);

		$this->assertSame(PortfolioReportService::QUADRANTS, array_keys($quadrants));
		foreach ($quadrants as $figures) {
			$this->assertSame(
				['count' => 0, 'eolExposedCount' => 0, 'cloudTransition' => [], 'annualisedCost' => 0.0, 'oneOffCost' => 0.0],
				$figures
			);
		}
	}//end testAggregateWithoutRowsListsEveryQuadrantZeroed()

	/**
	 * Rows fold into their quadrant: count, EOL exposure, hosting tally and summed costs.
	 *
	 * @return void
	 */
	public function testAggregateFoldsRowsIntoTheirQuadrant(): void {
		$rows = [
			$this->row(PortfolioReportService::QUADRANT_MIGRATE, [
				'eol' => ['passed' => true],
				'hostingModel' => ['SaaS', 'IaaS'],
				'annualisedCost' => 1200.0,
				'oneOffCost' => 300.0,
			]),
			$this->row(PortfolioReportService::QUADRANT_MIGRATE, [
				'eolApproaching' => true,
				'hostingModel' => ['SaaS'],
				'annualisedCost' => 800.0,
			]),
			$this->row(PortfolioReportService::QUADRANT_MIGRATE),
			$this->row(PortfolioReportService::QUADRANT_INVEST, ['annualisedCost' => 50.0]),
		];

		$quadrants = $this->figures->aggregateQuadrants(rows: $rows);

		$migrate = $quadrants[PortfolioReportService::QUADRANT_MIGRATE];
		$this->assertSame(3, $migrate['count']);
		$this->assertSame(2, $migrate['eolExposedCount']);
		$this->assertSame(['SaaS' => 2, 'IaaS' => 1], $migrate['cloudTransition']);
		$this->assertEqualsWithDelta(2000.0, $migrate['annualisedCost'], 0.001);
		$this->assertEqualsWithDelta(300.0, $migrate['oneOffCost'], 0.001);

		$this->assertSame(1, $quadrants[PortfolioReportService::QUADRANT_INVEST]['count']);
		$this->assertSame(0, $quadrants[PortfolioReportService::QUADRANT_TOLERATE]['count']);
	}//end testAggregateFoldsRowsIntoTheirQuadrant()

	/**
	 * The summary lists every quadrant once, in quadrant order, each naming its quadrant with its
	 * figures, and leaves out a key that is not a quadrant.
	 *
	 * @return void
	 */
	public function testQuadrantSummaryListsTheQuadrantsInOrder(): void {
		$quadrants = $this->figures->aggregateQuadrants(
			rows: [$this->row(PortfolioReportService::QUADRANT_INVEST, ['annualisedCost' => 50.0]), $this->row('Mystery')]
		);

		$summary = $this->figures->quadrantSummary(quadrants: $quadrants);

		$this->assertSame(expected: PortfolioReportService::QUADRANTS, actual: array_column(array: $summary, column_key: 'quadrant'));
		$this->assertSame(expected: 1, actual: $summary[1]['count']);
		$this->assertEqualsWithDelta(expected: 50.0, actual: $summary[1]['annualisedCost'], delta: 0.001);
		$this->assertSame(
			expected: ['quadrant' => 'Tolerate', 'count' => 0, 'eolExposedCount' => 0, 'cloudTransition' => [], 'annualisedCost' => 0.0, 'oneOffCost' => 0.0],
			actual: $summary[0]
		);
	}//end testQuadrantSummaryListsTheQuadrantsInOrder()

	/**
	 * A row with an unknown quadrant is folded into the unclassified one's figures under its own key.
	 *
	 * @return void
	 */
	public function testAggregateStartsAnUnknownQuadrantFromTheUnclassifiedFigures(): void {
		$quadrants = $this->figures->aggregateQuadrants(rows: [$this->row('Mystery', ['annualisedCost' => 10.0])]);

		$this->assertSame(1, $quadrants['Mystery']['count']);
		$this->assertEqualsWithDelta(10.0, $quadrants['Mystery']['annualisedCost'], 0.001);
		$this->assertSame(0, $quadrants[PortfolioReportService::QUADRANT_UNCLASSIFIED]['count']);
	}//end testAggregateStartsAnUnknownQuadrantFromTheUnclassifiedFigures()
}//end class
