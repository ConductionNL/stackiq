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
	 * @param int|string|null $register The register id.
	 * @param int|string|null $schema The schema id.
	 * @param string|null $uuid The uuid of the object to update, null to create.
	 * @param bool|null $rbac Whether RBAC applies; null keeps the service default.
	 * @param bool|null $multitenancy Whether multitenancy applies; null keeps the service default.
	 * @param bool|null $validation Whether the object is validated against its schema; null keeps the service default.
	 *
	 * @return mixed The saved object as the object service returns it.
	 *
	 * @spec openspec/specs/catalog-ratings/spec.md
	 */
	public function save(
		object $objectService,
		array $object,
		int|string|null $register,
		int|string|null $schema,
		?string $uuid=null,
		?bool $rbac=null,
		?bool $multitenancy=null,
		?bool $validation=null,
	): mixed {
		$target = new ObjectFindTarget(register: $register, schema: $schema);
		$arguments = [
			'object'  => $object,
			'options' => new ObjectSaveOptions(target: $target, uuid: $uuid),
		];

		if ($validation !== null) {
			$arguments['options'] = new ObjectSaveOptions(target: $target, uuid: $uuid, policy: new SavePolicy(validation: $validation));
		}

		if ($rbac !== null) {
			$arguments['_rbac'] = $rbac;
		}

		if ($multitenancy !== null) {
			$arguments['_multitenancy'] = $multitenancy;
		}

		return $objectService->saveObject(...$arguments);
	}//end save()
}//end class
