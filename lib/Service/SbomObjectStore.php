<?php

/**
 * The OpenRegister reads and writes of the SBOM import.
 *
 * Finding a moduleVersie or module, saving a batch of sbomComponents and
 * recording the import's provenance on the moduleVersie, each with the
 * options the import has always used. Kept apart from SbomImportService so
 * the import's flow does not also carry every OpenRegister value type.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/sbom-import/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use DateTime;
use Exception;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * OpenRegister access of the SBOM import.
 *
 * @spec openspec/specs/sbom-import/spec.md
 */
final class SbomObjectStore {

	/**
	 * The OpenRegister ObjectService from the DI container, or null when it is not available.
	 *
	 * @param ContainerInterface $container The DI container.
	 * @param LoggerInterface    $logger    Logs a failed lookup.
	 *
	 * @return ObjectServiceInterface|null
	 *
	 * @spec openspec/specs/sbom-import/spec.md
	 */
	public function objectServiceFrom(ContainerInterface $container, LoggerInterface $logger): ?ObjectServiceInterface {
		try {
			// Ask for the CONTRACT (ADR-084); the app's composition root aliases
			// it onto OpenRegister's concrete service.
			return $container->get(ObjectServiceInterface::class);
		} catch (Exception $e) {
			$logger->error(
				'SbomImportService: Failed to get ObjectService',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end objectServiceFrom()

	/**
	 * Find one object in a register and schema.
	 *
	 * @param ObjectServiceInterface $objectService The OR object service.
	 * @param string                 $id            The object's uuid.
	 * @param int                    $register      The register id.
	 * @param int                    $schema        The schema id.
	 * @param bool                   $asCaller      True to apply the caller's RBAC and multitenancy, false to read as the system.
	 *
	 * @return object|null The object, or null when it does not exist.
	 *
	 * @spec openspec/specs/sbom-import/spec.md
	 * @spec exclude Deliberate seam: it keeps the import's find options and RBAC flags in one place, so SbomImportService carries no OpenRegister value types.
	 */
	public function find(ObjectServiceInterface $objectService, string $id, int $register, int $schema, bool $asCaller): ?object {
		return $objectService->find(
			id: $id,
			options: new ObjectFindOptions(register: $register, schema: $schema),
			_rbac: $asCaller,
			_multitenancy: $asCaller
		);
	}//end find()

	/**
	 * Create one batch of objects as the system.
	 *
	 * @param ObjectServiceInterface           $objectService The OR object service.
	 * @param list<array<string, mixed>>       $objects       The objects.
	 * @param array{register: int, schema: int} $target       The register and schema ids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/sbom-import/spec.md
	 */
	public function saveBatch(ObjectServiceInterface $objectService, array $objects, array $target): void {
		$objectService->saveObjects(
			objects: $objects,
			options: new BulkSaveOptions(defaults: new BulkBatchDefaults(register: $target['register'], schema: $target['schema'])),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveBatch()

	/**
	 * Record import provenance on the `moduleVersie` — PUT-semantic OR save,
	 * so the FULL current object data is carried forward and only the three
	 * provenance fields are changed (an omitted field would otherwise be
	 * nulled by `saveObject()`).
	 *
	 * @param ObjectServiceInterface $objectService The OR object service.
	 * @param array                  $target        `register` (the voorzieningen register id) and `schema`
	 *                                              (the moduleVersie schema id).
	 * @param object                 $moduleVersion The current moduleVersie entity.
	 * @param array                  $file          `format` (the import format) and `fileName` (the uploaded
	 *                                              file's original name).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/sbom-import/spec.md#requirement-moduleversie-records-sbom-import-provenance
	 */
	public function recordProvenance(
		ObjectServiceInterface $objectService,
		array $target,
		object $moduleVersion,
		array $file,
	): void {
		$data = $moduleVersion->getObject();
		$data['sbomLastImportedAt'] = (new DateTime())->format(DateTime::ATOM);
		$data['sbomFormat'] = $file['format'];
		$data['sbomFileName'] = $file['fileName'];

		$objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']),
				uuid: $moduleVersion->getUuid()
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end recordProvenance()
}//end class
