<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\LicensePosture;

use OCA\Stackiq\Service\LicensePosture\LicensePostureFigures;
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
