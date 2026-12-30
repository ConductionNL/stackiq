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

	/**
	 * The stored suggestion wins over the scores, a filled scoredOn is kept, and a
	 * recorded class that differs from the suggestion is flagged.
	 *
	 * @return void
	 */
	public function testValueAssessmentFlagsAClassTheSuggestionContradicts(): void {
		$derivation = new PortfolioReportDerivation();

		$row = $derivation->valueAssessment(['businessValue' => 5, 'technicalFit' => 5, 'scoredOn' => '2026-12-01'], 'Eliminate', 'Tolerate');
		self::assertSame('Tolerate', $row['suggestedTimeClassification']);
		self::assertSame('2026-12-01', $row['scoredOn']);
		self::assertTrue($row['timeMismatch']);

		$row = $derivation->valueAssessment(['businessValue' => 5, 'technicalFit' => 5, 'scoredOn' => ''], 'Invest', null);
		self::assertSame('Invest', $row['suggestedTimeClassification']);
		self::assertNull($row['scoredOn']);
		self::assertFalse($row['timeMismatch']);
	}//end testValueAssessmentFlagsAClassTheSuggestionContradicts()

	/**
	 * Without a recorded class, or without a suggestion, nothing is flagged.
	 *
	 * @return void
	 */
	public function testValueAssessmentFlagsNothingWhileAClassIsMissing(): void {
		$derivation = new PortfolioReportDerivation();

		self::assertFalse($derivation->valueAssessment(['businessValue' => 5, 'technicalFit' => 5], null, null)['timeMismatch']);
		self::assertFalse($derivation->valueAssessment(['scoredOn' => 20261201], 'Invest', null)['timeMismatch']);
		self::assertNull($derivation->valueAssessment(['scoredOn' => 20261201], 'Invest', null)['scoredOn']);
	}//end testValueAssessmentFlagsNothingWhileAClassIsMissing()

	/**
	 * An entity whose properties already name an organisation keeps them as they are;
	 * an entity without an owning organisation gets no `_organisation`.
	 *
	 * @return void
	 */
	public function testNormalizeResultsAddsAnOrganisationOnlyWhenNoneIsNamed(): void {
		$named = new class {
			/**
			 * The stored properties.
			 *
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return ['id' => 'c-3', '_organisation' => 'org-c'];
			}//end getObject()

			/**
			 * The owning organisation.
			 *
			 * @return string
			 */
			public function getOrganisation(): string {
				return 'org-other';
			}//end getOrganisation()
		};
		$unowned = new class {
			/**
			 * The stored properties.
			 *
			 * @return array<string,mixed>
			 */
			public function getObject(): array {
				return ['id' => 'c-4'];
			}//end getObject()
		};

		self::assertSame(
			[['id' => 'c-3', '_organisation' => 'org-c'], ['id' => 'c-4'], []],
			(new PortfolioReportDerivation())->normalizeResults([$named, $unowned, new \stdClass()])
		);
	}//end testNormalizeResultsAddsAnOrganisationOnlyWhenNoneIsNamed()
}//end class
