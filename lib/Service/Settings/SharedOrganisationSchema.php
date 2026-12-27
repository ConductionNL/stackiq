<?php

/**
 * Shared Organisation Schema for Stackiq
 *
 * Where organisations resolve once an instance moves to OpenRegister's shared
 * organisation projection: the projection's schema id, whether a configured
 * local organisation schema is gone, and the marker that records the move.
 * Split out of CatalogueLocator so the locator stays one size.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/shared-organisation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Settings;

use OCA\Stackiq\Kernel\AppIdentity;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The shared organisation projection and the retirement of the local schema.
 *
 * @spec openspec/specs/shared-organisation/spec.md
 */
class SharedOrganisationSchema {

	/**
	 * OpenRegister's shared organisation projection.
	 *
	 * `nc-` prefixed by OpenRegister so it cannot collide with a leaf app's own
	 * `organization`, which has to keep working until every app has migrated.
	 */
	public const SLUG = 'nc-organisation';

	/**
	 * App-config key recording that the local `organization` schema was pruned
	 * after adoption, so organisations live on the shared projection for good.
	 */
	public const RETIRED_KEY = 'organisation_retired_to_shared';

	/**
	 * Constructor.
	 *
	 * @param CatalogueLocator   $locator   Tells whether OpenRegister is installed; its caches are cleared on retirement.
	 * @param IAppConfig         $config    Holds the retired marker and the configured schema ids.
	 * @param ContainerInterface $container Resolves OpenRegister's SchemaMapper.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly CatalogueLocator $locator,
		private readonly IAppConfig $config,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The shared organisation projection's schema id, or null when it is unavailable.
	 *
	 * @return int|null The schema id.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-the-organisation-is-openregisters-req-sso-101
	 */
	public function schemaId(): ?int {
		if ($this->locator->isOpenRegisterInstalled() === false) {
			return null;
		}

		$schema = $this->findSchema();
		if ($schema === null) {
			return null;
		}

		return (int)$schema->getId();
	}//end schemaId()

	/**
	 * Read the shared organisation schema, or null when OpenRegister cannot give it.
	 *
	 * @return object|null The schema.
	 */
	private function findSchema(): ?object {
		try {
			return $this->container->get('OCA\\OpenRegister\\Db\\SchemaMapper')->find(self::SLUG);
		} catch (\Throwable $e) {
			$this->logger->debug('SettingsService: the shared organisation projection is unavailable', ['error' => $e->getMessage()]);
			return null;
		}
	}//end findSchema()

	/**
	 * The organisation schema id from the local configuration, else the shared projection.
	 *
	 * `organisatie` and `organization` used to be two object types resolving
	 * to two schemas. They are one now, so the two branches that handled them
	 * separately are one branch — and the ORDER inverted with the merge:
	 * `amef_organization_schema` points at the ArchiMate schema, which is the
	 * one that was absorbed and is now retired, holding no rows. Preferring
	 * it would resolve every organisation lookup to an empty schema, so the
	 * merged voorzieningen schema wins and AMEF is the last local resort.
	 *
	 * The shared projection comes LAST, deliberately. The organisation is
	 * OpenRegister's now — a schema slug is global per organisation, so this
	 * app shipping its own `organization` is what collided with opencatalogi's
	 * — and `nc-organisation` is the projection every app shares.
	 *
	 * But it resolves only when nothing local did. Putting it FIRST was the
	 * obvious shape and the wrong one: the projection always exists, so it
	 * would win on an instance that has not yet run
	 * `openregister:organisations:adopt`, and that instance's rows still
	 * live in the local schema. Every picker would come back empty with
	 * nothing reporting why.
	 *
	 * This ordering needs no operator timing. An un-migrated instance keeps
	 * resolving locally; a fresh install has no local schema and lands on the
	 * projection; and once `prune-retired` has removed the local schema, so
	 * does a migrated one.
	 *
	 * @param array<string, mixed> $voorzieningenConfig The voorzieningen config.
	 *
	 * @return int|null The schema id, or null when none resolves.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-the-organisation-is-openregisters-req-sso-101
	 */
	public function configuredOrShared(array $voorzieningenConfig): ?int {
		$schemaId = ($voorzieningenConfig['organisatie_schema'] ?? '');

		if (empty($schemaId) === true) {
			$schemaId = $this->config->getValueString(AppIdentity::APP_ID, 'amef_organization_schema', '');
		}

		if (empty($schemaId) === false) {
			return (int)$schemaId;
		}

		return $this->schemaId();
	}//end configuredOrShared()

	/**
	 * The organisation schema to use, given the one the configuration names.
	 *
	 * Once the instance is retired to the shared projection that projection
	 * wins, also over an empty local schema a later register import re-created.
	 * `prune-retired` deletes the local `organization` schema after adoption but
	 * leaves its id in `voorzieningen_config` and `amef_config`; a configured id
	 * that definitely no longer exists switches to the projection and records
	 * the retirement. Any other failure keeps the configured id.
	 *
	 * @param int|null $configured The schema id the configuration resolved to.
	 *
	 * @return int|null The schema id to use.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-the-organisation-is-openregisters-req-sso-101
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	public function resolve(?int $configured): ?int {
		$shared = $this->retiredSchemaId();
		if ($shared !== null) {
			return $shared;
		}

		return $this->keepOrAdopt(configured: $configured);
	}//end resolve()

	/**
	 * The configured schema id, or the shared organisation schema when the configured one is gone.
	 *
	 * @param int|null $configured The configured schema id.
	 *
	 * @return int|null The schema id to use.
	 */
	private function keepOrAdopt(?int $configured): ?int {
		if ($configured === null || $this->isGone(schemaId: $configured) === false) {
			return $configured;
		}

		return $this->adoptSharedOrganisation(gone: $configured);
	}//end keepOrAdopt()

	/**
	 * The shared organisation schema id once the app's own organisation schema is retired, else null.
	 *
	 * @return int|null The schema id, or null.
	 */
	private function retiredSchemaId(): ?int {
		if ($this->isRetired() === true) {
			return $this->schemaId();
		}

		return null;
	}//end retiredSchemaId()

	/**
	 * Fall back to the shared organisation schema after the configured one is gone.
	 *
	 * @param int $gone The configured schema id that no longer exists.
	 *
	 * @return int|null The shared schema id.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-the-organisation-is-openregisters-req-sso-101
	 */
	private function adoptSharedOrganisation(int $gone): ?int {
		$this->logger->info(
			'SettingsService: the configured organisation schema is gone, using the shared organisation',
			['schemaId' => $gone]
		);
		$shared = $this->schemaId();
		if ($shared !== null) {
			$this->markRetired();
		}

		return $shared;
	}//end resolve()

	/**
	 * Whether this instance's organisations moved to the shared projection for good.
	 *
	 * True once the local `organization` schema was pruned after adoption: the
	 * marker is set the first time a configured organisation schema turns out
	 * to be gone while the projection is there, and stays set. A later register
	 * import re-creates an empty local schema and repoints the config at it
	 * (the descriptors keep the slug on purpose); without the marker the
	 * lookup would then resolve organisations to that empty schema again.
	 * A fresh or un-migrated instance never has a gone schema, so it never
	 * gets the marker.
	 *
	 * @param int|null             $amefSchemaId        The organisation schema id in the AMEF config, if any.
	 * @param array<string, mixed> $voorzieningenConfig The voorzieningen config.
	 *
	 * @return bool Whether organisations are retired to the shared projection.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	public function retired(?int $amefSchemaId, array $voorzieningenConfig): bool {
		if ($this->isRetired() === true) {
			return true;
		}

		if ($this->canRetire(amefSchemaId: $amefSchemaId, voorzieningenConfig: $voorzieningenConfig) === false) {
			return false;
		}

		$this->markRetired();
		return true;
	}//end retired()

	/**
	 * Whether the configured organisation schema is gone and a shared one can take its place.
	 *
	 * @param int|null             $amefSchemaId        The AMEF organisation schema id, or null.
	 * @param array<string, mixed> $voorzieningenConfig The voorzieningen configuration.
	 *
	 * @return bool True when the schema is gone and a shared schema exists.
	 */
	private function canRetire(?int $amefSchemaId, array $voorzieningenConfig): bool {
		$schemaId = ($amefSchemaId ?? $this->configuredId(voorzieningenConfig: $voorzieningenConfig));
		if ($schemaId === null || $this->isGone(schemaId: $schemaId) === false) {
			return false;
		}

		return $this->schemaId() !== null;
	}//end canRetire()

	/**
	 * Whether the retired marker is set.
	 *
	 * @return bool Whether the marker is set.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	public function isRetired(): bool {
		return $this->config->getValueString(AppIdentity::APP_ID, self::RETIRED_KEY, '') === 'true';
	}//end isRetired()

	/**
	 * The organisation schema id the voorzieningen or legacy keys name, or null.
	 *
	 * @param array<string, mixed> $voorzieningenConfig The voorzieningen config.
	 *
	 * @return int|null The configured schema id.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	private function configuredId(array $voorzieningenConfig): ?int {
		$configured = ($voorzieningenConfig['organisatie_schema'] ?? '');
		foreach (['amef_organization_schema', 'organization_schema'] as $key) {
			if (empty($configured) === true) {
				$configured = $this->config->getValueString(AppIdentity::APP_ID, $key, '');
			}
		}

		if (empty($configured) === true) {
			return null;
		}

		return (int)$configured;
	}//end configuredId()

	/**
	 * Record that organisations are retired to the shared projection.
	 *
	 * @return void
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	private function markRetired(): void {
		$this->config->setValueString(AppIdentity::APP_ID, self::RETIRED_KEY, 'true');
		$this->locator->clearConfigurationCache();
	}//end markRetired()

	/**
	 * Whether a schema id definitely no longer exists in OpenRegister.
	 *
	 * Only a definite "no such schema" counts; any other failure (OpenRegister
	 * absent, a transient error) answers false so nothing switches on a guess.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return bool Whether the schema is gone.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-the-organisation-is-openregisters-req-sso-101
	 */
	private function isGone(int $schemaId): bool {
		if ($this->locator->isOpenRegisterInstalled() === false) {
			return false;
		}

		try {
			$this->container->get('OCA\\OpenRegister\\Db\\SchemaMapper')->find($schemaId);
		} catch (DoesNotExistException $e) {
			return true;
		} catch (\Throwable $e) {
			return false;
		}

		return false;
	}//end isGone()
}//end class
