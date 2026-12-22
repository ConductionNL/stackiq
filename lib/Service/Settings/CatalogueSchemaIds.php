<?php

/**
 * Catalogue Schema Ids for Stackiq
 *
 * Which OpenRegister schema an object type uses: the AMEF and voorzieningen
 * configuration, the type-specific keys, the generic config keys, then the
 * shared organisation projection. Cached per request. Moved out of
 * CatalogueLocator.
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

use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Resolves and caches the schema id of each object type.
 *
 * @spec openspec/specs/settings-service/spec.md
 */
class CatalogueSchemaIds {

	/**
	 * Cache for schema IDs by object type to avoid repeated database queries
	 *
	 * @var array<string, int|null>
	 */
	private array $schemaIdCache = [];

	/** @var ConfiguredSchemaIds|null The configured schema id reader, built on first use. */
	private ?ConfiguredSchemaIds $configuredSchemaIds = null;

	/** @var SharedOrganisationSchema|null The shared organisation helper, built on first use. */
	private ?SharedOrganisationSchema $sharedOrganisation = null;

	/** @var LegacyConfiguredId|null The generic config key reader, built on first use. */
	private ?LegacyConfiguredId $legacyConfiguredId = null;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $config    The app config holding the register configuration.
	 * @param LoggerInterface    $logger    The logger.
	 * @param CatalogueLocator   $locator   Gives the voorzieningen configuration and the OpenRegister services.
	 * @param ContainerInterface $container Resolves OpenRegister's SchemaMapper.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly LoggerInterface $logger,
		private readonly CatalogueLocator $locator,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Forget every cached schema id.
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function clear(): void {
		$this->schemaIdCache = [];
	}//end clear()

	/**
	 * How many schema ids are cached.
	 *
	 * @return int The number of cached object types.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function cachedCount(): int {
		return count($this->schemaIdCache);
	}//end cachedCount()

	/**
	 * Gets the configured schema ID for a specific object type
	 *
	 * @param string $objectType The object type (organization, contact, gebruiker, contactpersoon)
	 *
	 * @return int|null The schema ID or null if not configured
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function forObjectType(string $objectType): ?int {
		// Check cache first for performance optimization.
		if (array_key_exists($objectType, $this->schemaIdCache) === true) {
			$context = ['objectType' => $objectType, 'cachedValue' => $this->schemaIdCache[$objectType], 'fromCache' => true];
			$this->logger->debug('SettingsService: Schema ID retrieved from cache', $context);
			return $this->schemaIdCache[$objectType];
		}

		$startTime = microtime(true);
		$context = ['objectType' => $objectType, 'timestamp' => date('Y-m-d H:i:s')];
		$this->logger->debug('SettingsService: Starting schema ID lookup (cache miss)', $context);

		$result = $this->resolveSchemaId(objectType: $objectType);

		// Cache the result (even if null) to avoid repeated lookups.
		$this->schemaIdCache[$objectType] = $result;

		$this->logSchemaLookup(objectType: $objectType, result: $result, startTime: $startTime);

		return $result;
	}//end forObjectType()

	/**
	 * Resolve a schema id: AMEF config, voorzieningen config, type lookup, legacy key, shared organisation.
	 *
	 * @param string $objectType The object type.
	 *
	 * @return int|null The schema ID or null if not configured
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function resolveSchemaId(string $objectType): ?int {
		$voorzieningenConfig = $this->locator->getVoorzieningenConfig();
		$result = $this->configuredSchemaIds()->fromAmef(objectType: $objectType);

		$result ??= $this->configuredSchemaIds()->fromVoorzieningen(objectType: $objectType, voorzieningenConfig: $voorzieningenConfig);
		$result ??= $this->typeSchemaId(objectType: $objectType, voorzieningenConfig: $voorzieningenConfig);
		// Fall back to generic configuration for backward compatibility (see legacyConfiguredId).
		$result ??= $this->legacyConfiguredId()->find(configKey: "{$objectType}_schema");

		if ($objectType === 'organization') {
			$result = $this->sharedOrganisation()->resolve(configured: $result);
		}

		return $result;
	}//end resolveSchemaId()

	/**
	 * Whether this instance's organisations moved to the shared projection for good.
	 *
	 * @return bool Whether organisations are retired to the shared projection.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	public function organisationRetired(): bool {
		$amefSchemaId = $this->configuredSchemaIds()->fromAmef(objectType: 'organization');
		return $this->sharedOrganisation()->retired(amefSchemaId: $amefSchemaId, voorzieningenConfig: $this->locator->getVoorzieningenConfig());
	}//end organisationRetired()

	/**
	 * The schema ids the AMEF and voorzieningen configurations hold.
	 *
	 * @return ConfiguredSchemaIds The reader, built once per locator.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	private function configuredSchemaIds(): ConfiguredSchemaIds {
		return $this->configuredSchemaIds ??= new ConfiguredSchemaIds(config: $this->config, logger: $this->logger);
	}//end configuredSchemaIds()

	/**
	 * The shared organisation projection and the retirement of the local schema.
	 *
	 * @return SharedOrganisationSchema The helper, built once per locator.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-the-organisation-is-openregisters-req-sso-101
	 */
	public function sharedOrganisation(): SharedOrganisationSchema {
		return $this->sharedOrganisation ??= new SharedOrganisationSchema(
			locator: $this->locator,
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
	 * The generic `<type>_schema` / `<type>_register` reader, built once per locator.
	 *
	 * @return LegacyConfiguredId The reader.
	 * @spec   openspec/changes/softwarecatalog-adopt-or-abstractions/tasks.md#phase-2
	 */
	public function legacyConfiguredId(): LegacyConfiguredId {
		return $this->legacyConfiguredId ??= new LegacyConfiguredId(
			config: $this->config,
			resolver: fn (): mixed => $this->locator->getRegisterResolverService()
		);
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
}//end class
