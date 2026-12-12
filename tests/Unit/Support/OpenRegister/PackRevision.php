<?php

/**
 * A stand-in for OpenRegister's pack update request (definition plus the `updatedAt` the caller read).
 *
 * @category  Test
 * @package   OCA\OpenRegister\Service\MigrationPack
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

namespace OCA\OpenRegister\Service\MigrationPack;

/**
 * The replacement definition and the `updatedAt` it was based on.
 */
final class PackRevision {
	/**
	 * @param array<string, mixed> $definition The replacement definition.
	 * @param int|null $expectedUpdatedAt The `updatedAt` the caller read, as a Unix time, or null for no check.
	 */
	public function __construct(
		public readonly array $definition,
		public readonly ?int $expectedUpdatedAt = null,
	) {
	}//end __construct()
}//end class
