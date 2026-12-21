<?php

/**
 * Object type target
 *
 * The configured register and schema of one object type.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-service/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Settings;

/**
 * Reads the register and schema of an object type from a locator.
 *
 * @spec openspec/specs/settings-service/spec.md
 */
final class ObjectTypeTarget {
	/**
	 * The configured register and schema of an object type, or null when either is missing.
	 *
	 * @param ObjectTypeLocatorInterface $types      Where the object types are configured.
	 * @param string                     $objectType The object type.
	 *
	 * @return array{register: int, schema: int}|null
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	public static function forObjectType(ObjectTypeLocatorInterface $types, string $objectType): ?array {
		$register = $types->getRegisterIdForObjectType($objectType);
		$schema   = $types->getSchemaIdForObjectType($objectType);
		if ($register === null || $schema === null) {
			return null;
		}

		return ['register' => $register, 'schema' => $schema];
	}//end forObjectType()
}//end class
