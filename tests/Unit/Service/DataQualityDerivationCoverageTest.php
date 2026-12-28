<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Stackiq\Service\DataQualityDerivation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A freshness rule without a positive half-life falls back to the default one.
 */
#[CoversClass(\OCA\Stackiq\Service\DataQualityDerivation::class)]
#[UsesClass(\OCA\Stackiq\Service\DataQualityRuleCheck::class)]
#[UsesClass(\OCA\Stackiq\Service\DataQualityEntryRun::class)]
final class DataQualityDerivationCoverageTest extends TestCase {

	/**
	 * A zero or negative half-life uses the 180-day default, so a 100-day-old confirmation is fresh.
	 *
	 * @return void
	 */
	public function testANonPositiveHalfLifeFallsBackToTheDefault(): void {
		$now     = new DateTimeImmutable('2026-10-23T00:00:00+00:00');
		$objects = [['id' => 'a', 'lastConfirmedAt' => '2026-07-15T00:00:00+00:00']];

		foreach ([0, -5] as $halfLife) {
			$rules  = [['type' => 'freshness', 'field' => 'lastConfirmedAt', 'halfLifeDays' => $halfLife, 'weight' => 1]];
			$result = (new DataQualityDerivation())->evaluate(rules: $rules, objects: $objects, now: $now);

			self::assertSame(1, $result['rules'][0]['met'], 'half-life ' . $halfLife);
			self::assertSame(0, $result['summary']['notConfirmed']);
			// 100 days at a 180-day half-life: 0.5 ** (100 / 180) is about 68 out of 100.
			self::assertSame(68, $result['summary']['score']);
		}
	}//end testANonPositiveHalfLifeFallsBackToTheDefault()
}//end class
