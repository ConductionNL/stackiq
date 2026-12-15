<?php

/**
 * OpenRegister entities for tests that hand them to OpenRegister's own classes.
 *
 * OpenRegister's real PermissionAsk types its schema (`Schema $schema`) and
 * object (`?ObjectEntity $object`); the tests/Stubs one takes any object.
 * Under a booted server (CI) the real class loads, so a test fake there is a
 * TypeError that the code under test catches as "the permission check
 * failed". This builds the real entity through its setters when it is a
 * Nextcloud entity, and the test's own fake against the stubs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Support;

/**
 * Builds and reads entity doubles that fit the real or the stub PermissionAsk.
 */
final class OpenRegisterEntityDouble {

	private const SCHEMA = 'OCA\\OpenRegister\\Db\\Schema';

	/**
	 * A schema with these field values.
	 *
	 * @param array<string, mixed> $values Field values by field name (id, slug, properties, ...).
	 *
	 * @return object The real Schema, or a plain object against the stubs.
	 */
	public static function schema(array $values): object {
		return self::real(class: self::SCHEMA, values: $values, fallback: (object) $values);
	}//end schema()

	/**
	 * The real OpenRegister entity with these field values, or the fallback.
	 *
	 * @param string               $class    The OpenRegister entity class.
	 * @param array<string, mixed> $values   Field values by field name.
	 * @param object               $fallback What to use where the class is not a Nextcloud entity (tests/Stubs).
	 *
	 * @return object The entity.
	 */
	public static function real(string $class, array $values, object $fallback): object {
		if (class_exists($class) === false || is_subclass_of($class, 'OCP\\AppFramework\\Db\\Entity') === false) {
			return $fallback;
		}

		$entity = new $class();
		foreach ($values as $field => $value) {
			$entity->{'set' . ucfirst($field)}($value);
		}

		return $entity;
	}//end real()

	/**
	 * One field of a schema made by schema().
	 *
	 * @param object $schema The schema.
	 * @param string $field  The field name.
	 *
	 * @return mixed The value.
	 */
	public static function field(object $schema, string $field): mixed {
		if ($schema instanceof \stdClass) {
			return ($schema->{$field} ?? null);
		}

		return $schema->{'get' . ucfirst($field)}();
	}//end field()
}//end class
