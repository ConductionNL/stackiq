<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Stackiq\Service\LandscapeAtDateDerivation;
use OCA\Stackiq\Service\PortfolioReportDerivation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Edge shapes of the landscape on a date.
 */
#[CoversClass(\OCA\Stackiq\Service\LandscapeAtDateDerivation::class)]
#[UsesClass(\OCA\Stackiq\Service\PortfolioReportDerivation::class)]
final class LandscapeAtDateDerivationCoverageTest extends TestCase {

	/**
	 * Reference components that are not a list read as none.
	 *
	 * @return void
	 */
	public function testNonListComponentsReadAsNone(): void {
		$landscape = $this->derive(
			[['id' => 'u-1', 'module' => 'm-a', 'status' => 'In production', 'usedForReferenceComponents' => 'rc-1']],
			[]
		);

		self::assertSame([], $landscape['entries'][0]['referenceComponents']);
	}//end testNonListComponentsReadAsNone()

	/**
	 * Phasing out an entry a scenario added has no usage behind it, so it was replacing no module.
	 *
	 * @return void
	 */
	public function testPhasingOutAScenarioEntryHasNoOriginalModule(): void {
		$landscape = $this->derive(
			[],
			[
				['action' => 'add', 'module' => 'm-new', 'effectiveDate' => '2027-01-01'],
				['action' => 'phase out', 'usage' => 'change:0', 'effectiveDate' => '2027-02-01'],
			]
		);

		self::assertSame([], $landscape['entries']);
		self::assertSame(
			[['usage' => 'change:0', 'module' => '', 'sources' => ['scenario'], 'date' => '2027-02-01', 'replacedBy' => null]],
			$landscape['removed']
		);
	}//end testPhasingOutAScenarioEntryHasNoOriginalModule()

	/**
	 * Derive on 2027-06-30.
	 *
	 * @param array<int,array<string,mixed>> $usages  The usages.
	 * @param array<int,array<string,mixed>> $changes Scenario changes.
	 *
	 * @return array<string,mixed>
	 */
	private function derive(array $usages, array $changes): array {
		return (new LandscapeAtDateDerivation(phases: new PortfolioReportDerivation()))->derive(
			usages: $usages,
			date: new DateTimeImmutable('2027-06-30'),
			changes: $changes
		);
	}//end derive()
}//end class
