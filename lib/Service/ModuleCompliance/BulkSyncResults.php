<?php

/**
 * Bulk sync results
 *
 * The counters, errors, samples and module list a bulk sync of module
 * standards reports.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\ModuleCompliance
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-an-admin-updates-the-standards-of-every-application-in-one-action
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\ModuleCompliance;

/**
 * Collects what a bulk sync of module standards did, module by module.
 *
 * @category Service
 * @package  OCA\Stackiq\Service\ModuleCompliance
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version  GIT: <git_id>
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-an-admin-updates-the-standards-of-every-application-in-one-action
 */
class BulkSyncResults {
	/**
	 * The most samples kept per sample list
	 */
	private const SAMPLE_LIMIT = 5;

	/**
	 * The results, in the shape the bulk sync returns
	 *
	 * @var array<string, mixed>
	 */
	private array $results = [
		'totalProcessed' => 0,
		'complianceMissingModule' => 0,
		'complianceMissingStandaardversie' => 0,
		'modulesFound' => 0,
		'modulesNotFound' => 0,
		'modulesWithNoStandards' => 0,
		'modulesAlreadyUpToDate' => 0,
		'modulesUpdated' => 0,
		'standardsAdded' => 0,
		'errors' => [],
		'samples' => [
			'complianceWithStandaardversie' => [],
			'complianceWithoutStandaardversie' => [],
			'modulesUpdated' => [],
			'modulesSkipped' => [],
		],
		// Full list of all processed modules.
		'modules' => [],
	];

	/**
	 * The results as the bulk sync returns them
	 *
	 * @return array<string, mixed> The counters, errors, samples and module list
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-an-admin-updates-the-standards-of-every-application-in-one-action
	 */
	public function toArray(): array {
		return $this->results;
	}//end toArray()

	/**
	 * Set a counter to a value
	 *
	 * @param string $counter The counter, such as totalProcessed or modulesFound
	 * @param int    $value   The value
	 *
	 * @return void
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-an-admin-updates-the-standards-of-every-application-in-one-action
	 */
	public function setCount(string $counter, int $value): void {
		$this->results[$counter] = $value;
	}//end setCount()

	/**
	 * Record an error message
	 *
	 * @param string $message The message
	 *
	 * @return void
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-an-admin-updates-the-standards-of-every-application-in-one-action
	 */
	public function addError(string $message): void {
		$this->results['errors'][] = $message;
	}//end addError()

	/**
	 * Record a compliance object without a module reference
	 *
	 * @param mixed $complianceId The compliance object's id
	 *
	 * @return void
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-an-admin-updates-the-standards-of-every-application-in-one-action
	 */
	public function complianceMissingModule(mixed $complianceId): void {
		$this->results['complianceMissingModule']++;
		$this->addError(message: 'Compliance object has no module reference: ' . $complianceId);
	}//end complianceMissingModule()

	/**
	 * Add one compliance object to the with or without standaardversie samples
	 *
	 * @param object $complianceObject The compliance object
	 *
	 * @return void
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-an-admin-updates-the-standards-of-every-application-in-one-action
	 */
	public function sampleComplianceObject(object $complianceObject): void {
		$complianceData  = $complianceObject->getObject();
		$standardVersion = $complianceData['standardVersion'] ?? null;
		$sample          = [
			'id'     => $complianceObject->getId(),
			'uuid'   => $complianceData['uuid'] ?? 'unknown',
			'module' => $complianceData['module'] ?? null,
		];

		if ($standardVersion === null) {
			$this->results['samples']['complianceWithoutStandaardversie'][] = $sample;
			return;
		}

		$sample['standardVersion'] = $standardVersion;
		$this->results['samples']['complianceWithStandaardversie'][] = $sample;
	}//end sampleComplianceObject()

	/**
	 * Record a module that a compliance object references but that does not exist
	 *
	 * @param array{uuid: string|int, complianceCount: int} $module The module UUID and the number of compliance objects referencing it
	 *
	 * @return void
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-an-admin-updates-the-standards-of-every-application-in-one-action
	 */
	public function moduleNotFound(array $module): void {
		$this->results['modulesNotFound']++;
		$this->addError(message: 'Module not found for UUID: ' . $module['uuid']);
		$this->addModule(
			module: $module + ['name' => 'Not Found', 'standards' => [[], []]],
			outcome: ['error', 'Module not found in database', 0]
		);
	}//end moduleNotFound()

	/**
	 * Record a module whose compliance objects carry no standaardversie
	 *
	 * @param array $module The module's uuid, name and compliance count
	 *
	 * @return void
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-an-admin-updates-the-standards-of-every-application-in-one-action
	 */
	public function moduleWithoutStandards(array $module): void {
		$this->results['modulesWithNoStandards']++;
		$this->results['complianceMissingStandaardversie'] += $module['complianceCount'];
		$this->addModule(module: ['standards' => [[], []]] + $module, outcome: ['skipped', 'No standaardversie found', 0]);
		$this->addSample(
			list: 'modulesSkipped',
			sample: $this->moduleSample(module: $module) + [
				'reason'          => 'No standaardversie found in ' . $module['complianceCount'] . ' compliance object(s)',
				'complianceCount' => $module['complianceCount'],
			]
		);
	}//end moduleWithoutStandards()

	/**
	 * Record a module whose standards were updated
	 *
	 * @param array $module The module's uuid, name, compliance count and standards (its current and new standaardversie UUIDs)
	 *
	 * @return void
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-an-admin-updates-the-standards-of-every-application-in-one-action
	 */
	public function moduleUpdated(array $module): void {
		[$currentStandards, $newStandards] = $module['standards'];
		$this->results['modulesUpdated']++;
		$this->results['standardsAdded'] += count($newStandards);
		$this->addModule(module: $module, outcome: ['updated', 'Standards updated', count($newStandards)]);
		$this->addSample(
			list: 'modulesUpdated',
			sample: $this->moduleSample(module: $module) + [
				'oldStandaarden'  => $currentStandards,
				'newStandaarden'  => $newStandards,
				'complianceCount' => $module['complianceCount'],
			]
		);
	}//end moduleUpdated()

	/**
	 * Record a module whose standards already match its compliance objects
	 *
	 * @param array $module The module's uuid, name, compliance count and standards (its current and extracted standaardversie UUIDs)
	 *
	 * @return void
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-an-admin-updates-the-standards-of-every-application-in-one-action
	 */
	public function moduleUpToDate(array $module): void {
		[$currentStandards, $extractedStandards] = $module['standards'];
		$this->results['modulesAlreadyUpToDate']++;
		$this->addModule(module: $module, outcome: ['up-to-date', 'Already up-to-date', count($currentStandards)]);
		$this->addSample(
			list: 'modulesSkipped',
			sample: $this->moduleSample(module: $module) + [
				'reason'               => 'Already up-to-date',
				'currentStandaarden'   => $currentStandards,
				'extractedStandaarden' => $extractedStandards,
				'complianceCount'      => $module['complianceCount'],
			]
		);
	}//end moduleUpToDate()

	/**
	 * Add a module to the full module list
	 *
	 * @param array                    $module  The module's uuid, name, compliance count and standards (current and new)
	 * @param array{string,string,int} $outcome The status, the reason and the standards count
	 *
	 * @return void
	 */
	private function addModule(array $module, array $outcome): void {
		$this->results['modules'][] = [
			'uuid'               => $module['uuid'],
			'name'               => $module['name'],
			'status'             => $outcome[0],
			'reason'             => $outcome[1],
			'complianceCount'    => $module['complianceCount'],
			'currentStandaarden' => $module['standards'][0],
			'newStandaarden'     => $module['standards'][1],
			'standardsCount'     => $outcome[2],
		];
	}//end addModule()

	/**
	 * Add a sample to a sample list, up to the sample limit
	 *
	 * @param string $list   The sample list, modulesUpdated or modulesSkipped
	 * @param array  $sample The sample
	 *
	 * @return void
	 */
	private function addSample(string $list, array $sample): void {
		if (count($this->results['samples'][$list]) < self::SAMPLE_LIMIT) {
			$this->results['samples'][$list][] = $sample;
		}
	}//end addSample()

	/**
	 * The uuid and name a module sample starts with
	 *
	 * @param array $module The module's uuid and name
	 *
	 * @return array{uuid: mixed, name: mixed} The sample's first two entries
	 */
	private function moduleSample(array $module): array {
		return ['uuid' => $module['uuid'], 'name' => $module['name']];
	}//end moduleSample()
}//end class
