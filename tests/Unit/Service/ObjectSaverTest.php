<?php

/**
 * Unit tests for ObjectSaver.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ObjectSaver;
use OCA\Stackiq\Service\SaveTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The saver hands the object and its target to the object service and returns what it returns.
 */
#[CoversClass(ObjectSaver::class)]
#[UsesClass(SaveTarget::class)]
final class ObjectSaverTest extends TestCase {

	/**
	 * The target factory builds the register, schema and uuid a save is aimed at; the uuid defaults to a create.
	 *
	 * @return void
	 */
	public function testTargetCarriesTheRegisterSchemaAndUuid(): void {
		$saver = new ObjectSaver();

		$update = $saver->target(place: ['register' => 3, 'schema' => 'person', 'uuid' => 'u-1']);
		$create = $saver->target(place: ['register' => 'r', 'schema' => null]);

		$this->assertSame([3, 'person', 'u-1'], [$update->register, $update->schema, $update->uuid]);
		$this->assertSame(['r', null, null], [$create->register, $create->schema, $create->uuid]);
	}//end testTargetCarriesTheRegisterSchemaAndUuid()

	/**
	 * A save with only the required arguments leaves RBAC and multitenancy to the service default.
	 *
	 * @return void
	 */
	public function testSaveWithDefaultsPassesNoAccessFlags(): void {
		$service = new class {
			/** @var array<string,mixed> */
			public array $received = [];

			public function saveObject(...$arguments): string {
				$this->received = $arguments;
				return 'saved';
			}
		};

		$result = (new ObjectSaver())->save(objectService: $service, object: ['a' => 1], target: new SaveTarget(register: 3, schema: 4));

		$this->assertSame('saved', $result);
		$this->assertSame(['a' => 1], $service->received['object']);
		$this->assertArrayNotHasKey('_rbac', $service->received);
		$this->assertArrayNotHasKey('_multitenancy', $service->received);
	}//end testSaveWithDefaultsPassesNoAccessFlags()

	/**
	 * Explicit flags are passed through to the object service.
	 *
	 * @return void
	 */
	public function testSavePassesExplicitAccessFlags(): void {
		$service = new class {
			/** @var array<string,mixed> */
			public array $received = [];

			public function saveObject(...$arguments): string {
				$this->received = $arguments;
				return 'saved';
			}
		};

		(new ObjectSaver())->save(
			objectService: $service,
			object: [],
			target: new SaveTarget(register: 3, schema: 4, uuid: 'u-1'),
			checks: ['rbac' => false, 'multitenancy' => false]
		);

		$this->assertFalse($service->received['_rbac']);
		$this->assertFalse($service->received['_multitenancy']);
		$this->assertTrue($service->received['options']->policy->validation);
	}//end testSavePassesExplicitAccessFlags()

	/**
	 * An explicit validation choice reaches the save options as its policy.
	 *
	 * @return void
	 */
	public function testSavePassesAnExplicitValidationChoice(): void {
		$service = new class {
			/** @var array<string,mixed> */
			public array $received = [];

			public function saveObject(...$arguments): string {
				$this->received = $arguments;
				return 'saved';
			}
		};

		(new ObjectSaver())->save(
			objectService: $service,
			object: [],
			target: new SaveTarget(register: 3, schema: 4, uuid: 'u-1'),
			checks: ['validation' => false]
		);

		$this->assertFalse($service->received['options']->policy->validation);
		$this->assertSame('u-1', $service->received['options']->uuid);
		$this->assertArrayNotHasKey('_rbac', $service->received);
		$this->assertArrayNotHasKey('_multitenancy', $service->received);
	}//end testSavePassesAnExplicitValidationChoice()
}//end class
