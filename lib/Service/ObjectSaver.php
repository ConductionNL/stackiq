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
	 * @param SaveChecks|null $checks Which checks apply; null keeps every service default.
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
		?SaveChecks $checks=null,
	): mixed {
		$checks ??= new SaveChecks();
		$target = new ObjectFindTarget(register: $register, schema: $schema);
		$arguments = [
			'object'  => $object,
			'options' => new ObjectSaveOptions(target: $target, uuid: $uuid),
		];

		if ($checks->validation !== null) {
			$arguments['options'] = new ObjectSaveOptions(target: $target, uuid: $uuid, policy: new SavePolicy(validation: $checks->validation));
		}

		if ($checks->rbac !== null) {
			$arguments['_rbac'] = $checks->rbac;
		}

		if ($checks->multitenancy !== null) {
			$arguments['_multitenancy'] = $checks->multitenancy;
		}

		return $objectService->saveObject(...$arguments);
	}//end save()
}//end class
