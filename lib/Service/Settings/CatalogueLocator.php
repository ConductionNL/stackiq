<?php

/**
 * Catalogue Locator for Stackiq
 *
 * Where the catalogue lives in OpenRegister, moved out of the general
 * settings service: the OpenRegister services, the configured voorzieningen
 * and AMEF registers, and the register and schema id of each object type,
 * cached per request.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-service/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Settings;

use OCP\App\IAppManager;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Locates the catalogue's objects in OpenRegister.
 *
 * Not final, like the other settings handlers in this directory, so the
 * services that depend on it can be tested against a mock.
 *
 * @spec openspec/specs/settings-service/spec.md
 */
class CatalogueLocator implements ObjectTypeLocatorInterface {

	/** @var CatalogueSchemaIds|null The schema id resolver, built on first use. */
	private ?CatalogueSchemaIds $schemaIds = null;

	/** @var OpenRegisterServices|null The OpenRegister service accessors, built on first use. */
	private ?OpenRegisterServices $openRegisterServices = null;

	/** @var CatalogueConfigs|null The register configuration reader, built on first use. */
	private ?CatalogueConfigs $configs = null;

	/** @var CatalogueRegisterIds|null The register id resolver, built on first use. */
	private ?CatalogueRegisterIds $registerIds = null;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $config     The app config holding the register configuration.
	 * @param IAppManager        $appManager Tells whether and which OpenRegister is installed.
	 * @param ContainerInterface $container  Resolves the OpenRegister services and ArchiMateService.
	 * @param LoggerInterface    $logger     The logger.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Checks if OpenRegister is installed and meets version requirements
	 *
	 * @param string|null $minVersion Minimum required version
	 *
	 * @return bool True if OpenRegister is installed and meets version requirements
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function isOpenRegisterInstalled(?string $minVersion = self::MIN_OPENREGISTER_VERSION): bool {
		return $this->openRegister()->isInstalled(minVersion: $minVersion);
	}//end isOpenRegisterInstalled()

	/**
	 * Checks if OpenRegister is enabled
	 *
	 * @return bool True if OpenRegister is enabled
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	public function isOpenRegisterEnabled(): bool {
		return $this->openRegister()->isEnabled();
	}//end isOpenRegisterEnabled()

	/**
	 * Attempts to retrieve the OpenRegister service from the container
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface|null The OpenRegister service if available
	 *
	 * Throws when OpenRegister is not installed (see OpenRegisterServices).
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getObjectService(): ?\OCA\OpenRegister\Contract\ObjectServiceInterface {
		return $this->openRegister()->objectService();
	}//end getObjectService()

	/**
	 * Get the OpenRegister RegisterService.
	 *
	 * @return \OCA\OpenRegister\Service\RegisterService|null The RegisterService instance or null if not available.
	 *
	 * Throws when OpenRegister is not installed (see OpenRegisterServices).
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getRegisterService(): ?\OCA\OpenRegister\Service\RegisterService {
		return $this->openRegister()->registerService();
	}//end getRegisterService()

	/**
	 * Attempts to retrieve the Configuration service from the container
	 *
	 * @return \OCA\OpenRegister\Service\ConfigurationService|null The Configuration service if available
	 *
	 * Throws when OpenRegister is not installed (see OpenRegisterServices).
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getConfigurationService(): ?\OCA\OpenRegister\Service\ConfigurationService {
		return $this->openRegister()->configurationService();
	}//end getConfigurationService()

	/**
	 * Attempts to retrieve the RegisterResolverService from the container.
	 *
	 * Null when OpenRegister is not installed or pre-dates the resolver; callers
	 * then fall back to their existing config path.
	 *
	 * @return \OCA\OpenRegister\Service\RegisterResolverService|null The resolver or null.
	 *
	 * @spec openspec/changes/softwarecatalog-adopt-or-abstractions/tasks.md#phase-2
	 */
	public function getRegisterResolverService(): ?\OCA\OpenRegister\Service\RegisterResolverService {
		return $this->openRegister()->registerResolverService();
	}//end getRegisterResolverService()

	/**
	 * The OpenRegister service accessors, built once per locator.
	 *
	 * @return OpenRegisterServices The accessors.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function openRegister(): OpenRegisterServices {
		return $this->openRegisterServices ??= new OpenRegisterServices(appManager: $this->appManager, container: $this->container);
	}//end openRegister()

	/**
	 * Gets the configured schema ID for a specific object type
	 *
	 * @param string $objectType The object type (organization, contact, gebruiker, contactpersoon)
	 *
	 * @return int|null The schema ID or null if not configured
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getSchemaIdForObjectType(string $objectType): ?int {
		return $this->schemaIds()->forObjectType(objectType: $objectType);
	}//end getSchemaIdForObjectType()

	/**
	 * Whether this instance's organisations moved to the shared projection for good.
	 *
	 * @return bool Whether organisations are retired to the shared projection.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	public function organisationRetired(): bool {
		return $this->schemaIds()->organisationRetired();
	}//end organisationRetired()

	/**
	 * The schema ids of the object types, built once per locator.
	 *
	 * @return CatalogueSchemaIds The schema id resolver.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function schemaIds(): CatalogueSchemaIds {
		return $this->schemaIds ??= new CatalogueSchemaIds(
			locator: $this,
			config: $this->config,
			container: $this->container,
			logger: $this->logger
		);
	}//end schemaIds()


	/**
	 * The app-config key an object type's schema id is stored under.
	 *
	 * Slug and stored key diverged when the slugs were translated, so never
	 * build the key as `$objectType . '_schema'` directly — see LEGACY_SCHEMA_KEY.
	 *
	 * @param string $objectType The object type (schema slug).
	 *
	 * @return string The app-config key.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function voorzieningenSchemaKey(string $objectType): string {
		return (self::LEGACY_SCHEMA_KEY[$objectType] ?? $objectType . '_schema');
	}//end voorzieningenSchemaKey()

	/**
	 * Gets the configured register ID for a specific object type
	 *
	 * @param string $objectType The object type (organization, contact, gebruiker)
	 *
	 * @return int|null The register ID or null if not configured
	 * @spec   openspec/specs/settings-service/spec.md
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	#[Override]
	public function getRegisterIdForObjectType(string $objectType): ?int {
		return $this->registerIds()->forObjectType(objectType: $objectType);
	}//end getRegisterIdForObjectType()

	/**
	 * The register and schema the organisation pages read, once organisations are the shared organisation.
	 *
	 * @return array{register: int, schema: int}|null The ids, or null while organisations are local.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function sharedOrganisationSource(): ?array {
		return $this->registerIds()->sharedOrganisationSource();
	}//end sharedOrganisationSource()

	/**
	 * The register ids of the object types, built once per locator.
	 *
	 * @return CatalogueRegisterIds The register id resolver.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function registerIds(): CatalogueRegisterIds {
		return $this->registerIds ??= new CatalogueRegisterIds(
			locator: $this,
			sharedOrganisation: $this->schemaIds()->sharedOrganisation(),
			container: $this->container,
			logger: $this->logger,
			legacyConfiguredId: fn (string $configKey): ?int => $this->schemaIds()->legacyConfiguredId()->find(configKey: $configKey)
		);
	}//end registerIds()

	/**
	 * Clear cached schema and register IDs
	 *
	 * This method should be called when configuration changes to ensure
	 * cached values don't become stale.
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function clearConfigurationCache(): void {
		$this->logger->debug(
			'SettingsService: Clearing configuration cache',
			[
				'cached_schema_ids' => ($this->schemaIds?->cachedCount() ?? 0),
				'cached_register_ids' => ($this->registerIds?->cachedCount() ?? 0),
			]
		);

		$this->schemaIds?->clear();
		$this->registerIds?->clear();

		$this->logger->info('SettingsService: Configuration cache cleared');
	}//end clearConfigurationCache()

	/**
	 * Gets the configured register ID for the voorzieningen register
	 *
	 * @return int|null The register ID or null if not configured
	 * @spec   openspec/specs/settings-service/spec.md
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function getVoorzieningenRegisterId(): ?int {
		return $this->configs()->voorzieningenRegisterId(
			organizationRegister: fn (): ?int => $this->registerIds()->catalogueRegisterIdFor(objectType: 'organization')
		);
	}//end getVoorzieningenRegisterId()

	/**
	 * Get Voorzieningen configuration as JSON object
	 *
	 * @return array The voorzieningen configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getVoorzieningenConfig(): array {
		return $this->configs()->getVoorzieningenConfig();
	}//end getVoorzieningenConfig()

	/**
	 * Set Voorzieningen configuration as JSON object
	 *
	 * @param array $config The voorzieningen configuration.
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function setVoorzieningenConfig(array $config): void {
		$this->configs()->setVoorzieningenConfig(config: $config);
	}//end setVoorzieningenConfig()

	/**
	 * Gets AMEF configuration using ArchiMateService to avoid code duplication
	 *
	 * @return array The AMEF configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getAmefConfig(): array {
		return $this->configs()->getAmefConfig();
	}//end getAmefConfig()

	/**
	 * Set AMEF configuration as JSON object
	 *
	 * @param array $config The AMEF configuration.
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function setAmefConfig(array $config): void {
		$this->configs()->setAmefConfig(config: $config);
	}//end setAmefConfig()

	/**
	 * The stored register configurations, built once per locator.
	 *
	 * @return CatalogueConfigs The configuration reader and writer.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function configs(): CatalogueConfigs {
		return $this->configs ??= new CatalogueConfigs(
			config: $this->config,
			container: $this->container,
			logger: $this->logger,
			clearCache: fn () => $this->clearConfigurationCache()
		);
	}//end configs()
}//end class
