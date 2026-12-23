<?php

/**
 * Stackiq DemoObjectFields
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
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Rewrites the top-level fields of the objects of a demo descriptor, the one
 * walk the demo-data rewrites (empty placeholders, relative dates) share.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 *
 * @spec openspec/changes/archive/2026-11-25-insight-supplier-facet/tasks.md#task-4-seed-suppliers-and-document-the-facet
 */
final class DemoObjectFields {
	/**
	 * The descriptor with every top-level field of `components.objects` passed through a rewrite.
	 *
	 * A descriptor without an object list, and an entry that is no object, is kept as it is.
	 *
	 * @param array<string, mixed>          $data    The decoded descriptor.
	 * @param callable(string, mixed):mixed $rewrite The new value of a field, from its key and value.
	 *
	 * @return array<string, mixed> The rewritten descriptor.
	 *
	 * @spec openspec/changes/archive/2026-11-25-insight-supplier-facet/tasks.md#task-4-seed-suppliers-and-document-the-facet
	 */
	public static function map(array $data, callable $rewrite): array {
		$objects = ($data['components']['objects'] ?? null);
		if (is_array($objects) === false) {
			return $data;
		}

		foreach ($objects as $index => $object) {
			if (is_array($object) === true) {
				$objects[$index] = self::rewriteFields(object: $object, rewrite: $rewrite);
			}
		}

		$data['components']['objects'] = $objects;
		return $data;
	}//end map()

	/**
	 * Run the rewrite callback over every field of one object.
	 *
	 * @param array    $object  The object
	 * @param callable $rewrite The rewrite callback (field name, value) returning the new value
	 *
	 * @return array The object with every field rewritten
	 */
	private static function rewriteFields(array $object, callable $rewrite): array {
		foreach ($object as $key => $value) {
			$object[$key] = $rewrite((string)$key, $value);
		}

		return $object;
	}//end rewriteFields()
}//end class
