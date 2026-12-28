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

use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Service\Cmdb\CmdbColumnMatcher;
use OCA\Stackiq\Service\Cmdb\SheetColumns;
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
	 * Only mapped columns that are neither resolved nor skipped produce a warning.
	 *
	 * @return void
	 */
	public function testMissingOptionalColumnsWarnsOnlyForUnresolvedUnskipped(): void {
		$sheet = new SheetColumns(name: 'Apps', columns: ['A' => 'A'], required: [], absent: ['C']);
		$warnings = (new CmdbColumnMatcher())->missingOptionalColumns(sheet: $sheet, mapped: ['A', 'B', 'C']);

		$this->assertSame([['sheet' => 'Apps', 'column' => 'B', 'message' => 'Optional column "B" not found']], $warnings);
	}

	/**
	 * A required column is never warned about as optional, and a sheet that has one passes.
	 *
	 * @return void
	 */
	public function testRequiredColumnsAreNotWarnedAboutAndPresentOnesPass(): void {
		$sheet = new SheetColumns(name: 'Apps', columns: ['A' => 'Naam'], required: ['Naam'], absent: []);
		$matcher = new CmdbColumnMatcher();

		$matcher->assertRequiredPresent(sheet: $sheet);

		$this->assertSame([], $matcher->missingOptionalColumns(sheet: $sheet, mapped: ['Naam']));
	}

	/**
	 * A sheet without a required column is refused, naming the sheet and the column.
	 *
	 * @return void
	 */
	public function testAMissingRequiredColumnIsRefusedWithSheetAndColumn(): void {
		$sheet = new SheetColumns(name: 'Apps', columns: ['A' => 'Naam'], required: ['Naam', 'Eigenaar'], absent: []);

		try {
			(new CmdbColumnMatcher())->assertRequiredPresent(sheet: $sheet);
			$this->fail('A missing required column must be refused');
		} catch (CmdbImportException $exception) {
			$this->assertSame(CmdbImportException::MISSING_COLUMN, $exception->getErrorCode());
			$this->assertSame(['sheet' => 'Apps', 'column' => 'Eigenaar'], $exception->getDetails());
		}
	}
}
