<?php

/**
 * ObjectTypeTarget tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/settings-service/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Settings;

use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCA\Stackiq\Service\Settings\ObjectTypeTarget;
use PHPUnit\Framework\TestCase;

/**
 * The configured register and schema of one object type.
 */
class ObjectTypeTargetTest extends TestCase {
	/**
	 * A locator answering the register and schema of each type.
	 *
	 * @param array<string, int|null> $registers Register id per object type.
	 * @param array<string, int|null> $schemas   Schema id per object type.
	 *
	 * @return ObjectTypeLocatorInterface
	 */
	private function locator(array $registers, array $schemas): ObjectTypeLocatorInterface {
		$types = $this->createMock(ObjectTypeLocatorInterface::class);
		$types->method('getRegisterIdForObjectType')->willReturnCallback(fn (string $type): ?int => ($registers[$type] ?? null));
		$types->method('getSchemaIdForObjectType')->willReturnCallback(fn (string $type): ?int => ($schemas[$type] ?? null));
		return $types;
	}//end locator()

	/**
	 * A configured type answers its own register and schema.
	 *
	 * @return void
	 */
	public function testAConfiguredTypeAnswersItsRegisterAndSchema(): void {
		$types = $this->locator(registers: ['module' => 3, 'gebruik' => 4], schemas: ['module' => 12, 'gebruik' => 13]);

		$this->assertSame(['register' => 4, 'schema' => 13], ObjectTypeTarget::forObjectType(types: $types, objectType: 'gebruik'));
	}//end testAConfiguredTypeAnswersItsRegisterAndSchema()

	/**
	 * A type missing its register or its schema has no target.
	 *
	 * @return void
	 */
	public function testAMissingRegisterOrSchemaHasNoTarget(): void {
		$types = $this->locator(registers: ['noSchema' => 3], schemas: ['noRegister' => 12]);

		$this->assertNull(ObjectTypeTarget::forObjectType(types: $types, objectType: 'noSchema'));
		$this->assertNull(ObjectTypeTarget::forObjectType(types: $types, objectType: 'noRegister'));
		$this->assertNull(ObjectTypeTarget::forObjectType(types: $types, objectType: 'unknown'));
	}//end testAMissingRegisterOrSchemaHasNoTarget()
}//end class
