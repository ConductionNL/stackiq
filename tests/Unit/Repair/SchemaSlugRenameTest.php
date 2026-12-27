<?php

/**
 * SchemaSlugRename Test
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec exclude No canonical spec covers the cross-app slug namespacing pass.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Repair;

use OCA\Stackiq\Repair\SchemaSlugRename;
use PHPUnit\Framework\TestCase;

/**
 * A new rename plan has no slugs, and "not looked up" stays apart from "looked up, found none".
 */
final class SchemaSlugRenameTest extends TestCase {

	/**
	 * A new plan names no slugs and has looked nothing up.
	 *
	 * @return void
	 */
	public function testANewPlanHasNoSlugsAndNoLookups(): void {
		$rename = new SchemaSlugRename();

		$this->assertSame('', $rename->from);
		$this->assertSame('', $rename->to);
		$this->assertSame('', $rename->with);
		$this->assertNull($rename->old);
		$this->assertNull($rename->new);
	}//end testANewPlanHasNoSlugsAndNoLookups()

	/**
	 * An empty lookup result is not the unreadable-table marker the repair step checks for.
	 *
	 * @return void
	 */
	public function testAnEmptyLookupIsNotTheUnreadableMarker(): void {
		$rename = new SchemaSlugRename();
		$rename->old = [];
		$rename->new = [];

		$this->assertNotNull($rename->old);
		$this->assertNotNull($rename->new);
		$this->assertSame([], $rename->old);
	}//end testAnEmptyLookupIsNotTheUnreadableMarker()

	/**
	 * A plan keeps what the planner filled in, and plans do not share state.
	 *
	 * @return void
	 */
	public function testAPlanKeepsItsFieldsAndDoesNotShareThem(): void {
		$first = new SchemaSlugRename();
		$first->from = 'contact';
		$first->to = 'stackiq-contact';
		$first->with = 'pipelinq';
		$first->old = [7];
		$first->new = [];

		$second = new SchemaSlugRename();

		$this->assertSame('contact', $first->from);
		$this->assertSame('stackiq-contact', $first->to);
		$this->assertSame('pipelinq', $first->with);
		$this->assertSame([7], $first->old);
		$this->assertSame('', $second->from);
		$this->assertNull($second->old);
	}//end testAPlanKeepsItsFieldsAndDoesNotShareThem()
}//end class
