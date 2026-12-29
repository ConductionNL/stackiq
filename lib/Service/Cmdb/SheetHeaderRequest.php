<?php

/**
 * Sheet header request
 *
 * The sheet name and the import profile that one header row is resolved against.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Cmdb;

/**
 * One source sheet's name and the import profile its header row is resolved against.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
final class SheetHeaderRequest {
	/**
	 * Name the sheet whose header row is resolved.
	 *
	 * @param string            $sheetName The sheet name.
	 * @param CmdbImportProfile $profile   The import profile.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function __construct(
		public readonly string $sheetName,
		public readonly CmdbImportProfile $profile,
	) {
	}//end __construct()
}//end class
