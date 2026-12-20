<?php

/**
 * ParsesStoredDates::storedDate(): which stored values become a date.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Stackiq\Service\ParsesStoredDates;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins what the trait accepts as a stored date and what it drops.
 */
#[CoversNothing]
class ParsesStoredDatesTest extends TestCase {

	/**
	 * Call the private trait method through an anonymous host class.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return DateTimeImmutable|null The parsed date.
	 */
	private function parse(mixed $value): ?DateTimeImmutable {
		$host = new class () {
			use ParsesStoredDates;

			/**
			 * Expose the trait method.
			 *
			 * @param mixed $value The stored value.
			 *
			 * @return DateTimeImmutable|null The date.
			 */
			public function run(mixed $value): ?DateTimeImmutable {
				return $this->storedDate($value);
			}
		};

		return $host->run($value);
	}//end parse()

	/**
	 * A valid ISO date string is parsed to the same instant.
	 *
	 * @return void
	 */
	public function testParsesIsoDate(): void {
		$date = $this->parse('2026-12-20T10:30:00+00:00');

		$this->assertInstanceOf(DateTimeImmutable::class, $date);
		$this->assertSame('2026-12-20', $date->format('Y-m-d'));
		$this->assertSame('10:30:00', $date->format('H:i:s'));
	}//end testParsesIsoDate()

	/**
	 * Values that are not a usable date string give null.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return void
	 */
	#[DataProvider('unusableValues')]
	public function testUnusableValuesGiveNull(mixed $value): void {
		$this->assertNull($this->parse($value));
	}//end testUnusableValuesGiveNull()

	/**
	 * Unusable stored values.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function unusableValues(): array {
		return [
			'null'            => [null],
			'integer'         => [20261220],
			'array'           => [['2026-12-20']],
			'empty string'    => [''],
			'blank string'    => ['   '],
			'garbage string'  => ['not a date at all'],
		];
	}//end unusableValues()
}//end class
