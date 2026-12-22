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
			$this->logger->debug(
				'ModuleRegistrationService: Module has no organisation, skipping',
				[
					'moduleId' => $moduleId,
				]
			);
			return;
		}

		$this->logger->info(
			'ModuleRegistrationService: Processing module for registeredBy',
			[
				'moduleId' => $moduleId,
				'organisationUuid' => $organisationUuid,
			]
		);

		try {
			$orgType = $this->resolveOrganisationType(moduleId: $moduleId, organisationUuid: $organisationUuid);
			if ($orgType === null) {
				return;
			}

			$registeredBy = $this->mapOrgTypeToRegisteredBy(moduleId: $moduleId, orgType: $orgType);
			if ($registeredBy === null) {
				return;
			}

			$this->updateModuleRegisteredBy(parts: ['moduleObject' => $moduleObject, 'registeredBy' => $registeredBy, 'orgType' => $orgType]);
		} catch (\Exception $e) {
			$this->logger->error(
				'ModuleRegistrationService: Failed to set registeredBy',
				[
					'moduleId' => $moduleId,
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
		}//end try
	}//end handleModuleRegistration()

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
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			$this->logger->error('ModuleRegistrationService: ObjectService not available');
			return null;
		}

		$organisationSchemaId = $this->settingsService->getSchemaIdForObjectType('organization');
		$registerId = $this->settingsService->getRegisterIdForObjectType('organization');

		if ($organisationSchemaId === null || $registerId === null) {
			$this->logger->warning(
				'ModuleRegistrationService: Organisatie schema or register not configured',
				[
					'organisatieSchemaId' => $organisationSchemaId,
					'registerId' => $registerId,
				]
			);
			return null;
		}

		try {
			$organisationObject = $objectService->find(
				id: $organisationUuid,
				options: new ObjectFindOptions(register: (int)$registerId, schema: (int)$organisationSchemaId)
			);
		} catch (\Exception $e) {
			$organisationObject = null;
		}

		if ($organisationObject === null) {
			$this->logOrganisationSkip(
				message: 'ModuleRegistrationService: Organisatie not found for organisation UUID',
				moduleId: $moduleId,
				organisationUuid: $organisationUuid
			);
			return null;
		}

		$orgType = $organisationObject->getObject()['type'] ?? null;
		if (empty($orgType) === true) {
			$this->logOrganisationSkip(
				message: 'ModuleRegistrationService: Organisatie has no type, skipping',
				moduleId: $moduleId,
				organisationUuid: $organisationUuid
			);
			return null;
		}

		return (string)$orgType;
	}//end resolveOrganisationType()

	/**
	 * Logs, at debug level, why a module's organisation type was not resolved.
	 *
	 * @param string $message          The log message.
	 * @param mixed  $moduleId         The module identifier.
	 * @param string $organisationUuid The organisation UUID looked up.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function logOrganisationSkip(string $message, $moduleId, string $organisationUuid): void {
		$this->logger->debug(
			$message,
			[
				'moduleId' => $moduleId,
				'organisationUuid' => $organisationUuid,
			]
		);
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
		$currentValue = $moduleData['registeredBy'] ?? null;

		if ($currentValue === $parts['registeredBy']) {
			$this->logger->debug(
				'ModuleRegistrationService: registeredBy already correct',
				[
					'moduleId' => $moduleId,
					'registeredBy' => $parts['registeredBy'],
				]
			);
			return;
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return;
		}

		$moduleData['registeredBy'] = $parts['registeredBy'];

		$objectService->saveObject(
			object: $moduleData,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(
						register: $parts['moduleObject']->getRegister(),
						schema: $parts['moduleObject']->getSchema()
					),
				uuid: $parts['moduleObject']->getUuid()
			),
			_rbac: false,
			_multitenancy: false
		);

		$this->logger->info(
			'ModuleRegistrationService: Set registeredBy on module',
			[
				'moduleId' => $moduleId,
				'orgType' => $parts['orgType'],
				'registeredBy' => $parts['registeredBy'],
			]
		);
	}//end updateModuleRegisteredBy()

	/**
	 * Get the object service from the DI container.
	 *
	 * @return ObjectServiceInterface|null The object service or null if not available
	 */
	private function getObjectService(): ?ObjectServiceInterface {
		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Exception $e) {
			$this->logger->error(
				'ModuleRegistrationService: Failed to get ObjectService',
				[
					'exception' => $e->getMessage(),
				]
			);
			return null;
		}
	}//end getObjectService()
}//end class
