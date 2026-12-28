<?php

/**
 * Object Saver.
 *
 * Saves one object into a register/schema through OpenRegister's object
 * service, so callers need not build the find target and save options
 * themselves.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/catalog-ratings/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;

/**
 * Saves an object into a register/schema, creating it or updating the given uuid.
 *
 * @spec openspec/specs/catalog-ratings/spec.md
 */
final class ObjectSaver {
	/**
	 * Save an object into a register/schema.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param array<string,mixed> $object The object data.
	 * @param SaveTarget $target The register, schema and uuid (null to create) to save into.
	 * @param array{rbac?: bool, multitenancy?: bool, validation?: bool} $checks The checks to set; one left out keeps the service default.
	 *
	 * @return mixed The saved object as the object service returns it.
	 *
	 * @spec openspec/specs/catalog-ratings/spec.md
	 */
	public function save(
		object $objectService,
		array $object,
		SaveTarget $target,
		array $checks=[],
	): mixed {
		$find      = new ObjectFindTarget(register: $target->register, schema: $target->schema);
		$arguments = [
			'object'  => $object,
			'options' => new ObjectSaveOptions(target: $find, uuid: $target->uuid),
		];

		if (isset($checks['validation']) === true) {
			$arguments['options'] = new ObjectSaveOptions(target: $find, uuid: $target->uuid, policy: new SavePolicy(validation: $checks['validation']));
		}

		if (isset($checks['rbac']) === true) {
			$arguments['_rbac'] = $checks['rbac'];
		}

		if (isset($checks['multitenancy']) === true) {
			$arguments['_multitenancy'] = $checks['multitenancy'];
		}

		return $objectService->saveObject(...$arguments);
	}//end save()

	/**
	 * The target to save into, so a caller does not need to know the value's class.
	 *
	 * @param array{register: int|string|null, schema: int|string|null, uuid?: string|null} $place The register and schema
	 *                                                                                           ids or slugs, and the uuid to
	 *                                                                                           update (null or absent to create).
	 *
	 * @return SaveTarget The target.
	 *
	 * @spec openspec/specs/catalog-ratings/spec.md
	 */
	public function target(array $place): SaveTarget {
		return new SaveTarget(register: $place['register'], schema: $place['schema'], uuid: ($place['uuid'] ?? null));
	}//end target()
}//end class
