<?php

/**
 * Tests for the calls that bridge the old and the new OpenRegister migration-pack API.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\OpenRegister\Service\MigrationPack\PackRevision;
use OCA\Stackiq\Service\Cmdb\CmdbImportPackCalls;
use PHPUnit\Framework\TestCase;

if (class_exists(PackRevision::class) === false) {
	require_once __DIR__ . '/../../Support/OpenRegister/PackRevision.php';
}

/**
 * CmdbImportPackCalls.
 */
class CmdbImportPackCallsTest extends TestCase {

	/**
	 * A pack service from before seedBuiltin() and revise(): create() and update() only.
	 *
	 * @return object
	 */
	private function olderService(): object {
		return new class {
			/**
			 * Calls made, by method.
			 *
			 * @var list<array<int, mixed>>
			 */
			public array $calls = [];

			/**
			 * Create a pack.
			 *
			 * @param array<string, mixed> $definition The definition
			 * @param string|null          $ownerUid   The owner
			 * @param bool                 $builtin    Whether it ships with the app
			 *
			 * @return object
			 */
			public function create(array $definition, ?string $ownerUid, bool $builtin): object {
				$this->calls[] = ['create', $definition, $ownerUid, $builtin];
				return (object)['via' => 'create'];
			}

			/**
			 * Update a pack.
			 *
			 * @param int                  $id                The pack id
			 * @param array<string, mixed> $definition        The definition
			 * @param int|null             $expectedUpdatedAt The optimistic-lock stamp
			 *
			 * @return object
			 */
			public function update(int $id, array $definition, ?int $expectedUpdatedAt): object {
				$this->calls[] = ['update', $id, $definition, $expectedUpdatedAt];
				return (object)['via' => 'update'];
			}
		};
	}//end olderService()

	/**
	 * A pack service with seedBuiltin() and revise().
	 *
	 * @return object
	 */
	private function currentService(): object {
		return new class {
			/**
			 * Calls made, by method.
			 *
			 * @var list<array<int, mixed>>
			 */
			public array $calls = [];

			/**
			 * Seed a built-in pack.
			 *
			 * @param array<string, mixed> $definition The definition
			 *
			 * @return object
			 */
			public function seedBuiltin(array $definition): object {
				$this->calls[] = ['seedBuiltin', $definition];
				return (object)['via' => 'seedBuiltin'];
			}

			/**
			 * Revise a pack.
			 *
			 * @param int          $id       The pack id
			 * @param PackRevision $revision The revision
			 *
			 * @return object
			 */
			public function revise(int $id, PackRevision $revision): object {
				$this->calls[] = ['revise', $id, $revision->definition, $revision->expectedUpdatedAt];
				return (object)['via' => 'revise'];
			}
		};
	}//end currentService()

	/**
	 * On the current API a built-in pack is seeded and an edit is a guarded revision.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	public function testTheCurrentApiSeedsAndRevises(): void {
		$service = $this->currentService();
		$calls = new CmdbImportPackCalls();

		$this->assertSame('seedBuiltin', $calls->seedBuiltin(service: $service, definition: ['slug' => 'cmdb'])->via);
		$this->assertSame('revise', $calls->revise(service: $service, id: 4, definition: ['slug' => 'cmdb', 'v' => 2], readAt: 1700)->via);
		$this->assertSame(
			[['seedBuiltin', ['slug' => 'cmdb']], ['revise', 4, ['slug' => 'cmdb', 'v' => 2], 1700]],
			$service->calls
		);
	}//end testTheCurrentApiSeedsAndRevises()

	/**
	 * On the older API a built-in pack is created ownerless and an edit is an update with the read stamp.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	public function testTheOlderApiCreatesAndUpdates(): void {
		$service = $this->olderService();
		$calls = new CmdbImportPackCalls();

		$this->assertSame('create', $calls->seedBuiltin(service: $service, definition: ['slug' => 'cmdb'])->via);
		$this->assertSame('update', $calls->revise(service: $service, id: 4, definition: ['slug' => 'cmdb'], readAt: null)->via);
		$this->assertSame(
			[['create', ['slug' => 'cmdb'], null, true], ['update', 4, ['slug' => 'cmdb'], null]],
			$service->calls
		);
	}//end testTheOlderApiCreatesAndUpdates()

	/**
	 * The revision class name points at OpenRegister's PackRevision.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	public function testTheRevisionClassIsOpenRegistersPackRevision(): void {
		$this->assertSame(PackRevision::class, CmdbImportPackCalls::REVISION_CLASS);
	}//end testTheRevisionClassIsOpenRegistersPackRevision()
}//end class
