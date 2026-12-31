<?php

/**
 * Module Compliance Service
 *
 * This file contains the service class for handling module compliance logic
 * in the Stackiq application.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Kernel\Contracts\ModuleComplianceServiceInterface;
use OCA\Stackiq\Service\ModuleCompliance\BulkSyncResults;
use OCA\Stackiq\Service\ModuleCompliance\ModuleStandardsWriter;
use OCA\Stackiq\Service\ModuleCompliance\StandardVersionCollector;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for handling module compliance logic.
 *
 * This service handles the automatic synchronization of module 'standards'
 * property based on linked compliance objects and their standaardversie references.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version  GIT: <git_id>
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.LongVariable)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * @SuppressWarnings(PHPMD.MissingImport)
 * @SuppressWarnings(PHPMD.UnusedLocalVariable)
 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
 * @SuppressWarnings(PHPMD.Superglobals)
 * @SuppressWarnings(PHPMD.CamelCaseVariableName)
 * @SuppressWarnings(PHPMD.CamelCaseParameterName)
 */
class ModuleComplianceService implements ModuleComplianceServiceInterface {
	/**
	 * Classifies the standaardversie of each compliance object
	 *
	 * @var StandardVersionCollector
	 */
	private readonly StandardVersionCollector $standardVersions;

	/**
	 * Saves a module's standaardversie UUIDs
	 *
	 * @var ModuleStandardsWriter
	 */
	private readonly ModuleStandardsWriter $standardsWriter;

	/**
	 * Constructor for ModuleComplianceService
	 *
	 * @param ContainerInterface $container The container interface
	 * @param RegisterConfigReaderInterface $settingsService The settings service
	 * @param LoggerInterface $logger The logger instance
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
		$this->standardVersions = new StandardVersionCollector(logger: $logger);
		$this->standardsWriter  = new ModuleStandardsWriter(
			logger: $logger,
			objectService: fn (): ObjectServiceInterface => $this->requireObjectService()
		);
	}//end __construct()

	/**
	 * Handle module compliance update
	 *
	 * @param object $moduleObject The module object that was updated
	 *
	 * @return void
	 *
	 * @throws \Exception If the update fails
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 * @spec openspec/specs/module-compliance-assessment/spec.md
	 */
	#[Override]
	public function handleModuleComplianceUpdate(object $moduleObject): void {
		$startTime = microtime(true);
		$moduleId = $moduleObject->getId();

		$context = ['moduleId' => $moduleId, 'timestamp' => date('Y-m-d H:i:s')];
		$this->logger->info('ModuleComplianceService: Starting module compliance update handling', $context);

		try {
			$this->requireObjectService();
			if ($this->syncModule(moduleObject: $moduleObject) === true) {
				$this->logUpdateCompleted(moduleObject: $moduleObject, startTime: $startTime);
			}
		} catch (\Exception $e) {
			$this->logUpdateFailed(moduleId: $moduleId, error: [$e->getMessage(), $e->getFile(), $e->getLine(), $e->getTraceAsString()]);
			throw $e;
		}
	}//end handleModuleComplianceUpdate()

	/**
	 * Compute the module's desired standards and apply them when they changed
	 *
	 * @param object $moduleObject The module entity
	 *
	 * @return bool False when the module has no UUID and nothing was synced
	 */
	private function syncModule(object $moduleObject): bool {
		$moduleId = $moduleObject->getId();
		$moduleUuid = $moduleObject->getUuid();
		if ($moduleUuid === null) {
			$this->logger->warning('ModuleComplianceService: Module object has no UUID', ['moduleId' => $moduleId]);
			return false;
		}

		$this->logger->debug('ModuleComplianceService: Processing module', ['moduleId' => $moduleId, 'moduleUuid' => $moduleUuid]);
		$this->syncStandards(parts: [
			'moduleObject'     => $moduleObject,
			'moduleId'         => (string)$moduleId,
			'moduleUuid'       => $moduleUuid,
		]);
		return true;
	}//end syncModule()

	/**
	 * Log that a module compliance update finished, with its duration
	 *
	 * @param object $moduleObject The module entity
	 * @param float  $startTime    The microtime the update started at
	 *
	 * @return void
	 */
	private function logUpdateCompleted(object $moduleObject, float $startTime): void {
		$this->logger->info(
			'ModuleComplianceService: Completed module compliance update handling',
			[
				'moduleId'        => $moduleObject->getId(),
				'moduleUuid'      => $moduleObject->getUuid(),
				'executionTimeMs' => round((microtime(true) - $startTime) * 1000.0, 2),
				'timestamp'       => date('Y-m-d H:i:s'),
			]
		);
	}//end logUpdateCompleted()

	/**
	 * Log that a module compliance update failed
	 *
	 * @param mixed                     $moduleId The module's internal id
	 * @param array{string,string,int,string} $error    The exception's message, file, line and trace
	 *
	 * @return void
	 */
	private function logUpdateFailed(mixed $moduleId, array $error): void {
		$this->logger->error(
			'ModuleComplianceService: Failed to handle module compliance update',
			['moduleId' => $moduleId, 'exception' => $error[0], 'file' => $error[1], 'line' => $error[2], 'trace' => $error[3]]
		);
	}//end logUpdateFailed()

	/**
	 * Normalise the module's stored standaardVersies value to an array.
	 *
	 * Extracted from `handleModuleComplianceUpdate()` per
	 * `openspec/changes/method-decomposition/tasks.md` task 8.2.
	 *
	 * @param mixed $rawStandards The raw stored value (array or otherwise).
	 *
	 * @return array<int,string> A normalised array of standaardversie UUIDs.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-8-2
	 */
	private function normaliseCurrentStandards(mixed $rawStandards): array {
		if (is_array($rawStandards) === false) {
			return [];
		}

		return $rawStandards;
	}//end normaliseCurrentStandaarden()

	/**
	 * Resolve the desired standaarden for a module and apply if changed.
	 *
	 * Extracted from `handleModuleComplianceUpdate()` per
	 * `openspec/changes/method-decomposition/tasks.md` task 8.2: composes
	 * the fetch / extract / diff / persist pipeline into one named step.
	 *
	 * @param array $parts Keyed by moduleObject, moduleId, moduleUuid: The module entity; The internal id, for
	 *                     logging; The module UUID, drives the query.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-8-2
	 */
	private function syncStandards(array $parts): void {
		$currentStandards = $this->normaliseCurrentStandards(rawStandards: $parts['moduleObject']->getObject()['standardVersions'] ?? []);
		$complianceObjects = $this->getComplianceObjectsForModule(moduleUuid: $parts['moduleUuid']);
		$ids = ['moduleId' => $parts['moduleId'], 'moduleUuid' => $parts['moduleUuid']];
		$this->logger->debug('ModuleComplianceService: Found compliance objects', $ids + ['complianceCount' => count($complianceObjects)]);

		$standaardversieUuids = $this->extractStandaardversieUuids(complianceObjects: $complianceObjects);
		if ($this->arraysAreDifferent(array1: $currentStandards, array2: $standaardversieUuids) === false) {
			$this->logger->debug('ModuleComplianceService: Standaarden are already up to date', $ids);
			return;
		}

		$parts['currentStandards'] = $currentStandards;
		$this->applyStandards(parts: $parts, standaardversieUuids: $standaardversieUuids);
	}//end syncStandards()

	/**
	 * Write the module's new standards and log the change
	 *
	 * @param array $parts                Keyed by moduleObject, moduleId, moduleUuid, currentStandards
	 * @param array $standaardversieUuids The standaardversie UUIDs the module should carry
	 *
	 * @return void
	 */
	private function applyStandards(array $parts, array $standaardversieUuids): void {
		$ids = ['moduleId' => $parts['moduleId'], 'moduleUuid' => $parts['moduleUuid']];
		$this->logger->info(
			'ModuleComplianceService: Standaarden differ, updating module',
			$ids + ['oldStandaarden' => $parts['currentStandards'], 'newStandaarden' => $standaardversieUuids]
		);

		$this->updateModuleStandards(moduleObject: $parts['moduleObject'], standaardversieUuids: $standaardversieUuids);

		$this->logger->info(
			'ModuleComplianceService: Successfully updated module standaarden',
			$ids + ['standards' => $standaardversieUuids]
		);
	}//end applyStandards()

	/**
	 * Get compliance objects linked to a module
	 *
	 * @param string $moduleUuid The module UUID
	 *
	 * @return array Array of compliance objects
	 *
	 * @throws \Exception If retrieval fails
	 */
	private function getComplianceObjectsForModule(string $moduleUuid): array {
		try {
			$target = $this->complianceSearchTarget(moduleUuid: $moduleUuid);
			if ($target === null) {
				return [];
			}

			return $this->searchComplianceObjects(moduleUuid: $moduleUuid, target: $target);
		} catch (\Exception $e) {
			$context = ['moduleUuid' => $moduleUuid, 'exception' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()];
			$this->logger->error('ModuleComplianceService: Failed to get compliance objects for module', $context);
			throw $e;
		}
	}//end getComplianceObjectsForModule()

	/**
	 * Resolve the compliance schema and the voorzieningen register to search in
	 *
	 * @param string $moduleUuid The module UUID, for logging
	 *
	 * @return array{schema: int|string, register: int|string}|null The ids, or null when either is not configured
	 */
	private function complianceSearchTarget(string $moduleUuid): ?array {
		$complianceSchemaId = $this->settingsService->getSchemaIdForObjectType('compliancy');
		if ($complianceSchemaId === null) {
			$this->logger->warning('ModuleComplianceService: Compliance schema not configured', ['moduleUuid' => $moduleUuid]);
			return null;
		}

		$registerId = $this->settingsService->getVoorzieningenConfig()['register'] ?? null;
		if ($registerId === null) {
			$this->logger->warning('ModuleComplianceService: Voorzieningen register not configured', ['moduleUuid' => $moduleUuid]);
			return null;
		}

		return ['schema' => $complianceSchemaId, 'register' => $registerId];
	}//end complianceSearchTarget()

	/**
	 * Search the compliance objects of one module
	 *
	 * @param string $moduleUuid The module UUID the compliance objects point at
	 * @param array  $target     The schema and register ids
	 *
	 * @return array The compliance objects found
	 *
	 * @throws \RuntimeException When the object service is not available
	 */
	private function searchComplianceObjects(string $moduleUuid, array $target): array {
		$objectService = $this->requireObjectService();

		$query = [
			'@self'  => ['schema' => (int)$target['schema'], 'register' => (int)$target['register']],
			'module' => $moduleUuid,
			'_limit' => 500,
		];
		$complianceObjects = $objectService->searchObjects($query);

		$this->logger->debug(
			'ModuleComplianceService: Retrieved compliance objects',
			['moduleUuid' => $moduleUuid, 'complianceSchemaId' => $target['schema'], 'count' => count($complianceObjects)]
		);

		return $complianceObjects;
	}//end searchComplianceObjects()

	/**
	 * Extract standaardversie UUIDs from compliance objects
	 *
	 * @param array $complianceObjects Array of compliance objects
	 *
	 * @return array Array of standaardversie UUIDs
	 */
	private function extractStandaardversieUuids(array $complianceObjects): array {
		$collected = $this->standardVersions->collect(complianceObjects: $complianceObjects);

		// Remove duplicates and empty values.
		$standaardversieUuids = array_unique(array_filter($collected['uuids']));

		$this->logger->info(
			'ModuleComplianceService: Extracted standaardversie UUIDs',
			[
				'complianceCount' => count($complianceObjects),
				'tracking' => $collected['tracking'],
				'uniqueStandaardversieUuids' => count($standaardversieUuids),
				'standaardversieUuids' => $standaardversieUuids,
			]
		);

		return $standaardversieUuids;
	}//end extractStandaardversieUuids()

	/**
	 * Check if two arrays are different (ignoring order)
	 *
	 * @param array $array1 First array
	 * @param array $array2 Second array
	 *
	 * @return bool True if arrays are different
	 */
	private function arraysAreDifferent(array $array1, array $array2): bool {
		// Sort both arrays to ignore order.
		sort($array1);
		sort($array2);

		return $array1 !== $array2;
	}//end arraysAreDifferent()

	/**
	 * Update module standaarden property
	 *
	 * @param object $moduleObject The module object to update
	 * @param array $standaardversieUuids Array of standaardversie UUIDs
	 *
	 * @return void
	 *
	 * @throws \Exception If update fails
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md
	 */
	protected function updateModuleStandards(object $moduleObject, array $standaardversieUuids): void {
		$this->standardsWriter->write(moduleObject: $moduleObject, standaardversieUuids: $standaardversieUuids);
	}//end updateModuleStandards()

	/**
	 * Perform bulk sync of module standards from all compliance objects
	 *
	 * @return array Results of the bulk sync operation
	 *
	 * @throws \Exception If the bulk sync fails
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	#[Override]
	public function bulkSyncModuleStandards(): array {
		$startTime = microtime(true);
		$this->logger->info('ModuleComplianceService: Starting bulk sync of module standards');
		$results = new BulkSyncResults();

		try {
			$this->runBulkSync(results: $results);
			$context = ['results' => $results->toArray(), 'executionTimeMs' => round((microtime(true) - $startTime) * 1000.0, 2)];
			$this->logger->info('ModuleComplianceService: Completed bulk sync of module standards', $context);
			return $results->toArray();
		} catch (\Exception $e) {
			$this->logger->error('ModuleComplianceService: Bulk sync failed', ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
			throw $e;
		}
	}//end bulkSyncModuleStandards()

	/**
	 * Group every compliance object by module and sync each module's standards
	 *
	 * @param BulkSyncResults $results The bulk sync results, updated in place
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When a schema, the register or the object service is missing
	 */
	private function runBulkSync(BulkSyncResults $results): void {
		$target            = $this->bulkSyncTarget();
		$complianceObjects = $this->findAllComplianceObjects(target: $target);
		$this->logger->info('ModuleComplianceService: Found compliance objects for bulk sync', ['count' => count($complianceObjects)]);
		$results->setCount(counter: 'totalProcessed', value: count($complianceObjects));

		$complianceByModule = $this->groupComplianceByModule(complianceObjects: $complianceObjects, results: $results);
		$results->setCount(counter: 'modulesFound', value: count($complianceByModule));

		foreach ($complianceByModule as $moduleUuid => $moduleComplianceObjects) {
			$this->syncModuleInBulk(
				job: ['moduleUuid' => $moduleUuid, 'complianceObjects' => $moduleComplianceObjects, 'target' => $target],
				results: $results
			);
		}
	}//end runBulkSync()

	/**
	 * Every compliance object of the configured register and schema, for a bulk sync.
	 *
	 * Both schema and register are required. Bulk sync structurally needs "all
	 * matching", bounded at a documented safe ceiling rather than left unbounded.
	 *
	 * @param array<string,mixed> $target The object service and the register and compliance schema ids.
	 *
	 * @return array The compliance objects.
	 */
	private function findAllComplianceObjects(array $target): array {
		$query = [
			'@self' => [
				'schema' => (int)$target['complianceSchemaId'],
				'register' => (int)$target['registerId'],
			],
			'_limit' => 1000,
		];

		return $target['objectService']->searchObjects($query);
	}//end findAllComplianceObjects()

	/**
	 * The schemas, register and object service a bulk sync works on
	 *
	 * @return array{complianceSchemaId: int, registerId: mixed, moduleSchemaId: int, objectService: ObjectServiceInterface}
	 *
	 * @throws \RuntimeException When a schema, the register or the object service is missing
	 */
	private function bulkSyncTarget(): array {
		$complianceSchemaId = $this->settingsService->getSchemaIdForObjectType('compliancy');
		if ($complianceSchemaId === null) {
			throw new \RuntimeException('Compliance schema not configured');
		}

		$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
		$registerId = $voorzieningenConfig['register'] ?? null;
		if ($registerId === null) {
			throw new \RuntimeException('Voorzieningen register not configured');
		}

		$moduleSchemaId = $this->settingsService->getSchemaIdForObjectType('module');
		if ($moduleSchemaId === null) {
			throw new \RuntimeException('Module schema not configured');
		}

		$objectService = $this->requireObjectService();

		return [
			'complianceSchemaId' => $complianceSchemaId,
			'registerId' => $registerId,
			'moduleSchemaId' => $moduleSchemaId,
			'objectService' => $objectService,
		];
	}//end bulkSyncTarget()

	/**
	 * Group compliance objects by the UUID of the module they reference
	 *
	 * Samples the first five compliance objects and records the ones without a
	 * usable module reference in the results.
	 *
	 * @param array           $complianceObjects The compliance objects
	 * @param BulkSyncResults $results           The bulk sync results, updated in place
	 *
	 * @return array<string, array> The compliance objects per module UUID
	 */
	private function groupComplianceByModule(array $complianceObjects, BulkSyncResults $results): array {
		$complianceByModule = [];
		foreach (array_values($complianceObjects) as $index => $complianceObject) {
			// Track compliance objects with/without standaardversie (first 5 samples).
			if ($index < 5) {
				$results->sampleComplianceObject(complianceObject: $complianceObject);
			}

			$moduleUuid = $this->moduleReference(complianceObject: $complianceObject, results: $results);
			if ($moduleUuid !== null) {
				$complianceByModule[$moduleUuid][] = $complianceObject;
			}
		}

		return $complianceByModule;
	}//end groupComplianceByModule()

	/**
	 * The UUID of the module a compliance object references, as a string or inside an array or object
	 *
	 * @param object          $complianceObject The compliance object
	 * @param BulkSyncResults $results          The bulk sync results, which record a missing or invalid reference
	 *
	 * @return mixed The module UUID, or null when the reference is missing or invalid
	 */
	private function moduleReference(object $complianceObject, BulkSyncResults $results): mixed {
		$moduleUuid = $complianceObject->getObject()['module'] ?? null;
		if ($moduleUuid === null) {
			$results->complianceMissingModule(complianceId: $complianceObject->getId());
			return null;
		}

		if (is_string($moduleUuid) === false) {
			$moduleUuid = $this->standardVersions->nestedStandardVersionUuid(standardVersion: $moduleUuid);
		}

		if ($moduleUuid === null) {
			$results->addError(message: 'Invalid module reference in compliance object: ' . $complianceObject->getId());
		}

		return $moduleUuid;
	}//end moduleReference()

	/**
	 * Sync the standards of one module in a bulk sync and record the outcome
	 *
	 * A failure is recorded as an error and logged; it does not stop the bulk sync.
	 *
	 * The job holds `moduleUuid` (the module UUID), `complianceObjects` (the module's compliance
	 * objects) and `target` (the schemas, register and object service of the bulk sync).
	 *
	 * @param array{moduleUuid: string|int, complianceObjects: array, target: array} $job     The module to sync
	 * @param BulkSyncResults                                                        $results The bulk sync results, updated in place
	 *
	 * @return void
	 */
	private function syncModuleInBulk(array $job, BulkSyncResults $results): void {
		try {
			// Register and schema are both needed for the magic table lookup.
			$options      = new ObjectFindOptions(register: (int)$job['target']['registerId'], schema: (int)$job['target']['moduleSchemaId']);
			$moduleObject = $job['target']['objectService']->find(id: $job['moduleUuid'], options: $options);
			if ($moduleObject === null) {
				$results->moduleNotFound(module: ['uuid' => $job['moduleUuid'], 'complianceCount' => count($job['complianceObjects'])]);
				return;
			}

			$this->syncFoundModule(job: $job + ['moduleObject' => $moduleObject], results: $results);
		} catch (\Exception $e) {
			$results->addError(message: 'Failed to process module ' . $job['moduleUuid'] . ': ' . $e->getMessage());
			$context = ['moduleUuid' => $job['moduleUuid'], 'exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()];
			$this->logger->error('ModuleComplianceService: Error processing module in bulk sync', $context);
		}
	}//end syncModuleInBulk()

	/**
	 * Sync the standards of a module that exists and record the outcome
	 *
	 * @param array           $job     The module to sync, with its `moduleObject`
	 * @param BulkSyncResults $results The bulk sync results, updated in place
	 *
	 * @return void
	 */
	private function syncFoundModule(array $job, BulkSyncResults $results): void {
		$module = $this->bulkModule(job: $job);
		if ($module['standards'][1] === []) {
			$results->moduleWithoutStandards(module: $module);
			return;
		}

		if ($this->arraysAreDifferent(array1: $module['standards'][0], array2: $module['standards'][1]) === false) {
			$results->moduleUpToDate(module: $module);
			return;
		}

		$this->updateModuleStandards(moduleObject: $job['moduleObject'], standaardversieUuids: $module['standards'][1]);
		$results->moduleUpdated(module: $module);
		$context = ['moduleUuid' => $module['uuid'], 'moduleName' => $module['name'], 'standards' => $module['standards'][1]];
		$this->logger->info('ModuleComplianceService: Updated module in bulk sync', $context + ['count' => count($module['standards'][1])]);
	}//end syncFoundModule()

	/**
	 * The uuid, name, compliance count and standards (current and extracted) of a module in a bulk sync
	 *
	 * @param array $job The module to sync, with its `moduleObject`
	 *
	 * @return array{uuid: mixed, name: mixed, complianceCount: int, standards: array{0: array, 1: array}} The module
	 */
	private function bulkModule(array $job): array {
		$moduleData = $job['moduleObject']->getObject();
		$extracted  = $this->extractStandaardversieUuids(complianceObjects: $job['complianceObjects']);
		return [
			'uuid'            => $job['moduleUuid'],
			'name'            => $moduleData['name'] ?? $moduleData['title'] ?? 'Unknown',
			'complianceCount' => count($job['complianceObjects']),
			'standards'       => [$this->normaliseCurrentStandards(rawStandards: $moduleData['standardVersions'] ?? []), $extracted],
		];
	}//end bulkModule()

	/**
	 * Get the object service
	 *
	 * @return ObjectServiceInterface|null The object service or null if not available
	 */
	private function getObjectService(): ?ObjectServiceInterface {
		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Exception $e) {
			$this->logger->error('ModuleComplianceService: Failed to get ObjectService', ['exception' => $e->getMessage()]);
			return null;
		}
	}//end getObjectService()

	/**
	 * Get the object service, or fail when it is not available
	 *
	 * @return ObjectServiceInterface The object service
	 *
	 * @throws \RuntimeException When the object service is not available
	 */
	private function requireObjectService(): ObjectServiceInterface {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			throw new \RuntimeException('ObjectService not available');
		}

		return $objectService;
	}//end requireObjectService()
}//end class
