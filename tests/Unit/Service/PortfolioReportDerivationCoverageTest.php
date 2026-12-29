<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\PortfolioOverlapRows;
use OCA\Stackiq\Service\PortfolioReportCsv;
use OCA\Stackiq\Service\PortfolioReportDerivation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The remaining branches of the portfolio report's row helpers.
 */
#[CoversClass(\OCA\Stackiq\Service\PortfolioReportDerivation::class)]
#[CoversClass(\OCA\Stackiq\Service\PortfolioOverlapRows::class)]
#[CoversClass(\OCA\Stackiq\Service\PortfolioReportCsv::class)]
final class PortfolioReportDerivationCoverageTest extends TestCase {

	/**
	 * A row whose end of support is near but not passed reads "approaching".
	 *
	 * @return void
	 */
	public function testEolStatusLabelApproaching(): void {
		$csv = new PortfolioReportCsv(new PortfolioReportDerivation());

		self::assertSame('approaching', $csv->eolStatusLabel(['eol' => ['passed' => false], 'eolApproaching' => true]));
		self::assertSame('passed', $csv->eolStatusLabel(['eol' => ['passed' => true], 'eolApproaching' => true]));
	}//end testEolStatusLabelApproaching()

	/**
	 * A relation array with a non-string id resolves to that id as a string, or '' without one.
	 *
	 * @return void
	 */
	public function testResolveRelationIdCastsANonStringId(): void {
		$derivation = new PortfolioReportDerivation();

		self::assertSame('42', $derivation->resolveRelationId(['id' => 42]));
		self::assertSame('', $derivation->resolveRelationId(['name' => 'no id']));
		self::assertSame('abc', $derivation->resolveRelationId(['uuid' => ' abc ']));
	}//end testResolveRelationIdCastsANonStringId()

	/**
	 * Scores outside 1 to 5 read as missing.
	 *
	 * @return void
	 */
	public function testValueAssessmentDropsOutOfRangeScores(): void {
		$row = (new PortfolioReportDerivation())->valueAssessment(
			['businessValue' => 0, 'technicalFit' => 6, 'riskScore' => '3'],
			null,
			null
		);

		self::assertNull($row['businessValue']);
		self::assertNull($row['technicalFit']);
		self::assertSame(3, $row['riskScore']);
		self::assertNull($row['suggestedTimeClassification']);
	}//end testValueAssessmentDropsOutOfRangeScores()

	/**
	 * A usage whose reference components are not a list has none.
	 *
	 * @return void
	 */
	public function testComponentIdsOfANonListIsEmpty(): void {
		$derivation = new PortfolioReportDerivation();

		self::assertSame([], (new PortfolioOverlapRows(relations: $derivation))->componentIds(['usedForReferenceComponents' => 'zrc']));
		self::assertSame(['zrc'], (new PortfolioOverlapRows(relations: $derivation))->componentIds(['usedForReferenceComponents' => ['zrc', ['id' => 'zrc'], '']]));
	}//end testComponentIdsOfANonListIsEmpty()
}//end class
