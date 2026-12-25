<?php

/**
 * The calls to OpenRegister's migration-pack service that differ between its versions.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OpenRegister main seeds a built-in pack through seedBuiltin() and revises
 * one with a PackRevision; an older one took a `builtin` flag on create() and
 * the read time on update(). The store calls through here so it does not
 * care which one is installed.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Cmdb;

/**
 * Version-tolerant writes to OpenRegister's migration-pack service.
 *
 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
 */
final class CmdbImportPackCalls {

	/**
	 * OpenRegister's revision value object, on a version that has it.
	 *
	 * @var string
	 */
	public const REVISION_CLASS = 'OCA\OpenRegister\Service\MigrationPack\PackRevision';

	/**
	 * Store a shipped pack as a built-in pack.
	 *
	 * OpenRegister main seeds a built-in pack through seedBuiltin(); an older
	 * one took a `builtin` flag on create().
	 *
	 * @param object $service OpenRegister's service.
	 * @param array<string, mixed> $definition The pack with the marker.
	 *
	 * @return object The stored entity.
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	public function seedBuiltin(object $service, array $definition): object {
		if (method_exists($service, 'seedBuiltin') === true) {
			return $service->seedBuiltin(definition: $definition);
		}

		return $service->create(definition: $definition, ownerUid: null, builtin: true);
	}//end seedBuiltin()

	/**
	 * Replace a stored pack, refused by OpenRegister when it was saved after `$readAt`.
	 *
	 * OpenRegister main takes the definition and the read time as a
	 * PackRevision on revise(); an older one took both on update().
	 *
	 * @param object $service OpenRegister's service.
	 * @param int $id The row id.
	 * @param array<string, mixed> $definition The pack with the marker.
	 * @param int|null $readAt The `updatedAt` the pack was read with, as a Unix time.
	 *
	 * @return object The stored entity.
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	public function revise(object $service, int $id, array $definition, ?int $readAt): object {
		if (method_exists($service, 'revise') === true && class_exists(self::REVISION_CLASS) === true) {
			$class = self::REVISION_CLASS;
			return $service->revise(id: $id, revision: new $class(definition: $definition, expectedUpdatedAt: $readAt));
		}

		return $service->update(id: $id, definition: $definition, expectedUpdatedAt: $readAt);
	}//end revise()
}//end class
