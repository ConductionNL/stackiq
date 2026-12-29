<?php

/**
 * Tests for the CMDB header and column matcher.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Service\Cmdb\CmdbColumnMatcher;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CmdbColumnMatcher.
 */
class CmdbColumnMatcherTest extends TestCase {

	/**
	 * Referenced names are keyed by their normalised header.
	 *
	 * @return void
	 */
	public function testWantedHeadersKeysByNormalisedHeader(): void {
		$wanted = (new CmdbColumnMatcher())->wantedHeaders(referenced: ['Naam ', 'Eigenaar:']);

		$this->assertSame(['naam' => 'Naam ', 'eigenaar' => 'Eigenaar:'], $wanted);
	}

	/**
	 * A header resolves to its referenced name; null and unknown headers do not.
	 *
	 * @return void
	 */
	public function testWantedNameResolvesOnlyWantedHeaders(): void {
		$matcher = new CmdbColumnMatcher();
		$wanted = ['naam' => 'Naam'];

		$this->assertSame('Naam', $matcher->wantedName(wanted: $wanted, header: '  NAAM: '));
		$this->assertNull($matcher->wantedName(wanted: $wanted, header: 'Overig'));
		$this->assertNull($matcher->wantedName(wanted: $wanted, header: null));
	}

	/**
	 * One warning per absent column, in the order given.
	 *
	 * @return void
	 */
	public function testMissingOptionalColumnsWarnsOncePerAbsentColumn(): void {
		$warnings = (new CmdbColumnMatcher())->missingOptionalColumns(sheetName: 'Apps', absent: ['B', 'D']);

		$this->assertSame(
			[
				['sheet' => 'Apps', 'column' => 'B', 'message' => 'Optional column "B" not found'],
				['sheet' => 'Apps', 'column' => 'D', 'message' => 'Optional column "D" not found'],
			],
			$warnings
		);
		$this->assertSame([], (new CmdbColumnMatcher())->missingOptionalColumns(sheetName: 'Apps', absent: []));
	}

	/**
	 * The first required column the sheet lacks is named, and null means none is lacking.
	 *
	 * @return void
	 */
	public function testFirstMissingNamesTheFirstLackingRequiredColumn(): void {
		$matcher = new CmdbColumnMatcher();

		$this->assertSame('B', $matcher->firstMissing(columns: ['A' => 'A', 'C' => 'C'], required: ['A', 'B', 'D']));
		$this->assertNull($matcher->firstMissing(columns: ['A' => 'A', 'B' => 'B'], required: ['A', 'B']));
	}
}
