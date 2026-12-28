<?php

/**
 * Sheet column tests
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Service\Cmdb\CmdbWorkbookReader;
use OCA\Stackiq\Service\Cmdb\SheetHeaderMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A header cell names the referenced column it matches after normalising, and nothing otherwise.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
 */
#[CoversClass(SheetHeaderMatcher::class)]
#[UsesClass(CmdbWorkbookReader::class)]
final class SheetHeaderMatcherTest extends TestCase {
	/**
	 * A header that differs from the referenced name only in case and spacing still names it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testAHeaderMatchesItsReferencedColumnAfterNormalising(): void {
		$matcher = new SheetHeaderMatcher(referenced: ['App ID', 'Naam']);

		$this->assertSame(expected: 'App ID', actual: $matcher->nameFor(header: CmdbWorkbookReader::normaliseHeader(header: ' app  id ')));
		$this->assertSame(expected: 'Naam', actual: $matcher->nameFor(header: 'Naam'));
	}//end testAHeaderMatchesItsReferencedColumnAfterNormalising()

	/**
	 * An empty cell and a header nobody references name no column.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function testAnEmptyOrUnknownHeaderNamesNoColumn(): void {
		$matcher = new SheetHeaderMatcher(referenced: ['App ID']);

		$this->assertNull(actual: $matcher->nameFor(header: null));
		$this->assertNull(actual: $matcher->nameFor(header: 'Leverancier'));
	}//end testAnEmptyOrUnknownHeaderNamesNoColumn()
}//end class
