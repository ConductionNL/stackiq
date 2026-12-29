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
	 * Every missing optional column produces one warning naming the sheet.
	 *
	 * @return void
	 */
	public function testMissingOptionalColumnsWarnsOncePerMissingColumn(): void {
		$warnings = (new CmdbColumnMatcher())->missingOptionalColumns(sheetName: 'Apps', missing: [1 => 'B', 3 => 'D']);

		$this->assertSame(
			expected: [
				['sheet' => 'Apps', 'column' => 'B', 'message' => 'Optional column "B" not found'],
				['sheet' => 'Apps', 'column' => 'D', 'message' => 'Optional column "D" not found'],
			],
			actual: $warnings
		);
	}

	/**
	 * A sheet that lacks no required column passes.
	 *
	 * @return void
	 */
	public function testNoMissingRequiredColumnPasses(): void {
		(new CmdbColumnMatcher())->refuseMissingRequired(sheetName: 'Apps', missing: []);

		$this->addToAssertionCount(count: 1);
	}//end testNoMissingRequiredColumnPasses()

	/**
	 * A sheet that lacks required columns is refused, naming the first one it lacks.
	 *
	 * @return void
	 */
	public function testAMissingRequiredColumnIsRefusedNamingTheFirst(): void {
		try {
			(new CmdbColumnMatcher())->refuseMissingRequired(sheetName: 'Apps', missing: [2 => 'Naam', 5 => 'ID']);
			$this->fail(message: 'A missing required column must be refused.');
		} catch (CmdbImportException $exception) {
			$this->assertSame(expected: CmdbImportException::MISSING_COLUMN, actual: $exception->getErrorCode());
			$this->assertSame(expected: ['sheet' => 'Apps', 'column' => 'Naam'], actual: $exception->getDetails());
		}
	}//end testAMissingRequiredColumnIsRefusedNamingTheFirst()

}
