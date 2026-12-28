<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ObjectDataBag;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An entity whose object is not an array gives an empty bag.
 */
#[CoversClass(\OCA\Stackiq\Service\ObjectDataBag::class)]
final class ObjectDataBagCoverageTest extends TestCase {

	/**
	 * GetObject() returning a scalar yields an empty bag rather than the scalar.
	 *
	 * @return void
	 */
	public function testANonArrayObjectGivesAnEmptyBag(): void {
		$entity = new class {
			/**
			 * A stored object that is not an array.
			 *
			 * @return string
			 */
			public function getObject(): string {
				return 'not a bag';
			}//end getObject()
		};

		self::assertSame([], (new ObjectDataBag())->fromItem($entity));
	}//end testANonArrayObjectGivesAnEmptyBag()
}//end class
