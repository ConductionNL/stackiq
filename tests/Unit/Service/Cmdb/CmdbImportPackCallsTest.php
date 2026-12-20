<?php

/**
 * Unit tests for CmdbImportPackCalls.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\OpenRegister\Service\MigrationPack\PackRevision;
use OCA\Stackiq\Service\Cmdb\CmdbImportPackCalls;
use PHPUnit\Framework\TestCase;

/**
 * The pack calls use OpenRegister's current pack API when it has one, and the older one otherwise.
 *
 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
 */
final class CmdbImportPackCallsTest extends TestCase {

	/**
	 * Load the OpenRegister revision value object the current API takes.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();
		if (class_exists(PackRevision::class) === false) {
			require_once __DIR__ . '/../../Support/OpenRegister/PackRevision.php';
		}
	}//end setUpBeforeClass()

	/**
	 * A service with the older API: create(builtin) and update(expectedUpdatedAt).
	 *
	 * @return object
	 */
	private static function olderService(): object {
		return new class {
			/** @var array<int, array<int, mixed>> */
			public array $calls = [];

			public function create(array $definition, ?string $ownerUid, bool $builtin): object {
				$this->calls[] = ['create', $definition, $ownerUid, $builtin];
				return (object)['id' => 1];
			}

			public function update(int $id, array $definition, ?int $expectedUpdatedAt): object {
				$this->calls[] = ['update', $id, $definition, $expectedUpdatedAt];
				return (object)['id' => $id];
			}
		};
	}//end olderService()

	/**
	 * A service with the current API: seedBuiltin() and revise(id, PackRevision).
	 *
	 * @return object
	 */
	private static function currentService(): object {
		return new class {
			/** @var array<int, array<int, mixed>> */
			public array $calls = [];

			public function seedBuiltin(array $definition): object {
				$this->calls[] = ['seedBuiltin', $definition];
				return (object)['id' => 2];
			}

			public function revise(int $id, PackRevision $revision): object {
				$this->calls[] = ['revise', $id, $revision->definition, $revision->expectedUpdatedAt];
				return (object)['id' => $id];
			}
		};
	}//end currentService()

	/**
	 * On the older API a built-in pack is created without an owner and flagged built-in.
	 *
	 * @return void
	 */
	public function testSeedBuiltinOnTheOlderApi(): void {
		$service = self::olderService();

		$pack = (new CmdbImportPackCalls())->seedBuiltin(service: $service, definition: ['slug' => 'vng-swc']);

		$this->assertSame(1, $pack->id);
		$this->assertSame([['create', ['slug' => 'vng-swc'], null, true]], $service->calls);
	}//end testSeedBuiltinOnTheOlderApi()

	/**
	 * On the current API a built-in pack is seeded through seedBuiltin().
	 *
	 * @return void
	 */
	public function testSeedBuiltinOnTheCurrentApi(): void {
		$service = self::currentService();

		$pack = (new CmdbImportPackCalls())->seedBuiltin(service: $service, definition: ['slug' => 'vng-swc']);

		$this->assertSame(2, $pack->id);
		$this->assertSame([['seedBuiltin', ['slug' => 'vng-swc']]], $service->calls);
	}//end testSeedBuiltinOnTheCurrentApi()

	/**
	 * On the older API a revision is a guarded update with the read time.
	 *
	 * @return void
	 */
	public function testReviseOnTheOlderApi(): void {
		$service = self::olderService();

		(new CmdbImportPackCalls())->revise(service: $service, id: 7, definition: ['slug' => 'x'], readAt: 1700000000);

		$this->assertSame([['update', 7, ['slug' => 'x'], 1700000000]], $service->calls);
	}//end testReviseOnTheOlderApi()

	/**
	 * On the current API a revision carries the definition and the read time in a PackRevision.
	 *
	 * @return void
	 */
	public function testReviseOnTheCurrentApi(): void {
		$service = self::currentService();

		$pack = (new CmdbImportPackCalls())->revise(service: $service, id: 7, definition: ['slug' => 'x'], readAt: null);

		$this->assertSame(7, $pack->id);
		$this->assertSame([['revise', 7, ['slug' => 'x'], null]], $service->calls);
	}//end testReviseOnTheCurrentApi()
}//end class
