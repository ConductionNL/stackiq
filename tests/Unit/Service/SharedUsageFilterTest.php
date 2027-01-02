<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

/**
 * Owned gebruik wins over shared gebruik for the same application on the same
 * referentiecomponent, and only there.
 *
 * @spec openspec/specs/deelnames-gebruik/spec.md
 */

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\SharedUsageFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Stackiq\Service\SharedUsageFilter::class)]
class SharedUsageFilterTest extends TestCase {

	/**
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-different-modules-from-same-referentiecomponent-are-not-deduplicated
	 */
	public function testAnotherApplicationOnAnOwnedComponentIsKept(): void {
		$kept = (new SharedUsageFilter())->withoutOwned(
			shared: ['r1' => [['id' => 's1', 'module' => 'ServiceNow']]],
			owned: ['r1' => [['id' => 'o1', 'module' => 'Topdesk']]]
		);

		$this->assertSame(['r1' => [['id' => 's1', 'module' => 'ServiceNow']]], $kept);
	}

	/**
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-same-module-from-owned-and-deelnames-sources
	 */
	public function testTheSameApplicationOnTheSameComponentIsDropped(): void {
		$kept = (new SharedUsageFilter())->withoutOwned(
			shared: ['r1' => [['id' => 's1', 'module' => 'Topdesk'], ['id' => 's2', 'moduleName' => 'Klantportaal']]],
			owned: ['r1' => [['id' => 'o1', 'module' => 'Topdesk'], ['id' => 'o2', 'name' => 'Klantportaal']]]
		);

		$this->assertSame([], $kept);
	}

	/**
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-organization-appears-in-deelnemers-of-its-own-gebruiksobject
	 */
	public function testTheSameObjectIsDroppedEvenWithoutAModule(): void {
		$kept = (new SharedUsageFilter())->withoutOwned(
			shared: ['r1' => [['id' => 'g1', 'name' => 'Zaaksysteem'], ['id' => 'g2', 'name' => 'Belastingen']]],
			owned: ['r1' => [['id' => 'g1']]]
		);

		$this->assertSame(['r1' => [['id' => 'g2', 'name' => 'Belastingen']]], $kept, 'g1 goes on its id, and the list is re-indexed from zero');
	}

	/**
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-same-module-on-different-referentiecomponenten-is-not-deduplicated
	 */
	public function testAnOwnedApplicationElsewhereDoesNotHideTheSharedOne(): void {
		$shared = ['r2' => [['id' => 's1', 'module' => 'Topdesk']]];

		$this->assertSame($shared, (new SharedUsageFilter())->withoutOwned(shared: $shared, owned: ['r1' => [['id' => 'o1', 'module' => 'Topdesk']]]));
	}

	/**
	 * Two rows linked to the same module are the same application, whatever their ids.
	 *
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-same-module-from-owned-and-deelnames-sources
	 */
	public function testRowsLinkedToTheSameModuleAreTheSameApplication(): void {
		$kept = (new SharedUsageFilter())->withoutOwned(
			shared: ['r1' => [['id' => 's1', '_linked_module' => ['id' => 'm-1']], ['id' => 's2', '_linked_module' => ['id' => 'm-2']]]],
			owned: ['r1' => [['id' => 'o1', '_linked_module' => ['id' => 'm-1', 'name' => 'Topdesk']]]]
		);

		$this->assertSame(['r1' => [['id' => 's2', '_linked_module' => ['id' => 'm-2']]]], $kept);
	}

	/**
	 * Rows that name no application on an owned element are dropped as before; non-array rows never match.
	 */
	public function testRowsWithoutAnApplicationKeepThePerElementRule(): void {
		$kept = (new SharedUsageFilter())->withoutOwned(
			shared: ['r1' => [['id' => 'd1'], 'not-a-row'], 'r2' => [['id' => 'd2']]],
			owned: ['r1' => [['id' => 'g1'], 'x']]
		);

		$this->assertSame(['r1' => ['not-a-row'], 'r2' => [['id' => 'd2']]], $kept);
	}

	/**
	 * A module that is not a scalar names no application, so it keys like a row without one.
	 */
	public function testANonScalarModuleCountsAsNoApplication(): void {
		$kept = (new SharedUsageFilter())->withoutOwned(
			shared: ['r1' => [['id' => 'd1', 'module' => ['id' => 'm-1']]], 'r2' => [['id' => 'd2', 'module' => ['id' => 'm-1']]]],
			owned: ['r1' => [['id' => 'g1']], 'r2' => [['id' => 'g2', 'module' => 'Topdesk']]]
		);

		$this->assertSame(['r2' => [['id' => 'd2', 'module' => ['id' => 'm-1']]]], $kept);
	}
}
