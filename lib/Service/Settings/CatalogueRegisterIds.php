<?php

/**
 * Catalogue Register Ids for Stackiq
 *
 * Which OpenRegister register an object type lives in: the shared
 * organisation projection's register for an organisation on it, otherwise the
 * catalogue's own register. Moved out of CatalogueLocator, which keeps the
 * schema lookup and the OpenRegister services.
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

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Resolves and caches the register id of each object type.
 *
 * @spec openspec/specs/settings-service/spec.md
 */
class CatalogueRegisterIds {

	/**
	 * The register OpenRegister serves the shared organisation projection from.
	 */
	private const SHARED_ORGANISATION_REGISTER = 'directory';

	/**
	 * Cache for register IDs by object type to avoid repeated database queries
	 *
	 * @var array<string, int|null>
	 */
	private array $registerIdCache = [];

	/**
	 * Constructor.
	 *
	 * @param CatalogueLocator   $locator   Gives the schema ids, the configurations and the schema key map.
	 * @param CatalogueSchemaIds $schemaIds Gives the shared organisation projection and the generic `<type>_register` key reader.
	 * @param ContainerInterface $container Resolves OpenRegister's RegisterMapper.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly CatalogueLocator $locator,
		private readonly CatalogueSchemaIds $schemaIds,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Forget every cached register id.
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function clear(): void {
		$this->registerIdCache = [];
	}//end clear()

	/**
	 * How many register ids are cached.
	 *
	 * @return int The number of cached object types.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function cachedCount(): int {
		return count($this->registerIdCache);
	}//end cachedCount()

	/**
	 * Gets the configured register ID for a specific object type
	 *
	 * @param string $objectType The object type (organization, contact, gebruiker)
	 *
	 * @return int|null The register ID or null if not configured
	 * @spec   openspec/specs/settings-service/spec.md
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function forObjectType(string $objectType): ?int {
		// Check cache first for performance optimization.
		if (array_key_exists($objectType, $this->registerIdCache) === true) {
			$context = ['objectType' => $objectType, 'cachedValue' => $this->registerIdCache[$objectType], 'fromCache' => true];
			$this->logger->debug('SettingsService: Register ID retrieved from cache', $context);
			return $this->registerIdCache[$objectType];
		}

		$result = $this->sharedOrganisationRegisterIdFor(objectType: $objectType);
		if ($result === null) {
			$result = $this->catalogueRegisterIdFor(objectType: $objectType);
		}

		// Cache the result (even if null) to avoid repeated lookups.
		$this->registerIdCache[$objectType] = $result;

		$this->logger->debug('SettingsService: Register ID looked up and cached', ['objectType' => $objectType, 'result' => $result, 'fromCache' => false]);

		return $result;
	}//end forObjectType()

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
	public function catalogueRegisterIdFor(string $objectType): ?int {
		$amefConfig = [];
		if ($objectType === 'organization') {
			$amefConfig = $this->locator->getAmefConfig();
		}

		if (empty($amefConfig['register']) === false && empty($amefConfig['organization_schema']) === false) {
			return (int)$amefConfig['register'];
		}

		// Then the voorzieningen register, then the legacy per-object-type key (see legacyConfiguredId).
		$legacy = $this->schemaIds->legacyConfiguredId();
		return ($this->voorzieningenRegisterId(objectType: $objectType) ?? $legacy->find(configKey: "{$objectType}_register"));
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
		$schemaId   = $this->locator->getSchemaIdForObjectType(objectType: 'organization');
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
		$sharedSchemaId = $this->schemaIds->sharedOrganisation()->schemaId();
		if ($sharedSchemaId === null || $this->locator->getSchemaIdForObjectType(objectType: 'organization') !== $sharedSchemaId) {
			return null;
		}

		$register = $this->findSharedRegister();
		if ($register === null) {
			return null;
		}

		return (int)$register->getId();
	}//end sharedOrganisationRegisterId()

	/**
	 * The shared organisation register, or null when OpenRegister cannot give it.
	 *
	 * @return object|null The register.
	 */
	private function findSharedRegister(): ?object {
		try {
			$registerMapper = $this->container->get('OCA\\OpenRegister\\Db\\RegisterMapper');
			return $registerMapper->find(self::SHARED_ORGANISATION_REGISTER);
		} catch (\Throwable $e) {
			$this->logger->debug('SettingsService: the shared organisation register is unavailable', ['error' => $e->getMessage()]);
			return null;
		}
	}//end findSharedRegister()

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
		$voorzieningenConfig = $this->locator->getVoorzieningenConfig();
		if ($this->isVoorzieningenType(objectType: $objectType, voorzieningenConfig: $voorzieningenConfig) === false) {
			return null;
		}

		if (isset($voorzieningenConfig['register']) === true && empty($voorzieningenConfig['register']) === false) {
			return (int)$voorzieningenConfig['register'];
		}

		return null;
	}//end voorzieningenRegisterId()

	/**
	 * Whether an object type lives in the voorzieningen register.
	 *
	 * @param string               $objectType          The object type.
	 * @param array<string, mixed> $voorzieningenConfig The voorzieningen configuration.
	 *
	 * @return bool True when the type is one of the fixed voorzieningen types or has a configured schema.
	 */
	private function isVoorzieningenType(string $objectType, array $voorzieningenConfig): bool {
		if (in_array($objectType, ['organization', 'contactPerson', 'contact'], true) === true) {
			return true;
		}

		return isset($voorzieningenConfig[$this->locator->voorzieningenSchemaKey(objectType: $objectType)]);
	}//end isVoorzieningenType()
}//end class
