<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\LicensePosture;

use OCA\Stackiq\Service\LicensePosture\LicensePostureFigures;
use OCA\Stackiq\Service\LicensePosture\LicensePostureVendors;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The PHP figures give the numbers `portfolioPosture` in `src/utils/licensePosture.js` gives.
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#scenario-the-backend-answer-matches-the-figures-the-page-derived-in-the-browser
 */
final class LicensePostureFiguresTest extends TestCase {
	/**
	 * The fixture holds 80 seeded catalogues in every id and wrapping shape, each with the
	 * figures the JavaScript util computed for it.
	 *
	 * @return array<string, array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>, 2: array<string, mixed>}>
	 */
	public static function catalogues(): array {
		$fixture = json_decode((string)file_get_contents(__DIR__ . '/fixtures/license-posture-parity.json'), true, 512, JSON_THROW_ON_ERROR);
		$cases   = [];
		foreach ($fixture as $seed => $case) {
			$cases['seed ' . $seed] = [$case['modules'], $case['usages'], $case['portfolio']];
		}

		return $cases;
	}//end catalogues()

	/**
	 * @param array<int, array<string, mixed>> $modules  The modules.
	 * @param array<int, array<string, mixed>> $usages   The usages.
	 * @param array<string, mixed>             $expected The figures the JavaScript util gave.
	 */
	#[DataProvider('catalogues')]
	public function testMatchesTheJavaScriptUtilOnTheSameCatalogue(array $modules, array $usages, array $expected): void {
		$actual = (new LicensePostureFigures())->portfolio(modules: $modules, usages: $usages);

		self::assertEquals($expected, $actual);
	}//end testMatchesTheJavaScriptUtilOnTheSameCatalogue()

	/**
	 * The same catalogues with contracts, and the vendor rollup the JavaScript util computed.
	 *
	 * @return array<string, array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>, 2: array<int, array<string, mixed>>, 3: array<int, array<string, mixed>>}>
	 */
	public static function vendorCatalogues(): array {
		$cases = [];
		foreach (self::fixture() as $seed => $case) {
			$cases['seed ' . $seed] = [$case['modules'], $case['usages'], $case['contracts'], $case['vendors']];
		}

		return $cases;
	}//end vendorCatalogues()

	/**
	 * The same catalogues, and the posture of four organisations the JavaScript util computed.
	 *
	 * @return array<string, array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>, 2: array<string, array<string, mixed>>}>
	 */
	public static function organisationCatalogues(): array {
		$cases = [];
		foreach (self::fixture() as $seed => $case) {
			$cases['seed ' . $seed] = [$case['modules'], $case['usages'], $case['organisations']];
		}

		return $cases;
	}//end organisationCatalogues()

	/**
	 * The parity fixture.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function fixture(): array {
		return json_decode((string)file_get_contents(__DIR__ . '/fixtures/license-posture-parity.json'), true, 512, JSON_THROW_ON_ERROR);
	}//end fixture()

	/**
	 * @param array<int, array<string, mixed>> $modules   The modules.
	 * @param array<int, array<string, mixed>> $usages    The usages.
	 * @param array<int, array<string, mixed>> $contracts The contracts.
	 * @param array<int, array<string, mixed>> $expected  The rollup the JavaScript util gave.
	 */
	#[DataProvider('vendorCatalogues')]
	public function testTheVendorRollupMatchesTheJavaScriptUtil(array $modules, array $usages, array $contracts, array $expected): void {
		$actual = (new LicensePostureVendors())->vendors(catalogue: ['modules' => $modules, 'usages' => $usages], contracts: $contracts);

		self::assertEquals($expected, $actual);
	}//end testTheVendorRollupMatchesTheJavaScriptUtil()

	/**
	 * @param array<int, array<string, mixed>>  $modules  The modules.
	 * @param array<int, array<string, mixed>>  $usages   The usages.
	 * @param array<string, array<string, mixed>> $expected The posture per organisation the JavaScript util gave.
	 */
	#[DataProvider('organisationCatalogues')]
	public function testTheOrganisationPostureMatchesTheJavaScriptUtil(array $modules, array $usages, array $expected): void {
		$figures = new LicensePostureFigures();

		foreach ($expected as $organisation => $posture) {
			self::assertEquals($posture, $figures->organisation(organisation: (string)$organisation, catalogue: ['modules' => $modules, 'usages' => $usages]), 'organisation ' . $organisation);
		}
	}//end testTheOrganisationPostureMatchesTheJavaScriptUtil()

	public function testAVendorWithoutAContractHasNoCostAndOneOffAmountsAreLeftOut(): void {
		$modules   = [['id' => 'm1', 'provider' => 'v1', 'licentietype' => 'Open source']];
		$usages    = [['id' => 'u1', 'module' => 'm1', 'startDateInProduction' => '2025-01-01']];
		$figures   = new LicensePostureFigures();

		self::assertNull((new LicensePostureVendors())->vendors(catalogue: ['modules' => $modules, 'usages' => $usages], contracts: [])[0]['annualCost']);

		$contracts = [
			['usage' => 'u1', 'cost' => '10,5', 'costPeriod' => 'Monthly'],
			['usage' => 'u1', 'cost' => 1000, 'costPeriod' => 'One-off'],
			['usage' => 'u1', 'cost' => 200, 'costPeriod' => 'Annually'],
		];
		self::assertEquals(326.0, (new LicensePostureVendors())->vendors(catalogue: ['modules' => $modules, 'usages' => $usages], contracts: $contracts)[0]['annualCost']);
	}//end testAVendorWithoutAContractHasNoCostAndOneOffAmountsAreLeftOut()

	public function testAnEmptyPortfolioHasNoOpenShare(): void {
		$actual = (new LicensePostureFigures())->portfolio(modules: [], usages: []);

		self::assertSame(['total' => 0, 'open' => 0, 'closed' => 0, 'unknown' => 0, 'openShare' => null, 'byLicense' => []], $actual);
	}//end testAnEmptyPortfolioHasNoOpenShare()

	public function testAClosedProductThatIsNotInProductionDoesNotCount(): void {
		$modules = [['id' => 'm1', 'licentietype' => 'Closed source', 'licence' => 'Proprietary']];
		$usages  = [
			['module' => 'm1', 'startDateInProduction' => '2025-01-01'],
			['module' => 'm1', 'startDateInProduction' => '2025-01-01', 'startDateOutPhased' => '2026-01-01'],
			['module' => 'm1'],
		];

		$actual = (new LicensePostureFigures())->portfolio(modules: $modules, usages: $usages);

		self::assertSame(1, $actual['total']);
		self::assertSame(1, $actual['closed']);
		self::assertSame(['Proprietary' => 1], $actual['byLicense']);
		self::assertEqualsWithDelta(0.0, $actual['openShare'], 0.0001);
	}//end testAClosedProductThatIsNotInProductionDoesNotCount()
}//end class
