<?php

/**
 * A stand-in for OpenRegister's contract to run a create that keeps the lifecycle state it carries.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Kernel\Contracts\Core
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Run an operation in which a create keeps the lifecycle state it carries.
 */
interface LifecycleStatesKeeperInterface {
	/**
	 * Run the operation; while it runs, a create keeps the lifecycle state it carries.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return mixed What the operation returned.
	 */
	public function keepingStates(callable $operation): mixed;
}//end interface
