<?php

/**
 * Tests for PortfolioOverlapGroups.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\PortfolioOverlapGroups;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The report's overlap list: one group per component, applications listed once and sorted.
 *
 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
 */
#[CoversClass(PortfolioOverlapGroups::class)]
class PortfolioOverlapGroupsTest extends TestCase {
	/**
	 * Rows naming each other on a component make one group with every application once.
	 *
	 * @return void
	 */
	public function testRowsOnTheSameComponentMakeOneGroup(): void {
		$groups = (new PortfolioOverlapGroups())->groupsOf(
			rows: [
				['moduleName' => 'Zaken Twee', 'overlapsWith' => [['componentId' => 'rc-zaak', 'component' => 'Zaaksysteem', 'modules' => ['Zaken Een']]]],
				['moduleName' => 'Zaken Een', 'overlapsWith' => [['componentId' => 'rc-zaak', 'component' => 'Zaaksysteem', 'modules' => ['Zaken Twee']]]],
				['moduleName' => 'Relaties', 'overlapsWith' => [['componentId' => 'rc-crm', 'component' => 'CRM', 'modules' => ['Zaken Een']]]],
				['moduleName' => 'Alleen', 'overlapsWith' => []],
			]
		);

		$this->assertSame(
			expected: [
				['componentId' => 'rc-crm', 'component' => 'CRM', 'applications' => ['Relaties', 'Zaken Een']],
				['componentId' => 'rc-zaak', 'component' => 'Zaaksysteem', 'applications' => ['Zaken Een', 'Zaken Twee']],
			],
			actual: $groups
		);
	}//end testRowsOnTheSameComponentMakeOneGroup()

	/**
	 * Rows without overlaps, or with malformed entries and empty names, make no group and no empty name.
	 *
	 * @return void
	 */
	public function testNoOverlapMakesNoGroup(): void {
		$groups = new PortfolioOverlapGroups();

		$this->assertSame(expected: [], actual: $groups->groupsOf(rows: []));
		$malformed = [['moduleName' => 'Een'], ['moduleName' => 'Twee', 'overlapsWith' => ['not an entry']]];
		$this->assertSame(expected: [], actual: $groups->groupsOf(rows: $malformed));
		$this->assertSame(
			expected: [['componentId' => 'rc-x', 'component' => 'X', 'applications' => ['Twee']]],
			actual: $groups->groupsOf(
				rows: [['moduleName' => '', 'overlapsWith' => [['componentId' => 'rc-x', 'component' => 'X', 'modules' => ['Twee', '']]]]]
			)
		);
	}//end testNoOverlapMakesNoGroup()
}//end class
