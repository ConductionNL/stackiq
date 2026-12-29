<?php

/**
 * Optional column check
 *
 * What one sheet's optional-column check is told: the sheet, the pack columns, the columns it resolved and the ones to skip.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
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

namespace OCA\Stackiq\Service\Cmdb;

/**
 * The sheet name, the sheet-mapped pack sources, the resolved columns and the columns to skip.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class OptionalColumnCheck {
	/**
	 * Bring one sheet's column facts together.
	 *
	 * @param string                $sheetName The sheet name.
	 * @param array<int, string>    $mapped    The sheet-mapped pack sources.
	 * @param array<string, string> $columns   The sheet's resolved columns, column letter => column name.
	 * @param array<int, string>    $skip      Required columns and the columns the sheet is known to lack.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function __construct(
		public readonly string $sheetName,
		public readonly array $mapped,
		public readonly array $columns,
		public readonly array $skip,
	) {
	}//end __construct()
}//end class
