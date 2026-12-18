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
	 * The write names the object data (`object`), the register id (`register`), the schema id (`schema`)
	 * and optionally the uuid of the object to update (`uuid`, absent or null to create) and three flags
	 * that keep the service default when absent or null: `rbac`, `multitenancy` and `validation`
	 * (whether the object is validated against its schema).
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param array<string,mixed> $write The write: object, register, schema and the optional uuid, rbac, multitenancy and validation.
	 *
	 * @return mixed The saved object as the object service returns it.
	 *
	 * @spec openspec/specs/catalog-ratings/spec.md
	 */
	public function save(object $objectService, array $write): mixed {
		$target = new ObjectFindTarget(register: $write['register'] ?? null, schema: $write['schema'] ?? null);
		$uuid = $write['uuid'] ?? null;
		$arguments = [
			'object'  => $write['object'],
			'options' => new ObjectSaveOptions(target: $target, uuid: $uuid),
		];

		$validation = $write['validation'] ?? null;
		if ($validation !== null) {
			$arguments['options'] = new ObjectSaveOptions(target: $target, uuid: $uuid, policy: new SavePolicy(validation: $validation));
		}

		foreach (['rbac' => '_rbac', 'multitenancy' => '_multitenancy'] as $flag => $argument) {
			if (($write[$flag] ?? null) !== null) {
				$arguments[$argument] = $write[$flag];
			}
		}

		return $objectService->saveObject(...$arguments);
	}//end save()
}//end class
