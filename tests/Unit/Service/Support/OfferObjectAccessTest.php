<?php

/**
 * Tests for the system-level object access the offer services share.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Support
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

namespace OCA\Stackiq\Tests\Unit\Service\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Support\OfferObjectAccess;
use PHPUnit\Framework\TestCase;

/**
 * OfferObjectAccess.
 */
class OfferObjectAccessTest extends TestCase {

	/**
	 * An object that uses the trait and exposes its private helpers.
	 *
	 * @return object
	 */
	private function access(): object {
		return new class {
			use OfferObjectAccess;

			/**
			 * Call a private helper of the trait.
			 *
			 * @param string       $method    The helper
			 * @param array<mixed> $arguments Its arguments
			 *
			 * @return mixed
			 */
			public function call(string $method, array $arguments): mixed {
				return $this->$method(...$arguments);
			}

			/**
			 * The trait's lookups are not used by these helpers.
			 *
			 * @return array{0: null, 1: null}
			 */
			private function lookupServices(): array {
				return [null, null];
			}
		};
	}//end access()

	/**
	 * A find reads the object in its register and schema with RBAC and multitenancy off.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function testFindAsSystemBypassesRbacAndMultitenancy(): void {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')->with(
			'obj-1',
			$this->callback(static fn (ObjectFindOptions $options): bool => $options->register === 3 && $options->schema === 'offer'),
			false,
			false
		)->willReturn($entity);

		$this->assertSame($entity, $this->access()->call('findAsSystem', [$objects, 'obj-1', 3, 'offer']));
	}//end testFindAsSystemBypassesRbacAndMultitenancy()

	/**
	 * A save writes over the existing object, in its own register and schema, under the given uuid, as the system.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function testSaveOverAsSystemWritesIntoTheExistingObjectsPlace(): void {
		$existing = $this->createMock(ObjectEntityInterface::class);
		$existing->method('getRegister')->willReturn('7');
		$existing->method('getSchema')->willReturn('12');
		$saved = $this->createMock(ObjectEntityInterface::class);

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')->with(
			['naam' => 'x'],
			$this->callback(
				static fn (ObjectSaveOptions $options): bool => $options->uuid === 'uuid-1'
					&& $options->target->register === '7'
					&& $options->target->schema === '12'
			),
			false,
			false
		)->willReturn($saved);

		$this->assertSame($saved, $this->access()->call('saveOverAsSystem', [$objects, $existing, ['naam' => 'x'], 'uuid-1']));
	}//end testSaveOverAsSystemWritesIntoTheExistingObjectsPlace()

	/**
	 * A delete removes the uuid as the system and returns OpenRegister's answer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function testDeleteAsSystemBypassesRbacAndMultitenancy(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('deleteObject')->with(
			$this->callback(static fn (ObjectDeletion $deletion): bool => $deletion->uuid === 'uuid-2'),
			false,
			false
		)->willReturn(true);

		$this->assertTrue($this->access()->call('deleteAsSystem', [$objects, 'uuid-2']));
	}//end testDeleteAsSystemBypassesRbacAndMultitenancy()

	/**
	 * An empty page has no results on page one of zero.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function testEmptyPage(): void {
		$this->assertSame(
			['results' => [], 'total' => 0, 'page' => 1, 'pages' => 0, 'limit' => 20, 'offset' => 0],
			$this->access()->call('emptyPage', [])
		);
	}//end testEmptyPage()
}//end class
