<?php

/**
 * Standard version collector
 *
 * Classifies the standaardversie reference of each compliance object and
 * collects the standaardversie UUIDs a module should carry.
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

use Psr\Log\LoggerInterface;

/**
 * Classifies standaardversie references on compliance objects.
 *
 * A standaardversie is stored as a string UUID, as an array with a `uuid`
 * key or as an object with a `uuid` property. Every other value is invalid.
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
class StandardVersionCollector {
	/**
	 * Per-shape counters reported after extracting standaardversie UUIDs
	 */
	private const STANDARD_VERSION_TRACKING = [
		'withStandaardversie' => 0,
		'withoutStandaardversie' => 0,
		'stringType' => 0,
		'arrayType' => 0,
		'objectType' => 0,
		'invalidType' => 0,
	];

	/**
	 * Debug message logged for each valid standaardversie shape
	 */
	private const FOUND_STANDARD_VERSION_MESSAGES = [
		'stringType' => 'ModuleComplianceService: Found string standaardversie',
		'arrayType' => 'ModuleComplianceService: Found array standaardversie',
		'objectType' => 'ModuleComplianceService: Found object standaardversie',
	];

	/**
	 * Constructor for StandardVersionCollector
	 *
	 * @param LoggerInterface $logger The logger the found, missing and invalid references are reported to
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Classify every compliance object's standaardversie and tally the shapes
	 *
	 * @param array $complianceObjects Array of compliance objects
	 *
	 * @return array{tracking: array<string, int>, uuids: array<int, string>} The shape tally and the UUIDs found
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-module-standards-are-derived-by-the-compliance-subscriber
	 */
	public function collect(array $complianceObjects): array {
		$collected = ['tracking' => self::STANDARD_VERSION_TRACKING, 'uuids' => []];

		foreach ($complianceObjects as $complianceObject) {
			[$shape, $uuid] = $this->classifyStandardVersion(complianceObject: $complianceObject);
			$collected['tracking'][$shape]++;
			if ($shape !== 'withoutStandaardversie') {
				$collected['tracking']['withStandaardversie']++;
			}

			if ($uuid !== null) {
				$collected['uuids'][] = $uuid;
			}
		}

		return $collected;
	}//end collect()

	/**
	 * Classify one compliance object's standaardversie and log what was found
	 *
	 * @param object $complianceObject The compliance object
	 *
	 * @return array{0: string, 1: string|null} The tracking shape and the UUID, if any
	 */
	private function classifyStandardVersion(object $complianceObject): array {
		$complianceData = $complianceObject->getObject();
		$standardVersion = $complianceData['standardVersion'] ?? null;

		if ($standardVersion === null) {
			$this->logMissingStandardVersion(complianceObject: $complianceObject, complianceData: $complianceData);
			return ['withoutStandaardversie', null];
		}

		$found = $this->standardVersionShape(standardVersion: $standardVersion);
		if ($found[1] === null) {
			$this->logInvalidStandardVersion(complianceObject: $complianceObject, standardVersion: $standardVersion);
			return $found;
		}

		$this->logFoundStandardVersion(complianceObject: $complianceObject, found: $found);
		return $found;
	}//end classifyStandardVersion()

	/**
	 * Log a standaardversie UUID found on a compliance object
	 *
	 * @param object $complianceObject The compliance object
	 * @param array  $found            The tracking shape and the UUID
	 *
	 * @return void
	 */
	private function logFoundStandardVersion(object $complianceObject, array $found): void {
		$this->logger->debug(
			self::FOUND_STANDARD_VERSION_MESSAGES[$found[0]],
			['complianceId' => $complianceObject->getId(), 'standardVersion' => $found[1]]
		);
	}//end logFoundStandardVersion()

	/**
	 * Determine the shape of a standaardversie value: a string UUID, or an array or object with a UUID
	 *
	 * @param mixed $standardVersion The standaardversie value (not null)
	 *
	 * @return array{0: string, 1: string|null} The tracking shape and the UUID, null when invalid
	 */
	private function standardVersionShape(mixed $standardVersion): array {
		if (is_string($standardVersion) === true) {
			return ['stringType', $standardVersion];
		}

		$uuid = $this->nestedStandardVersionUuid(standardVersion: $standardVersion);
		if ($uuid === null) {
			return ['invalidType', null];
		}

		if (is_array($standardVersion) === true) {
			return ['arrayType', $uuid];
		}

		return ['objectType', $uuid];
	}//end standardVersionShape()

	/**
	 * Read the UUID of an array or object reference, such as a standaardversie or a module reference
	 *
	 * @param mixed $standardVersion The reference value
	 *
	 * @return mixed The UUID, or null when the value carries none
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-module-standards-are-derived-by-the-compliance-subscriber
	 */
	public function nestedStandardVersionUuid(mixed $standardVersion): mixed {
		if (is_array($standardVersion) === true && isset($standardVersion['uuid']) === true) {
			return $standardVersion['uuid'];
		}

		if (is_object($standardVersion) === true && isset($standardVersion->uuid) === true) {
			return $standardVersion->uuid;
		}

		return null;
	}//end nestedStandardVersionUuid()

	/**
	 * Log a compliance object that has no standaardversie
	 *
	 * @param object $complianceObject The compliance object
	 * @param array  $complianceData   The compliance object's data
	 *
	 * @return void
	 */
	private function logMissingStandardVersion(object $complianceObject, array $complianceData): void {
		$this->logger->debug(
			'ModuleComplianceService: Compliance object missing standaardversie',
			[
				'complianceId' => $complianceObject->getId(),
				'complianceUuid' => $complianceData['uuid'] ?? 'unknown',
			]
		);
	}//end logMissingStandardVersion()

	/**
	 * Log a standaardversie value of an unsupported type
	 *
	 * @param object $complianceObject The compliance object
	 * @param mixed  $standardVersion  The standaardversie value
	 *
	 * @return void
	 */
	private function logInvalidStandardVersion(object $complianceObject, mixed $standardVersion): void {
		$standardVersionValue = json_encode($standardVersion);
		if (is_scalar($standardVersion) === true) {
			$standardVersionValue = (string) $standardVersion;
		}

		$this->logger->warning(
			'ModuleComplianceService: Invalid standaardversie type',
			[
				'complianceId' => $complianceObject->getId(),
				'type' => gettype($standardVersion),
				'value' => $standardVersionValue,
			]
		);
	}//end logInvalidStandardVersion()
}//end class
