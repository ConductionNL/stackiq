<?php

/**
 * Unit tests for the state of one portfolio report build.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Stackiq\Service\PortfolioReportRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the starting state of a report build: empty, with the reference moment set to now.
 */
#[CoversClass(PortfolioReportRun::class)]
final class PortfolioReportRunTest extends TestCase {

	/**
	 * A new run has no organisation, no ceiling and no contracts yet.
	 *
	 * @return void
	 */
	public function testNewRunStartsEmpty(): void {
		$run = new PortfolioReportRun();

		$this->assertSame(expected: '', actual: $run->organisationUuid);
		$this->assertSame(expected: 0, actual: $run->ceiling);
		$this->assertSame(expected: [], actual: $run->contractsByGebruik);
	}//end testNewRunStartsEmpty()

	/**
	 * The reference moment is the moment the run was created, not a later or fixed one.
	 *
	 * @return void
	 */
	public function testReferenceMomentIsWhenTheRunStarts(): void {
		$before = new DateTimeImmutable();
		$run    = new PortfolioReportRun();
		$after  = new DateTimeImmutable();

		$this->assertGreaterThanOrEqual(expected: $before, actual: $run->now);
		$this->assertLessThanOrEqual(expected: $after, actual: $run->now);
	}//end testReferenceMomentIsWhenTheRunStarts()

	/**
	 * Two runs do not share their contract lists.
	 *
	 * @return void
	 */
	public function testRunsDoNotShareState(): void {
		$first  = new PortfolioReportRun();
		$second = new PortfolioReportRun();

		$first->contractsByGebruik['g-1'] = [['id' => 'c-1']];

		$this->assertSame(expected: [], actual: $second->contractsByGebruik);
	}//end testRunsDoNotShareState()
}//end class
