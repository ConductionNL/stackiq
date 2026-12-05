<?php

/**
 * OpenRegister main's migration-pack service API over the in-memory fake.
 *
 * OpenRegister main seeds a built-in pack with seedBuiltin() (create() has
 * no `builtin` flag) and takes a guarded update as revise(id, PackRevision)
 * (update() has no read time). This wrapper offers exactly that API and
 * stores in the wrapped FakeMigrationPackService, so a test reads the rows
 * and writes there.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Support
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

namespace OCA\Stackiq\Tests\Unit\Support;

use OCA\OpenRegister\Service\MigrationPack\PackRevision;

require_once __DIR__ . '/FakeMigrationPackService.php';

/**
 * The fake with OpenRegister main's method signatures.
 */
final class FakeCurrentMigrationPackService {
	/**
	 * The calls made, by method name.
	 *
	 * @var list<string>
	 */
	public array $calls = [];

	/**
	 * @param FakeMigrationPackService $inner The fake that stores the rows.
	 */
	public function __construct(public readonly FakeMigrationPackService $inner) {
		if (class_exists(PackRevision::class) === false) {
			require_once __DIR__ . '/OpenRegister/PackRevision.php';
		}
	}//end __construct()

	/**
	 * Find a pack by its slug.
	 *
	 * @param string $packSlug The slug.
	 *
	 * @return object
	 */
	public function findByPackSlug(string $packSlug): object {
		return $this->inner->findByPackSlug(packSlug: $packSlug);
	}//end findByPackSlug()

	/**
	 * Find a pack by its row id.
	 *
	 * @param int $id The row id.
	 *
	 * @return object
	 */
	public function find(int $id): object {
		return $this->inner->find(id: $id);
	}//end find()

	/**
	 * Create a pack an administrator owns (never built-in here).
	 *
	 * @param array<string, mixed> $definition The definition.
	 * @param string|null $ownerUid The owner.
	 *
	 * @return object
	 */
	public function create(array $definition, ?string $ownerUid = null): object {
		$this->calls[] = 'create';
		return $this->inner->create(definition: $definition, ownerUid: $ownerUid);
	}//end create()

	/**
	 * Seed a built-in pack.
	 *
	 * @param array<string, mixed> $definition The definition.
	 *
	 * @return object
	 */
	public function seedBuiltin(array $definition): object {
		$this->calls[] = 'seedBuiltin';
		return $this->inner->create(definition: $definition, ownerUid: null, builtin: true);
	}//end seedBuiltin()

	/**
	 * Replace a pack's definition, refused when it was saved after the revision's read time.
	 *
	 * @param int $id The row id.
	 * @param PackRevision $revision The definition and the read time.
	 *
	 * @return object
	 */
	public function revise(int $id, PackRevision $revision): object {
		$this->calls[] = 'revise';
		return $this->inner->update(id: $id, definition: $revision->definition, expectedUpdatedAt: $revision->expectedUpdatedAt);
	}//end revise()

	/**
	 * Overwrite a pack's definition without a check on when it was saved.
	 *
	 * @param int $id The row id.
	 * @param array<string, mixed> $definition The definition.
	 *
	 * @return object
	 */
	public function update(int $id, array $definition): object {
		$this->calls[] = 'update';
		return $this->inner->update(id: $id, definition: $definition);
	}//end update()
}//end class
