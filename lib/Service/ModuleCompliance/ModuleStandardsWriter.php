<?php

/**
 * Module standards writer
 *
 * Saves a module's standaardversie UUIDs back to OpenRegister.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\ModuleCompliance
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-module-standards-are-derived-by-the-compliance-subscriber
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\ModuleCompliance;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;

/**
 * Writes the standaardversie UUIDs of a module into its stored object.
 *
 * @category Service
 * @package  OCA\Stackiq\Service\ModuleCompliance
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version  GIT: <git_id>
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-module-standards-are-derived-by-the-compliance-subscriber
 */
class ModuleStandardsWriter {
	/**
	 * Returns the object service, or throws when it is not available
	 *
	 * @var callable
	 */
	private $objectService;

	/**
	 * Constructor for ModuleStandardsWriter
	 *
	 * @param LoggerInterface $logger        The logger the update and its failure are reported to
	 * @param callable        $objectService Returns the object service, or throws when it is not available
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		callable $objectService,
	) {
		$this->objectService = $objectService;
	}//end __construct()

	/**
	 * Save the standaardversie UUIDs on the module, in the module's own register and schema
	 *
	 * @param object $moduleObject         The module object to update
	 * @param array  $standaardversieUuids The standaardversie UUIDs
	 *
	 * @return void
	 *
	 * @throws \Exception When the object service is missing or the save fails; the failure is logged first
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-module-standards-are-derived-by-the-compliance-subscriber
	 */
	public function write(object $moduleObject, array $standaardversieUuids): void {
		$context = ['moduleId' => $moduleObject->getId()];
		try {
			$moduleUuid = $this->save(moduleObject: $moduleObject, standaardversieUuids: $standaardversieUuids);
			$updated    = ['moduleUuid' => $moduleUuid, 'standards' => $standaardversieUuids];
			$this->logger->info('ModuleComplianceService: Updated module standaarden', $context + $updated);
		} catch (\Exception $e) {
			$this->logger->error(
				'ModuleComplianceService: Failed to update module standaarden',
				$context + ['standaardversieUuids' => $standaardversieUuids, 'exception' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]
			);
			throw $e;
		}
	}//end write()

	/**
	 * Save the module's data with the new standards
	 *
	 * @param object $moduleObject         The module object to update
	 * @param array  $standaardversieUuids The standaardversie UUIDs
	 *
	 * @return mixed The UUID stored in the module's data, read before the write
	 */
	private function save(object $moduleObject, array $standaardversieUuids): mixed {
		$objectService = ($this->objectService)();
		$moduleData    = $moduleObject->getObject();

		// Read every value needed BEFORE the write below. Assigning a key
		// narrows the inferred array shape to just that key, after which
		// phpstan reports every other offset as non-existent.
		$moduleUuid = $moduleData['uuid'] ?? null;
		$moduleData['standardVersions'] = $standaardversieUuids;

		$objectService->saveObject(
			object: $moduleData,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $moduleObject->getRegister(), schema: $moduleObject->getSchema()),
				uuid: $moduleObject->getUuid()
			)
		);

		return $moduleUuid;
	}//end save()
}//end class
