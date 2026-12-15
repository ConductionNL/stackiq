<?php

/**
 * An OpenRegister schema for tests that hand one to a PermissionAsk.
 *
 * OpenRegister's real PermissionAsk types its schema (`Schema $schema`); the
 * tests/Stubs one takes any object. Under a booted server (CI) the real class
 * loads, so a plain object there is a TypeError that the code under test
 * catches as "the permission check failed". This builds the real Schema
 * through its setters when it is a Nextcloud entity, and a plain object
 * against the stubs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Support;

/**
 * Builds and reads schema doubles that fit the real or the stub PermissionAsk.
 */
final class OpenRegisterSchemaDouble {

	private const SCHEMA = 'OCA\\OpenRegister\\Db\\Schema';

	/**
	 * A schema with these field values.
	 *
	 * @param array<string, mixed> $values Field values by field name (id, slug, properties, ...).
	 *
	 * @return object The real Schema, or a plain object against the stubs.
	 */
	public static function make(array $values): object {
		if (class_exists(self::SCHEMA) === false || is_subclass_of(self::SCHEMA, 'OCP\\AppFramework\\Db\\Entity') === false) {
			return (object) $values;
		}

		$class  = self::SCHEMA;
		$schema = new $class();
		foreach ($values as $field => $value) {
			$schema->{'set' . ucfirst($field)}($value);
		}

		return $schema;
	}//end make()

	/**
	 * One field of a schema made by make().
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
