<?php

/**
 * Unit tests for OwnershipMove.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-move-between-organisations/specs/move-between-organisations/spec.md#requirement-req-mbo-001-an-administrator-moves-chosen-entries-to-another-organisation-and-they-keep-their-identity
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Organisation;

use OCA\Stackiq\Service\Organisation\OwnershipMap;
use OCA\Stackiq\Service\Organisation\OwnershipMove;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A move re-points the organisation and the owning field, and nothing else.
 */
#[CoversClass(\OCA\Stackiq\Service\Organisation\OwnershipMove::class)]
#[UsesClass(\OCA\Stackiq\Service\Organisation\OwnershipMap::class)]
class OwnershipMoveTest extends TestCase {

	/**
	 * An owning field naming the source moves to the target, with `@self`.
	 *
	 * @return void
	 */
	public function testAFieldNamingTheSourceMovesToTheTarget(): void {
		$move = new OwnershipMove(source: 'org-a', target: 'org-b');

		$this->assertSame(
			['consumer' => 'org-b', 'note' => 'x', '@self' => ['id' => 'u', 'organisation' => 'org-b']],
			$move->applyTo(data: ['consumer' => 'org-a', 'note' => 'x', '@self' => ['id' => 'u', 'organisation' => 'org-a']], schema: 'usage')
		);
	}//end testAFieldNamingTheSourceMovesToTheTarget()

	/**
	 * A field naming a third organisation stays; a broken `@self` is replaced.
	 *
	 * @return void
	 */
	public function testAThirdOrganisationStaysAndABrokenSelfIsReplaced(): void {
		$move = new OwnershipMove(source: 'org-a', target: 'org-b');

		$this->assertSame(
			['consumer' => 'org-c', '@self' => ['organisation' => 'org-b']],
			$move->applyTo(data: ['consumer' => 'org-c', '@self' => 'broken'], schema: 'usage')
		);
	}//end testAThirdOrganisationStaysAndABrokenSelfIsReplaced()

	/**
	 * An empty owning field belongs to the source, so it is filled with the target.
	 *
	 * @return void
	 */
	public function testAnEmptyFieldIsFilledWithTheTarget(): void {
		$move = new OwnershipMove(source: 'org-a', target: 'org-b');

		$this->assertSame(
			['consumer' => 'org-b', '@self' => ['organisation' => 'org-b']],
			$move->applyTo(data: ['consumer' => '', '@self' => []], schema: 'usage')
		);
	}//end testAnEmptyFieldIsFilledWithTheTarget()

	/**
	 * A schema without an owning field only gets its `@self` re-pointed.
	 *
	 * @return void
	 */
	public function testASchemaWithoutAnOwningFieldOnlyMovesSelf(): void {
		$schema = 'no-such-schema';
		$this->assertNull((new OwnershipMap())->owningFieldOf(schema: $schema));

		$this->assertSame(
			['x' => 'org-a', '@self' => ['organisation' => 'org-b']],
			(new OwnershipMove(source: 'org-a', target: 'org-b'))->applyTo(data: ['x' => 'org-a'], schema: $schema)
		);
	}//end testASchemaWithoutAnOwningFieldOnlyMovesSelf()
}//end class
