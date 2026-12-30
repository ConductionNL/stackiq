<?php

/**
 * Module Registration Service.
 *
 * Service for auto-setting registeredBy on module objects
 * based on the owning organisation's type.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Kernel\Contracts\ModuleRegistrationServiceInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for auto-setting registeredBy on module objects
 * based on the owning organisation's type.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 */
class ModuleRegistrationService implements ModuleRegistrationServiceInterface {
	/**
	 * Mapping from organisatie.type to module.registeredBy.
	 */
	private const TYPE_MAP = [
		'Municipality' => 'Municipality',
		'Supplier' => 'Supplier',
		'Collaboration' => 'Collaboration',
		'Community' => 'Community',
	];

	/**
	 * Constructor for ModuleRegistrationService.
	 *
	 * @param ContainerInterface $container The DI container
	 * @param RegisterConfigReaderInterface $settingsService The settings service
	 * @param LoggerInterface $logger The logger instance
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a module create/update event: look up the owning organisatie's type
	 * and set registeredBy accordingly.
	 *
	 * @param object $moduleObject The module object to process
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	#[Override]
	public function handleModuleRegistration(object $moduleObject): void {
		$moduleId = $moduleObject->getId();
		$organisationUuid = $moduleObject->getOrganisation();

		if (empty($organisationUuid) === true) {
			$this->logger->debug('ModuleRegistrationService: Module has no organisation, skipping', ['moduleId' => $moduleId]);
			return;
		}

		$context = ['moduleId' => $moduleId, 'organisationUuid' => $organisationUuid];
		$this->logger->info('ModuleRegistrationService: Processing module for registeredBy', $context);

		try {
			$this->applyRegisteredBy(moduleObject: $moduleObject, organisationUuid: $organisationUuid);
		} catch (\Exception $e) {
			$this->logFailure(moduleId: $moduleId, error: $e);
		}
	}//end handleModuleRegistration()

	/**
	 * Log that setting registeredBy failed, with where it failed.
	 *
	 * @param mixed      $moduleId The module id.
	 * @param \Exception $error    What went wrong.
	 *
	 * @return void
	 */
	private function logFailure($moduleId, \Exception $error): void {
		$failure = ['moduleId' => $moduleId, 'exception' => $error->getMessage(), 'file' => $error->getFile(), 'line' => $error->getLine()];
		$this->logger->error('ModuleRegistrationService: Failed to set registeredBy', $failure);
	}//end logFailure()

	/**
	 * Resolve the module's organisation type, map it to registeredBy and save it on the module when it differs.
	 *
	 * @param object $moduleObject     The module ObjectEntity.
	 * @param string $organisationUuid The organisation that owns the module.
	 *
	 * @return void
	 */
	private function applyRegisteredBy(object $moduleObject, string $organisationUuid): void {
		$moduleId = $moduleObject->getId();
		$orgType = $this->resolveOrganisationType(moduleId: $moduleId, organisationUuid: $organisationUuid);
		if ($orgType === null) {
			return;
		}

		$registeredBy = $this->mapOrgTypeToRegisteredBy(moduleId: $moduleId, orgType: $orgType);
		if ($registeredBy === null) {
			return;
		}

		$this->updateModuleRegisteredBy(parts: ['moduleObject' => $moduleObject, 'registeredBy' => $registeredBy, 'orgType' => $orgType]);
	}//end applyRegisteredBy()

	/**
	 * Resolve the organisation type for the given organisation UUID.
	 *
	 * Returns null when any prerequisite is missing (object service unavailable,
	 * register/schema unconfigured, organisatie not found, or organisatie has
	 * no type) — all of which represent legitimate skip-paths, logged at the
	 * appropriate level.
	 *
	 * @param mixed $moduleId The module identifier (for logging)
	 * @param string $organisationUuid The organisation UUID to look up
	 *
	 * The organisation is read from the register its schema lives in: the
	 * catalogue register while organisations are local, the register serving
	 * OpenRegister's shared organisation once they resolve to it.
	 *
	 * @return string|null The organisation type, or null when not resolvable
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function resolveOrganisationType($moduleId, string $organisationUuid): ?string {
		$lookup = $this->organisationLookup();
		if ($lookup === null) {
			return null;
		}

		$context = ['moduleId' => $moduleId, 'organisationUuid' => $organisationUuid];
		$organisationObject = $this->findOrganisation(lookup: $lookup, organisationUuid: $organisationUuid);
		if ($organisationObject === null) {
			$this->logOrganisationSkip(message: 'ModuleRegistrationService: Organisatie not found for organisation UUID', context: $context);
			return null;
		}

		return $this->typeOf(organisationObject: $organisationObject, context: $context);
	}//end resolveOrganisationType()

	/**
	 * The organisation's type, or null (logged) when it has none.
	 *
	 * @param object               $organisationObject The organisation ObjectEntity.
	 * @param array<string, mixed> $context            The module id and organisation uuid, for the log.
	 *
	 * @return string|null
	 */
	private function typeOf(object $organisationObject, array $context): ?string {
		$orgType = $organisationObject->getObject()['type'] ?? null;
		if (empty($orgType) === true) {
			$this->logOrganisationSkip(message: 'ModuleRegistrationService: Organisatie has no type, skipping', context: $context);
			return null;
		}

		return (string)$orgType;
	}//end typeOf()

	/**
	 * The object service with the organisation register and schema, or null (logged) when one of them is missing.
	 *
	 * @return array{0: ObjectServiceInterface, 1: int, 2: int}|null The service, the register id and the schema id.
	 */
	private function organisationLookup(): ?array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			$this->logger->error('ModuleRegistrationService: ObjectService not available');
			return null;
		}

		$organisationSchemaId = $this->settingsService->getSchemaIdForObjectType('organization');
		$registerId = $this->settingsService->getRegisterIdForObjectType('organization');
		if ($organisationSchemaId === null || $registerId === null) {
			$config = ['organisatieSchemaId' => $organisationSchemaId, 'registerId' => $registerId];
			$this->logger->warning('ModuleRegistrationService: Organisatie schema or register not configured', $config);
			return null;
		}

		return [$objectService, (int)$registerId, (int)$organisationSchemaId];
	}//end organisationLookup()

	/**
	 * The organisation object, or null when it cannot be found.
	 *
	 * @param array{0: ObjectServiceInterface, 1: int, 2: int} $lookup           The service, the register id and the schema id.
	 * @param string                                           $organisationUuid The organisation uuid.
	 *
	 * @return object|null
	 */
	private function findOrganisation(array $lookup, string $organisationUuid): ?object {
		[$objectService, $registerId, $schemaId] = $lookup;
		try {
			return $objectService->find(id: $organisationUuid, options: new ObjectFindOptions(register: $registerId, schema: $schemaId));
		} catch (\Exception) {
			return null;
		}
	}//end findOrganisation()

	/**
	 * Log at debug level why a module's organisation is skipped.
	 *
	 * @param string               $message The log message.
	 * @param array<string, mixed> $context The module id and organisation uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function logOrganisationSkip(string $message, array $context): void {
		$this->logger->debug($message, $context);
	}//end logOrganisationSkip()

	/**
	 * Map an organisation type to the registeredBy enum value.
	 *
	 * @param mixed $moduleId The module identifier (for logging)
	 * @param string $orgType The organisation type
	 *
	 * @return string|null The registeredBy value, or null when unknown
	 */
	private function mapOrgTypeToRegisteredBy($moduleId, string $orgType): ?string {
		$registeredBy = self::TYPE_MAP[$orgType] ?? null;

		if ($registeredBy === null) {
			$this->logger->warning(
				'ModuleRegistrationService: Unknown org type, cannot map registeredBy',
				[
					'moduleId' => $moduleId,
					'orgType' => $orgType,
				]
			);
			return null;
		}

		return $registeredBy;
	}//end mapOrgTypeToRegisteredBy()

	/**
	 * Persist registeredBy on the module object if not already correct.
	 *
	 * @param array $parts Keyed by moduleObject, registeredBy, orgType: The module entity to update; The resolved registeredBy value;
	 *                     The originating organisation type.
	 *
	 * @return void
	 */
	private function updateModuleRegisteredBy(array $parts): void {
		$moduleId = $parts['moduleObject']->getId();
		$moduleData = $parts['moduleObject']->getObject();

		if (($moduleData['registeredBy'] ?? null) === $parts['registeredBy']) {
			$current = ['moduleId' => $moduleId, 'registeredBy' => $parts['registeredBy']];
			$this->logger->debug('ModuleRegistrationService: registeredBy already correct', $current);
			return;
		}

		$moduleData['registeredBy'] = $parts['registeredBy'];
		if ($this->saveModule(moduleObject: $parts['moduleObject'], moduleData: $moduleData) === false) {
			return;
		}

		$saved = ['moduleId' => $moduleId, 'orgType' => $parts['orgType'], 'registeredBy' => $parts['registeredBy']];
		$this->logger->info('ModuleRegistrationService: Set registeredBy on module', $saved);
	}//end updateModuleRegisteredBy()

	/**
	 * Save the module's data back onto the module, without RBAC or multitenancy (a system write).
	 *
	 * @param object               $moduleObject The module ObjectEntity.
	 * @param array<string, mixed> $moduleData   The module's data to save.
	 *
	 * @return bool False when the object service is not available, so nothing was saved.
	 */
	private function saveModule(object $moduleObject, array $moduleData): bool {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return false;
		}

		$target = new ObjectFindTarget(register: $moduleObject->getRegister(), schema: $moduleObject->getSchema());
		$objectService->saveObject(
			object: $moduleData,
			options: new ObjectSaveOptions(target: $target, uuid: $moduleObject->getUuid()),
			_rbac: false,
			_multitenancy: false
		);
		return true;
	}//end saveModule()

	/**
	 * Get the object service from the DI container.
	 *
	 * @return ObjectServiceInterface|null The object service or null if not available
	 */
	private function getObjectService(): ?ObjectServiceInterface {
		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Exception $e) {
			$this->logger->error('ModuleRegistrationService: Failed to get ObjectService', ['exception' => $e->getMessage()]);
			return null;
		}
	}//end getObjectService()
}//end class
