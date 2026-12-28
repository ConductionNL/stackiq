<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Export;

use OCA\Stackiq\Service\Export\CatalogExportRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The export request value object.
 */
#[CoversClass(\OCA\Stackiq\Service\Export\CatalogExportRequest::class)]
final class CatalogExportRequestTest extends TestCase {

	/**
	 * Without arguments the request is an unfiltered CSV of every column; given ones are kept.
	 *
	 * @return void
	 */
	public function testDefaultsAndGivenValues(): void {
		$default = new CatalogExportRequest();
		self::assertSame([[], null, [], [], 'csv'], [$default->facets, $default->search, $default->quickFilter, $default->columns, $default->format]);

		$given = new CatalogExportRequest(facets: ['status' => 'x'], search: 'zaak', quickFilter: ['mine' => true], columns: ['name'], format: 'xlsx');
		self::assertSame([['status' => 'x'], 'zaak', ['mine' => true], ['name'], 'xlsx'], [$given->facets, $given->search, $given->quickFilter, $given->columns, $given->format]);
	}//end testDefaultsAndGivenValues()
}//end class
