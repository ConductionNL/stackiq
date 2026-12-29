<?php

/**
 * Sheet resolve plan test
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

use OCA\Stackiq\Service\Cmdb\CmdbImportProfile;
use OCA\Stackiq\Service\Cmdb\SheetResolvePlan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * A plan keeps the workbook, the sheets and the profile it was given.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
#[CoversClass(SheetResolvePlan::class)]
final class SheetResolvePlanTest extends TestCase {
	/**
	 * The workbook, the sheets and the profile come back as given.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function testKeepsWorkbookSheetsAndProfile(): void {
		$workbook = new stdClass();
		$profile = $this->createStub(originalClassName: CmdbImportProfile::class);

		$plan = new SheetResolvePlan(spreadsheet: $workbook, sheetNames: ['Applicaties'], profile: $profile);

		$this->assertSame(expected: $workbook, actual: $plan->spreadsheet);
		$this->assertSame(expected: ['Applicaties'], actual: $plan->sheetNames);
		$this->assertSame(expected: $profile, actual: $plan->profile);
	}//end testKeepsWorkbookSheetsAndProfile()
}//end class
