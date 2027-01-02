<?php

/**
 * Tests for EntryShape.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service\EntryType
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\EntryType;

use OCA\Stackiq\Service\EntryType\EntryShape;
use OCA\Stackiq\Service\EntryTypeService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The type of an entry, the service types a schema allows, and whether a value would be missed.
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-002-the-user-sees-what-carries-over-before-confirming
 */
#[CoversClass(EntryShape::class)]
class EntryShapeTest extends TestCase {
	/**
	 * A catalogService is a service whatever its data; a module is system software only by its type field.
	 *
	 * @return void
	 */
	public function testTheTypeComesFromTheSchemaAndTheModuleType(): void {
		$shape  = new EntryShape();
		$system = EntryTypeService::MODULE_TYPE[EntryTypeService::SYSTEM_SOFTWARE];

		$this->assertSame(expected: EntryTypeService::SERVICE, actual: $shape->typeOf(objectType: 'catalogService', data: ['type' => $system]));
		$this->assertSame(expected: EntryTypeService::SYSTEM_SOFTWARE, actual: $shape->typeOf(objectType: 'module', data: ['type' => $system]));
		$this->assertSame(expected: EntryTypeService::APPLICATION, actual: $shape->typeOf(objectType: 'module', data: ['type' => 'anders']));
		$this->assertSame(expected: EntryTypeService::APPLICATION, actual: $shape->typeOf(objectType: 'module', data: []));
	}//end testTheTypeComesFromTheSchemaAndTheModuleType()

	/**
	 * The service types are the enum of an array-typed `type` property, as strings; anything else has none.
	 *
	 * @return void
	 */
	public function testTheServiceTypesAreTheEnumOfAnArrayTypeProperty(): void {
		$shape = new EntryShape();

		$this->assertSame(
			expected: ['SaaS', '2'],
			actual: $shape->serviceTypesOf(properties: ['type' => ['type' => 'array', 'items' => ['enum' => ['SaaS', 2]]]])
		);
		$this->assertSame(expected: [], actual: $shape->serviceTypesOf(properties: ['type' => ['type' => 'string', 'enum' => ['SaaS']]]));
		$this->assertSame(expected: [], actual: $shape->serviceTypesOf(properties: ['type' => 'array']));
		$this->assertSame(expected: [], actual: $shape->serviceTypesOf(properties: []));
		$this->assertSame(expected: [], actual: $shape->serviceTypesOf(properties: ['type' => ['type' => 'array']]));
	}//end testTheServiceTypesAreTheEnumOfAnArrayTypeProperty()

	/**
	 * Null, an empty string and an empty list are not filled; zero, false and a space are.
	 *
	 * @return void
	 */
	public function testAValueIsFilledUnlessItIsNullEmptyOrAnEmptyList(): void {
		$shape = new EntryShape();

		$this->assertFalse(condition: $shape->isFilled(value: null));
		$this->assertFalse(condition: $shape->isFilled(value: ''));
		$this->assertFalse(condition: $shape->isFilled(value: []));
		$this->assertTrue(condition: $shape->isFilled(value: 0));
		$this->assertTrue(condition: $shape->isFilled(value: false));
		$this->assertTrue(condition: $shape->isFilled(value: ' '));
		$this->assertTrue(condition: $shape->isFilled(value: ['a']));
	}//end testAValueIsFilledUnlessItIsNullEmptyOrAnEmptyList()
}//end class
