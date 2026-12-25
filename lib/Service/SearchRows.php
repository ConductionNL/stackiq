<?php

/**
 * Search rows
 *
 * The rows of an OpenRegister search answer as plain arrays.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;

/**
 * Turns what searchObjects() answers into a list of object arrays.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
 */
final class SearchRows {
	/**
	 * The rows of a search answer: an entity becomes its object plus its uuid as `id`,
	 * an array row is kept, anything else is dropped. A non-array answer has no rows.
	 *
	 * @param mixed $found The search answer, with or without a `results` key.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public static function fromFound(mixed $found): array {
		if (is_array($found) === false) {
			return [];
		}

		$rows = array_map(callback: fn (mixed $row): ?array => self::row(row: $row), array: ($found['results'] ?? $found));
		return array_values(array_filter($rows, fn (?array $row): bool => $row !== null));
	}//end fromFound()

	/**
	 * One row as an array: an entity's object plus its uuid as `id`, an array as it is, anything else null.
	 *
	 * @param mixed $row The search row.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	private static function row(mixed $row): ?array {
		if ($row instanceof ObjectEntityInterface) {
			return $row->getObject() + ['id' => $row->getUuid()];
		}

		if (is_array($row) === true) {
			return $row;
		}

		return null;
	}//end row()
}//end class
