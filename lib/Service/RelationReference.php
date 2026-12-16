<?php

/**
 * The id a stored relation value points at.
 *
 * A relation is stored as a plain id or as an object carrying `id` or `uuid`.
 * Pure.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Reads the id out of a stored relation value.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
final class RelationReference {

	/**
	 * The id a relation value points at: a plain id, or an object carrying one.
	 *
	 * @param mixed $value The stored relation value.
	 *
	 * @return string|null The id, or null when the value names none.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function idOf(mixed $value): ?string {
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		if (is_array($value) === true) {
			return self::relationObjectId(relation: $value);
		}

		return null;
	}//end idOf()

	/**
	 * The id a relation object carries: its non-empty string `id`, else its non-empty string `uuid`.
	 *
	 * @param array<string, mixed> $relation The stored relation object.
	 *
	 * @return string|null The id, or null when the object carries none.
	 */
	private static function relationObjectId(array $relation): ?string {
		foreach (['id', 'uuid'] as $key) {
			if (is_string($relation[$key] ?? null) === true && $relation[$key] !== '') {
				return $relation[$key];
			}
		}

		return null;
	}//end relationObjectId()
}//end class
