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
	 * Only mapped columns that are not among the known ones are missing.
	 *
	 * @return void
	 */
	public function testMissingOptionalColumnsListsOnlyTheUnknownOnes(): void {
		$missing = (new CmdbColumnMatcher())->missingOptionalColumns(mapped: ['A', 'B', 'C'], known: ['A', 'C']);

		$this->assertSame(expected: ['B'], actual: $missing);
	}

	/**
	 * Each missing column gets one warning that names the sheet.
	 *
	 * @return void
	 */
	public function testOptionalColumnWarningsNameTheSheetAndTheColumn(): void {
		$warnings = (new CmdbColumnMatcher())->optionalColumnWarnings(sheetName: 'Apps', missing: ['B']);

		$this->assertSame(
			expected: [['sheet' => 'Apps', 'column' => 'B', 'message' => 'Optional column "B" not found']],
			actual: $warnings
		);
		$this->assertSame(expected: [], actual: (new CmdbColumnMatcher())->optionalColumnWarnings(sheetName: 'Apps', missing: []));
	}
}
