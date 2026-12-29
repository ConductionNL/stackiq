<?php

/**
 * Sheet resolve plan
 *
 * What resolving the columns of every present source sheet is told: the workbook, the sheets and the profile.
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
 * The header-only workbook, the present source sheets in profile order and the import profile.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class SheetResolvePlan {
	/**
	 * Name which sheets of which workbook are resolved against which profile.
	 *
	 * @param object             $spreadsheet The workbook, loaded with the header row only.
	 * @param array<int, string> $sheetNames  The present source sheets, in profile order.
	 * @param CmdbImportProfile  $profile     The import profile.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function __construct(
		public readonly object $spreadsheet,
		public readonly array $sheetNames,
		public readonly CmdbImportProfile $profile,
	) {
	}//end __construct()
}//end class
