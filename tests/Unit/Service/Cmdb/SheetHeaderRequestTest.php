<?php

/**
 * Sheet header request test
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

use OCA\Stackiq\Service\Cmdb\CmdbImportProfile;
use OCA\Stackiq\Service\Cmdb\SheetHeaderRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A request keeps the sheet name and the profile it was given.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
#[CoversClass(SheetHeaderRequest::class)]
final class SheetHeaderRequestTest extends TestCase {
	/**
	 * The name and the very same profile instance come back unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function testKeepsSheetNameAndProfile(): void {
		$profile = $this->createStub(CmdbImportProfile::class);
		$request = new SheetHeaderRequest(sheetName: 'Applicaties', profile: $profile);

		$this->assertSame('Applicaties', $request->sheetName);
		$this->assertSame($profile, $request->profile);
	}//end testKeepsSheetNameAndProfile()

	/**
	 * forSheets gives one request per sheet, in order, sharing the profile.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function testForSheetsKeepsOrderAndProfile(): void {
		$profile  = $this->createStub(CmdbImportProfile::class);
		$requests = SheetHeaderRequest::forSheets(sheetNames: [3 => 'Applicaties', 7 => 'Koppelingen'], profile: $profile);

		$this->assertSame(['Applicaties', 'Koppelingen'], array_map(static fn (SheetHeaderRequest $request): string => $request->sheetName, $requests));
		$this->assertSame([0, 1], array_keys($requests));
		$this->assertSame($profile, $requests[1]->profile);
		$this->assertSame([], SheetHeaderRequest::forSheets(sheetNames: [], profile: $profile));
	}//end testForSheetsKeepsOrderAndProfile()
}//end class
