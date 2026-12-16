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

use OCA\OpenRegister\Service\ConfigLookup;
use OCA\Stackiq\Kernel\AppIdentity;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * Locates the catalogue's objects in OpenRegister.
 *
 * Not final, like the other settings handlers in this directory, so the
 * services that depend on it can be tested against a mock.
 *
 * @spec openspec/specs/settings-service/spec.md
 */
class CatalogueLocator implements ObjectTypeLocatorInterface {

	/**
	 * The unique identifier for the OpenRegister application
	 *
	 * @var string The ID of the OpenRegister app
	 */
	private const OPENREGISTER_APP_ID = 'openregister';

	/**
	 * The register OpenRegister serves the shared organisation projection from.
	 */
	private const SHARED_ORGANISATION_REGISTER = 'directory';


	/**
	 * Object type => key in the AMEF JSON config holding its schema id.
	 *
	 * Note relation vs relationship. Property definitions are root-level AMEF
	 * objects. The 'property' mapping was removed: properties are never
	 * root-level AMEF objects, only nested within other elements.
	 *
	 * @var array<string, string>
	 */
	private const AMEF_SCHEMA_KEYS = [
		'model' => 'model_schema',
		'element' => 'element_schema',
		'relationship' => 'relation_schema',
		'view' => 'view_schema',
		'property_definition' => 'property_definition_schema',
		'organization' => 'organization_schema',
	];

	/**
	 * Object type => key in the voorzieningen config holding its schema id.
	 *
	 * Every catalog object type stored in the voorzieningen register must
	 * be mapped here, or getSchemaIdForObjectType() returns null for it
	 * even though its `<type>_schema` id is present in the config — which
	 * silently killed the ratings feature (`beoordeeling` was unmapped, so
	 * ReviewService/ReviewAggregateService read "not configured" forever).
	 * The object type on the LEFT is the schema slug and moves with it.
	 * The config KEY on the right is a stored app-config key and does NOT:
	 * renaming it is a data migration across roughly forty sites in this
	 * class alone, including differently-prefixed families
	 * (`voorzieningen_contactpersoon_schema`) and compound keys
	 * (`koppeling_gebruik_schema`). Renaming a subset would resolve some
	 * types and silently leave others reporting "not configured", which is
	 * how the ratings feature died once already. Tracked as its own change.
	 *
	 * @var array<string, string>
	 */
	private const VOORZIENINGEN_SCHEMA_KEYS = [
		'module' => 'module_schema',
		'compliancy' => 'compliancy_schema',
		'moduleVersion' => 'moduleVersie_schema',
		'sbomComponent' => 'sbomComponent_schema',
		'software-review' => 'beoordeeling_schema',
		'catalogService' => 'dienst_schema',
		'usage' => 'gebruik_schema',
		'catalogContract' => 'contract_schema',
		'connection' => 'koppeling_schema',
		'suite' => 'suite_schema',
		'vulnerability' => 'kwetsbaarheid_schema',
		'sector' => 'sector_schema',
		// Planned maintenance on a product (lifecycle-maintenance-and-supplier-roadmap).
		'maintenanceWindow' => 'maintenanceWindow_schema',
		// Owner confirmation rounds (landscape-owner-attestation).
		'attestationRound' => 'attestationRound_schema',
		'attestationRequest' => 'attestationRequest_schema',
	];

	/**
	 * Cache for schema IDs by object type to avoid repeated database queries
	 *
	 * @var array<string, int|null>
	 */
	private array $schemaIdCache = [];

	/**
	 * Cache for register IDs by object type to avoid repeated database queries
	 *
	 * @var array<string, int|null>
	 */
	private array $registerIdCache = [];

	/** @var SharedOrganisationSchema|null The shared organisation helper, built on first use. */
	private ?SharedOrganisationSchema $sharedOrganisation = null;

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
		if ($this->appManager->isInstalled(appId: self::OPENREGISTER_APP_ID) === false) {
			return false;
		}

		if ($minVersion === null) {
			return true;
		}

		$currentVersion = $this->appManager->getAppVersion(self::OPENREGISTER_APP_ID);
		return version_compare($currentVersion, $minVersion, '>=');
	}//end isOpenRegisterInstalled()

	/**
	 * Checks if OpenRegister is enabled
	 *
	 * @return bool True if OpenRegister is enabled
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	public function isOpenRegisterEnabled(): bool {
		return $this->appManager->isEnabledForUser(self::OPENREGISTER_APP_ID);
	}//end isOpenRegisterEnabled()

	/**
	 * Attempts to retrieve the OpenRegister service from the container
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface|null The OpenRegister service if available
	 *
	 * @throws \RuntimeException If the service is not available
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getObjectService(): ?\OCA\OpenRegister\Contract\ObjectServiceInterface {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		}

		throw new RuntimeException('OpenRegister service is not available.');
	}//end getObjectService()

	/**
	 * Get the OpenRegister RegisterService.
	 *
	 * @return \OCA\OpenRegister\Service\RegisterService|null The RegisterService instance or null if not available.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getRegisterService(): ?\OCA\OpenRegister\Service\RegisterService {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			return $this->container->get('OCA\OpenRegister\Service\RegisterService');
		}

		throw new RuntimeException('OpenRegister RegisterService is not available.');
	}//end getRegisterService()

	/**
	 * Attempts to retrieve the Configuration service from the container
	 *
	 * @return \OCA\OpenRegister\Service\ConfigurationService|null The Configuration service if available
	 *
	 * @throws \RuntimeException If the service is not available
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getConfigurationService(): ?\OCA\OpenRegister\Service\ConfigurationService {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			return $this->container->get('OCA\OpenRegister\Service\ConfigurationService');
		}

		throw new RuntimeException('Configuration service is not available.');
	}//end getConfigurationService()

	/**
	 * Attempts to retrieve the RegisterResolverService from the container.
	 *
	 * The resolver centralises `<context>_register` / `<context>_schema` / `<context>_property`
	 * config-key reads so per-install admin overrides (and request-scoped caching + tenant
	 * awareness) behave identically across consumer apps. Returns `null` when OpenRegister
	 * is not installed, or when the OR version pre-dates the resolver class (graceful
	 * fallback — callers must consult their existing `getValueString` path in that case).
	 *
	 * @return \OCA\OpenRegister\Service\RegisterResolverService|null The resolver or null.
	 *
	 * @spec openspec/changes/softwarecatalog-adopt-or-abstractions/tasks.md#phase-2
	 */
	public function getRegisterResolverService(): ?\OCA\OpenRegister\Service\RegisterResolverService {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === false) {
			return null;
		}

		if (class_exists('\OCA\OpenRegister\Service\RegisterResolverService') === false) {
			// OR is installed but pre-dates the resolver (shipped on OR development 2026-06-12,
			// commit 50a6a0afc). Caller falls back to the legacy IAppConfig path.
			return null;
		}

		try {
			return $this->container->get('OCA\OpenRegister\Service\RegisterResolverService');
		} catch (\Throwable $e) {
			// Container resolution may fail in test contexts where OR services are not wired.
			return null;
		}
	}//end getRegisterResolverService()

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
		// Check cache first for performance optimization.
		if (array_key_exists($objectType, $this->schemaIdCache) === true) {
			$cachedValue = $this->schemaIdCache[$objectType];
			$this->logger->debug(
				'SettingsService: Schema ID retrieved from cache',
				[
					'objectType' => $objectType,
					'cachedValue' => $cachedValue,
					'fromCache' => true,
				]
			);
			return $cachedValue;
		}

		$startTime = microtime(true);

		$voorzieningenConfig = $this->getVoorzieningenConfig();

		$this->logger->debug(
			'SettingsService: Starting schema ID lookup (cache miss)',
			[
				'objectType' => $objectType,
				'timestamp' => date('Y-m-d H:i:s'),
			]
		);

		// First try register-specific configuration: the AMEF JSON config.
		$result = $this->amefJsonSchemaId(objectType: $objectType);

		if ($result === null) {
			$result = $this->voorzieningenSchemaId(objectType: $objectType, voorzieningenConfig: $voorzieningenConfig);
		}

		if ($result === null) {
			$result = $this->typeSchemaId(objectType: $objectType, voorzieningenConfig: $voorzieningenConfig);
		}

		// Fall back to generic configuration for backward compatibility (see legacyConfiguredId).
		if ($result === null) {
			$result = $this->legacyConfiguredId(configKey: "{$objectType}_schema");
		}

		if ($objectType === 'organization') {
			$result = $this->sharedOrganisation()->resolve(configured: $result);
		}

		// Cache the result (even if null) to avoid repeated lookups.
		$this->schemaIdCache[$objectType] = $result;

		$this->logSchemaLookup(objectType: $objectType, result: $result, startTime: $startTime);

		return $result;
	}//end getSchemaIdForObjectType()

	/**
	 * Whether this instance's organisations moved to the shared projection for good.
	 *
	 * @return bool Whether organisations are retired to the shared projection.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	public function organisationRetired(): bool {
		$amefSchemaId = $this->amefJsonSchemaId(objectType: 'organization');
		return $this->sharedOrganisation()->retired(amefSchemaId: $amefSchemaId, voorzieningenConfig: $this->getVoorzieningenConfig());
	}//end organisationRetired()

	/**
	 * The shared organisation projection and the retirement of the local schema.
	 *
	 * @return SharedOrganisationSchema The helper, built once per locator.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-the-organisation-is-openregisters-req-sso-101
	 */
	private function sharedOrganisation(): SharedOrganisationSchema {
		return $this->sharedOrganisation ??= new SharedOrganisationSchema(
			locator: $this,
			config: $this->config,
			container: $this->container,
			logger: $this->logger
		);
	}//end sharedOrganisation()

	/**
	 * The schema id a type-specific voorzieningen key names (organisations fall back to the projection).
	 *
	 * @param string               $objectType          The object type.
	 * @param array<string, mixed> $voorzieningenConfig The voorzieningen config.
	 *
	 * @return int|null The schema id.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function typeSchemaId(string $objectType, array $voorzieningenConfig): ?int {
		if ($objectType === 'organization') {
			return $this->sharedOrganisation()->configuredOrShared(voorzieningenConfig: $voorzieningenConfig);
		}

		if ($objectType === 'contactPerson' && empty($voorzieningenConfig['contactpersoon_schema']) === false) {
			return (int)$voorzieningenConfig['contactpersoon_schema'];
		}

		return null;
	}//end typeSchemaId()

	/**
	 * The schema id the AMEF JSON config holds for an object type, or null.
	 *
	 * @param string $objectType The object type.
	 *
	 * @return int|null The schema id, or null when the AMEF config has none.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function amefJsonSchemaId(string $objectType): ?int {
		$amefConfig = $this->config->getValueString(AppIdentity::APP_ID, 'amef_config', '{}');
		if (empty($amefConfig) === true || $amefConfig === '{}') {
			return null;
		}

		$decodedAmefConfig = json_decode($amefConfig, true);
		if (is_array($decodedAmefConfig) === false) {
			return null;
		}

		$amefKey = self::AMEF_SCHEMA_KEYS[$objectType] ?? null;
		if (isset($decodedAmefConfig[$amefKey]) === false) {
			return null;
		}

		$schemaId = $decodedAmefConfig[$amefKey];
		if (empty($schemaId) === true) {
			return null;
		}

		$result = (int)$schemaId;
		$this->logger->debug(
			'SettingsService: Found schema ID in AMEF JSON config',
			[
				'objectType' => $objectType,
				'amefKey' => $amefKey,
				'schemaId' => $result,
			]
		);

		return $result;
	}//end amefJsonSchemaId()

	/**
	 * The schema id the voorzieningen config holds for a catalog object type, or null.
	 *
	 * Only object types in VOORZIENINGEN_SCHEMA_KEYS are read here.
	 *
	 * @param string               $objectType          The object type.
	 * @param array<string, mixed> $voorzieningenConfig The voorzieningen config.
	 *
	 * @return int|null The schema id, or null when the type is unmapped or its key is absent or empty.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function voorzieningenSchemaId(string $objectType, array $voorzieningenConfig): ?int {
		if (isset(self::VOORZIENINGEN_SCHEMA_KEYS[$objectType]) === false) {
			return null;
		}

		$voorzieningenKey = self::VOORZIENINGEN_SCHEMA_KEYS[$objectType];
		if (empty($voorzieningenConfig[$voorzieningenKey]) === true) {
			return null;
		}

		return (int)$voorzieningenConfig[$voorzieningenKey];
	}//end voorzieningenSchemaId()

	/**
	 * The id stored under a generic `<type>_schema` / `<type>_register` key, or null.
	 *
	 * Prefers the OR RegisterResolverService when available so per-install admin
	 * overrides go through the same resolution pipeline used by every other
	 * Conduction app (request-scoped caching + tenant-aware). Falls back to the
	 * bare IAppConfig read when OR is absent, the resolver pre-dates W21-B, or
	 * it answers nothing.
	 *
	 * @param string $configKey The app-config key.
	 *
	 * @return int|null The id, or null when the key is empty or absent.
	 * @spec   openspec/changes/softwarecatalog-adopt-or-abstractions/tasks.md#phase-2
	 */
	private function legacyConfiguredId(string $configKey): ?int {
		$resolver = $this->getRegisterResolverService();
		$configuredId = '';

		if ($resolver !== null) {
			try {
				$configuredId = $resolver->lookupId(
					lookup: new ConfigLookup(
						appId: AppIdentity::APP_ID,
						configKey: $configKey,
						default: '',
					)
				);
			} catch (\Throwable $e) {
				// MissingConfigException or transient resolver failure — fall through to legacy read.
				$configuredId = '';
			}
		}

		if ($configuredId === '') {
			$configuredId = $this->config->getValueString(AppIdentity::APP_ID, $configKey, '');
		}

		if (empty($configuredId) === false) {
			return (int)$configuredId;
		}

		return null;
	}//end legacyConfiguredId()

	/**
	 * Log the outcome of an uncached schema id lookup.
	 *
	 * @param string   $objectType The object type.
	 * @param int|null $result     The schema id found, or null.
	 * @param float    $startTime  When the lookup started (microtime).
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function logSchemaLookup(string $objectType, ?int $result, float $startTime): void {
		$lookupTime = round((microtime(true) - $startTime) * 1000.0, 2);

		if ($result !== null) {
			$this->logger->info(
				'SettingsService: Found schema ID and cached result',
				[
					'objectType' => $objectType,
					'schemaId' => $result,
					'lookupTime' => (string) $lookupTime . 'ms',
					'fromCache' => false,
				]
			);
			return;
		}

		$this->logger->debug(
			'SettingsService: No schema ID found, cached null result',
			[
				'objectType' => $objectType,
				'lookupTime' => (string) $lookupTime . 'ms',
				'fromCache' => false,
			]
		);
	}//end logSchemaLookup()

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
		// Check cache first for performance optimization.
		if (array_key_exists($objectType, $this->registerIdCache) === true) {
			$cachedValue = $this->registerIdCache[$objectType];
			$this->logger->debug(
				'SettingsService: Register ID retrieved from cache',
				[
					'objectType' => $objectType,
					'cachedValue' => $cachedValue,
					'fromCache' => true,
				]
			);
			return $cachedValue;
		}

		$result = $this->sharedOrganisationRegisterIdFor(objectType: $objectType);
		if ($result === null) {
			$result = $this->catalogueRegisterIdFor(objectType: $objectType);
		}

		// Cache the result (even if null) to avoid repeated lookups.
		$this->registerIdCache[$objectType] = $result;

		$this->logger->debug(
			'SettingsService: Register ID looked up and cached',
			[
				'objectType' => $objectType,
				'result' => $result,
				'fromCache' => false,
			]
		);

		return $result;
	}//end getRegisterIdForObjectType()

	/**
	 * The register serving the shared organisation projection, for an organisation on it; null otherwise.
	 *
	 * The register follows the schema. When the organisation lookup resolves to
	 * OpenRegister's shared projection, the organisation lives in the register
	 * that serves the projection, not in this app's: pairing this app's register
	 * with the projection's schema finds nothing, so every reader of an
	 * organisation (its type for the role groups, Access review) came back empty.
	 *
	 * @param string $objectType The object type.
	 *
	 * @return int|null The register id, or null for any other type or a local organisation schema.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function sharedOrganisationRegisterIdFor(string $objectType): ?int {
		if ($objectType !== 'organization') {
			return null;
		}

		return $this->sharedOrganisationRegisterId();
	}//end sharedOrganisationRegisterIdFor()

	/**
	 * The catalogue register an object type is configured in, or null.
	 *
	 * The AMEF register for organisations when AMEF also names the organisation
	 * schema, then the voorzieningen register, then the legacy per-type key.
	 * Register and schema must come from the same config: an install writes the
	 * AMEF register with an empty organization_schema, so the schema falls back to
	 * the voorzieningen one, and pairing it with the AMEF register found no
	 * organisation at all (merge answered source-not-found). This is the register this app's own catalogue
	 * objects live in, whatever the organisation schema resolves to: the
	 * voorzieningen register falls back to it, and must never land on the
	 * register that serves the shared organisation projection.
	 *
	 * @param string $objectType The object type.
	 *
	 * @return int|null The register id, or null when none is configured.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function catalogueRegisterIdFor(string $objectType): ?int {
		$amefConfig = [];
		if ($objectType === 'organization') {
			$amefConfig = $this->getAmefConfig();
		}

		if (empty($amefConfig['register']) === false && empty($amefConfig['organization_schema']) === false) {
			return (int)$amefConfig['register'];
		}

		// Then the voorzieningen register, then the legacy per-object-type key (see legacyConfiguredId).
		return ($this->voorzieningenRegisterId(objectType: $objectType) ?? $this->legacyConfiguredId(configKey: "{$objectType}_register"));
	}//end catalogueRegisterIdFor()

	/**
	 * The register and schema the organisation pages read, once organisations are the shared organisation.
	 *
	 * @return array{register: int, schema: int}|null The ids, or null while organisations are local.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function sharedOrganisationSource(): ?array {
		$registerId = $this->sharedOrganisationRegisterId();
		$schemaId   = $this->getSchemaIdForObjectType(objectType: 'organization');
		if ($registerId === null || $schemaId === null) {
			return null;
		}

		return ['register' => $registerId, 'schema' => $schemaId];
	}//end sharedOrganisationSource()

	/**
	 * The register serving OpenRegister's shared organisation projection, when organisations resolve to it.
	 *
	 * @return int|null The register id, or null when the organisation schema is a local one or the register cannot be resolved.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function sharedOrganisationRegisterId(): ?int {
		$sharedSchemaId = $this->sharedOrganisation()->schemaId();
		if ($sharedSchemaId === null || $this->getSchemaIdForObjectType(objectType: 'organization') !== $sharedSchemaId) {
			return null;
		}

		try {
			$registerMapper = $this->container->get('OCA\\OpenRegister\\Db\\RegisterMapper');
			$register = $registerMapper->find(self::SHARED_ORGANISATION_REGISTER);
		} catch (\Throwable $e) {
			$this->logger->debug(
				'SettingsService: the shared organisation register is unavailable',
				['error' => $e->getMessage()]
			);
			return null;
		}

		return (int)$register->getId();
	}//end sharedOrganisationRegisterId()

	/**
	 * The voorzieningen register id for a catalog object type, or null.
	 *
	 * All catalog schemas (organisatie, contactpersoon, module, gebruik, contract,
	 * koppeling, beoordeeling, suite, kwetsbaarheid, sector, …) live in the one
	 * voorzieningen register, but this lookup previously mapped it only for
	 * organisatie/contactpersoon — so a caller resolving e.g. `beoordeeling`
	 * got null and the feature read as "not configured" (ratings submit,
	 * aggregate and moderation were all dead this way). Mirror the schema-side
	 * key map: any type with a `<type>_schema` in the voorzieningen config
	 * belongs to the voorzieningen register.
	 *
	 * @param string $objectType The object type.
	 *
	 * @return int|null The register id, or null when the type is not a catalog type or no register is set.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function voorzieningenRegisterId(string $objectType): ?int {
		$voorzieningenConfig = $this->getVoorzieningenConfig();
		$isVoorzieningenType = in_array($objectType, ['organization', 'contactPerson', 'contact'], true);
		if ($isVoorzieningenType === false) {
			$isVoorzieningenType = isset($voorzieningenConfig[$this->voorzieningenSchemaKey(objectType: $objectType)]);
		}

		if ($isVoorzieningenType === false) {
			return null;
		}

		if (isset($voorzieningenConfig['register']) === true && empty($voorzieningenConfig['register']) === false) {
			return (int)$voorzieningenConfig['register'];
		}

		return null;
	}//end voorzieningenRegisterId()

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
				'cached_schema_ids' => count($this->schemaIdCache),
				'cached_register_ids' => count($this->registerIdCache),
			]
		);

		$this->schemaIdCache = [];
		$this->registerIdCache = [];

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
		$startTime = microtime(true);

		$this->logger->debug(
			'SettingsService: Starting voorzieningen register ID lookup',
			[
				'timestamp' => date('Y-m-d H:i:s'),
			]
		);

		// Try voorzieningen-specific configuration first, then contactpersoon as fallback.
		foreach (['organisatie', 'contactpersoon'] as $kind) {
			$result = $this->voorzieningenConfiguredRegister(kind: $kind, startTime: $startTime);
			if ($result !== null) {
				return $result;
			}
		}

		// Fall back to organization register for backward compatibility.
		$this->logger->debug(
			'SettingsService: Checking organization register for backward compatibility',
			[
				'configKey' => 'organization_register',
			]
		);

		// The catalogue register, never the one serving the shared organisation projection.
		$result = $this->catalogueRegisterIdFor(objectType: 'organization');

		if ($result !== null) {
			return $this->foundRegister(found: 'organization register for backward compatibility', registerId: $result, startTime: $startTime);
		}

		$this->logger->warning(
			'SettingsService: No register ID found for voorzieningen',
			[
				'checkedConfigurations' => [
					'voorzieningen_organisatie_register' => true,
					'voorzieningen_contactpersoon_register' => true,
					'organization_register' => true,
				],
				'lookupTime' => (string) round((microtime(true) - $startTime) * 1000.0, 2) . 'ms',
			]
		);

		return null;
	}//end getVoorzieningenRegisterId()

	/**
	 * The register configured under voorzieningen_<kind>_register, or null when it is empty.
	 *
	 * @param string $kind      'organisatie' or 'contactpersoon'.
	 * @param float  $startTime When the lookup started, for the logged lookup time.
	 *
	 * @return int|null
	 */
	private function voorzieningenConfiguredRegister(string $kind, float $startTime): ?int {
		$configKey = 'voorzieningen_'.$kind.'_register';
		$this->logger->debug(
			'SettingsService: Checking voorzieningen '.$kind.' register',
			[
				'configKey' => $configKey,
			]
		);

		$registerId = $this->config->getValueString(AppIdentity::APP_ID, $configKey, '');

		$this->logger->debug(
			'SettingsService: Voorzieningen '.$kind.' register result',
			[
				'configKey' => $configKey,
				'rawValue' => $registerId,
				'isEmpty' => empty($registerId) === true,
			]
		);

		if (empty($registerId) === true) {
			return null;
		}

		return $this->foundRegister(found: 'voorzieningen '.$kind.' register', registerId: (int)$registerId, startTime: $startTime);
	}//end voorzieningenConfiguredRegister()

	/**
	 * Log a register the voorzieningen lookup found, with the lookup time, and return it.
	 *
	 * @param string $found      What was found, after "Found " in the log message.
	 * @param int    $registerId The register id.
	 * @param float  $startTime  When the lookup started.
	 *
	 * @return int The register id.
	 */
	private function foundRegister(string $found, int $registerId, float $startTime): int {
		$this->logger->info(
			'SettingsService: Found '.$found,
			[
				'registerId' => $registerId,
				'lookupTime' => (string) round((microtime(true) - $startTime) * 1000.0, 2) . 'ms',
			]
		);
		return $registerId;
	}//end foundRegister()

	/**
	 * Get Voorzieningen configuration as JSON object
	 *
	 * @return array The voorzieningen configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getVoorzieningenConfig(): array {
		$config = $this->config->getValueString(AppIdentity::APP_ID, 'voorzieningen_config', '{}');
		$decoded = json_decode($config, true);

		// Backward compatibility: build minimal structure from legacy scalar keys.
		if (is_array($decoded) === false) {
			$decoded = [
				'register' => $this->config->getValueString(
					AppIdentity::APP_ID,
					'voorzieningen_register',
					''
				),
				'organisatie_schema' => $this->config->getValueString(
					AppIdentity::APP_ID,
					'voorzieningen_organisatie_schema',
					''
				),
				'contactpersoon_schema' => $this->config->getValueString(
					AppIdentity::APP_ID,
					'voorzieningen_contactpersoon_schema',
					''
				),
			];
		}

		// Normalize to the new, clean structure: no *_source or *_register keys,.
		// include all known schema keys, and accept legacy 'voorzieningen_*_schema' fallbacks.
		return (new VoorzieningenConfigNormalizer())->normalize(input: $decoded);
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
		// Clear cache since voorzieningen config affects schema and register IDs.
		$this->clearConfigurationCache();

		// Persist only normalized structure.
		$normalized = (new VoorzieningenConfigNormalizer())->normalize(input: $config);
		$jsonConfig = json_encode($normalized, JSON_PRETTY_PRINT);
		$this->config->setValueString(AppIdentity::APP_ID, 'voorzieningen_config', $jsonConfig);
	}//end setVoorzieningenConfig()

	/**
	 * Gets AMEF configuration using ArchiMateService to avoid code duplication
	 *
	 * This method delegates to ArchiMateService's getAmefConfig method
	 * to ensure consistency and avoid code duplication.
	 *
	 * @return array The AMEF configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getAmefConfig(): array {
		try {
			// Get ArchiMateService from container to avoid circular dependency.
			$archiMateService = $this->container->get(\OCA\Stackiq\Service\ArchiMateService::class);

			// Use reflection to access the private getAmefConfig method.
			// setAccessible() is unnecessary on PHP 8.1+ — private methods are
			// already invokable via reflection without it.
			$reflection = new ReflectionClass($archiMateService);
			$method = $reflection->getMethod('getAmefConfig');

			return $method->invoke($archiMateService);
		} catch (\Exception $e) {
			$this->logger->error(
				'SettingsService: Failed to get AMEF config from ArchiMateService',
				[
					'error' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);

			// Fallback to direct config access if ArchiMateService is not available.
			$config = $this->config->getValueString(AppIdentity::APP_ID, 'amef_config', '{}');
			$decoded = json_decode($config, true);

			if (is_array($decoded) === false) {
				// Fallback to individual config values for backward compatibility.
				$decoded = [
					'register_id' => $this->config->getValueString(
						AppIdentity::APP_ID,
						'amef_register_id',
						''
					),
					'organizations_schema' => $this->config->getValueString(
						AppIdentity::APP_ID,
						'amef_organizations_schema',
						''
					),
					'elements_schema' => $this->config->getValueString(
						AppIdentity::APP_ID,
						'amef_elements_schema',
						''
					),
					'relationships_schema' => $this->config->getValueString(
						AppIdentity::APP_ID,
						'amef_relationships_schema',
						''
					),
					'views_schema' => $this->config->getValueString(
						AppIdentity::APP_ID,
						'amef_views_schema',
						''
					),
					'models_schema' => $this->config->getValueString(
						AppIdentity::APP_ID,
						'amef_models_schema',
						''
					),
				];
			}//end if

			return $decoded;
		}//end try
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
		$jsonConfig = json_encode($config, JSON_PRETTY_PRINT);
		$this->config->setValueString(AppIdentity::APP_ID, 'amef_config', $jsonConfig);

		// Clear configuration cache when AMEF config is updated.
		$this->clearConfigurationCache();

		$this->logger->debug(
			'SettingsService: AMEF configuration updated and cache cleared',
			[
				'config_keys' => array_keys($config),
				'cache_cleared' => true,
			]
		);
	}//end setAmefConfig()
}//end class
