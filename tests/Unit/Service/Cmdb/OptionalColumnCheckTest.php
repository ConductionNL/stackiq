<?php

/**
 * Optional column check test
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Service\Cmdb\OptionalColumnCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A check keeps the sheet, the pack columns, the resolved columns and the skipped columns it was given.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
#[CoversClass(OptionalColumnCheck::class)]
final class OptionalColumnCheckTest extends TestCase {
	/**
	 * Every fact comes back as given.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function testKeepsWhatItWasGiven(): void {
		$check = new OptionalColumnCheck(sheetName: 'Apps', mapped: ['A', 'B'], columns: ['A' => 'A'], skip: ['B']);

		$this->assertSame(expected: 'Apps', actual: $check->sheetName);
		$this->assertSame(expected: ['A', 'B'], actual: $check->mapped);
		$this->assertSame(expected: ['A' => 'A'], actual: $check->columns);
		$this->assertSame(expected: ['B'], actual: $check->skip);
	}//end testKeepsWhatItWasGiven()
}//end class
