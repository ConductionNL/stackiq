<?php

/**
 * StackIQ SharedUsageFilter
 *
 * A view can carry the organisation's own gebruik and the gebruik it shares
 * in (deelnames). On one referentiecomponent the owned entry wins over a
 * shared entry for the same application, but a shared entry for a DIFFERENT
 * application on that component stays: dropping every shared entry of a
 * component as soon as one owned entry is there hid applications the
 * organisation only shares in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/deelnames-gebruik/spec.md#requirement-deduplication-must-prevent-duplicate-module-nodes
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Removes the shared gebruik that an owned gebruik already shows, per referentiecomponent.
 *
 * @spec openspec/specs/deelnames-gebruik/spec.md#requirement-deduplication-must-prevent-duplicate-module-nodes
 */
final class SharedUsageFilter {

	/**
	 * The shared gebruik, per element, without the entries the owned gebruik of that element already shows.
	 *
	 * @param array<string, array> $shared The deelnames gebruik, keyed by elementRef.
	 * @param array<string, array> $owned  The owned gebruik, keyed by elementRef.
	 *
	 * @return array<string, array> The shared gebruik that remains; an element with nothing left is dropped.
	 *
	 * @spec openspec/specs/deelnames-gebruik/spec.md#requirement-deduplication-must-prevent-duplicate-module-nodes
	 */
	public static function withoutOwned(array $shared, array $owned): array {
		$kept = [];
		foreach ($shared as $elementRef => $rows) {
			$ownedKeys = self::keysOf(rows: $owned[$elementRef] ?? []);
			$left = array_filter($rows, static fn ($row): bool => self::isOwned(row: $row, ownedKeys: $ownedKeys) === false);
			if ($left !== []) {
				$kept[$elementRef] = array_values($left);
			}
		}

		return $kept;
	}//end withoutOwned()

	/**
	 * The identity keys of a list of gebruik rows.
	 *
	 * @param array $rows The gebruik rows.
	 *
	 * @return array<string, true> The keys, as a set.
	 */
	private static function keysOf(array $rows): array {
		$keys = [];
		foreach ($rows as $row) {
			$keys += array_fill_keys(self::rowKeys(row: $row), true);
		}

		return $keys;
	}//end keysOf()

	/**
	 * Whether a shared row is the same gebruik, or the same application, as an owned one.
	 *
	 * @param mixed               $row       The shared gebruik row.
	 * @param array<string, true> $ownedKeys The owned keys of the same element.
	 *
	 * @return bool True when an owned row already shows it.
	 */
	private static function isOwned(mixed $row, array $ownedKeys): bool {
		return array_intersect_key(array_flip(self::rowKeys(row: $row)), $ownedKeys) !== [];
	}//end isOwned()

	/**
	 * A row's keys: its object id, and its application as the overlay keys it.
	 *
	 * @param mixed $row The gebruik row.
	 *
	 * @return string[] The keys; none for a row that is not an array.
	 */
	private static function rowKeys(mixed $row): array {
		if (is_array($row) === false) {
			return [];
		}

		$keys = ['app:'.self::application(row: $row)];
		if (is_scalar($row['id'] ?? null) === true) {
			$keys[] = 'id:'.$row['id'];
		}

		return $keys;
	}//end rowKeys()

	/**
	 * The application a gebruik row is for: its module, module name, linked module, else its name.
	 *
	 * A row that names no application at all keys as '' and so matches another
	 * such row on the same element, which keeps the per-element rule for data
	 * that only carries an elementRef.
	 *
	 * @param array $row The gebruik row.
	 *
	 * @return string The application key.
	 */
	private static function application(array $row): string {
		$application = $row['module'] ?? $row['moduleName'] ?? self::linkedModule(row: $row) ?? $row['name'] ?? '';
		if (is_scalar($application) === false) {
			return '';
		}

		return (string) $application;
	}//end application()

	/**
	 * The id (else the name) of the module the expansion linked to a gebruik row.
	 *
	 * @param array $row The gebruik row.
	 *
	 * @return mixed The linked module's id or name, or null.
	 */
	private static function linkedModule(array $row): mixed {
		$linked = $row['_linked_module'] ?? null;
		if (is_array($linked) === false) {
			return null;
		}

		return $linked['id'] ?? $linked['identifier'] ?? $linked['name'] ?? null;
	}//end linkedModule()
}//end class
