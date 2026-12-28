<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\EolMatcherService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Blank versions and cycles never match.
 */
#[CoversClass(\OCA\Stackiq\Service\EolMatcherService::class)]
final class EolMatcherServiceCoverageTest extends TestCase {

	/**
	 * A blank version matches nothing, even a cycle that would match anything.
	 *
	 * @return void
	 */
	public function testABlankVersionMatchesNothing(): void {
		self::assertNull((new EolMatcherService())->matchVersion('   ', [['cycle' => '1']]));
	}//end testABlankVersionMatchesNothing()

	/**
	 * A cycle without a label is skipped, so the one labelled cycle is unambiguous.
	 *
	 * @return void
	 */
	public function testACycleWithoutALabelIsSkipped(): void {
		$cycles = [['cycle' => '  '], ['eol' => '2020-01-01'], ['cycle' => '3.1', 'eol' => '2027-01-01']];

		self::assertSame(['cycle' => '3.1', 'eol' => '2027-01-01'], (new EolMatcherService())->matchVersion('3.1.4', $cycles));
		self::assertNull((new EolMatcherService())->matchVersion('3.1.4', [['cycle' => ''], ['cycle' => '']]));
	}//end testACycleWithoutALabelIsSkipped()
}//end class
