<?php

/**
 * Stackiq EnvironmentRecords
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads and writes the environment schemas through OpenRegister, as the app.
 *
 * Callers check who may see what first (the staff-group check, the report
 * token, the portal's claim): these reads run without RBAC so the deferred
 * jobs and the token-guarded report can write as stackiq.
 *
 * @spec openspec/changes/client-environment-installation/design.md
 */
class EnvironmentRecords {

	/**
	 * The schemas this class serves.
	 *
	 * @var list<string>
	 */
	public const SCHEMAS = ['environment', 'environmentEvent', 'environmentCheck', 'availabilityDay', 'backupRun', 'maintenanceWindow'];

	/**
	 * The most rows one read returns.
	 */
	public const LIMIT = 2000;

	/**
	 * Schema ids by slug, resolved once per request.
	 *
	 * @var array<string, int|null>
	 */
	private array $schemaIds = [];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface         $container The container, for OpenRegister's services.
	 * @param RegisterConfigReaderInterface $locator   The register lookup.
	 * @param LoggerInterface            $logger    The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly RegisterConfigReaderInterface $locator,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The id of one of this app's schemas, by slug and application.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return integer|null Null when OpenRegister or the schema is absent.
	 */
	public function schemaId(string $slug): ?int {
		if (array_key_exists($slug, $this->schemaIds) === true) {
			return $this->schemaIds[$slug];
		}

		$id = null;
		try {
			$schema = $this->container->get('OCA\OpenRegister\Db\SchemaMapper')->findByApplicationAndSlug($slug, AppIdentity::APP_ID);
			if ($schema !== null) {
				$id = (int) $schema->getId();
			}
		} catch (Throwable $e) {
			$this->logger->debug('EnvironmentRecords: schema not found', ['slug' => $slug, 'error' => $e->getMessage()]);
		}

		if ($id === null && $slug === 'maintenanceWindow') {
			$id = $this->locator->getSchemaIdForObjectType('maintenanceWindow');
		}

		$this->schemaIds[$slug] = $id;
		return $id;
	}//end schemaId()

	/**
	 * The slug of an object's schema when it is one of the environment schemas.
	 *
	 * @param ObjectEntityInterface $object The object.
	 *
	 * @return string|null
	 */
	public function slugOf(ObjectEntityInterface $object): ?string {
		$schema = (string) $object->getSchema();
		if ($schema === '') {
			return null;
		}

		foreach (self::SCHEMAS as $slug) {
			$id = $this->schemaId(slug: $slug);
			if ($id !== null && (string) $id === $schema) {
				return $slug;
			}
		}

		return null;
	}//end slugOf()

	/**
	 * One object's data with its `id`, or null.
	 *
	 * @param string $slug The schema slug.
	 * @param string $id   The object id.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find(string $slug, string $id): ?array {
		[$service, $register, $schema] = $this->target(slug: $slug);
		if ($service === null || $id === '') {
			return null;
		}

		try {
			$entity = $service->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema), _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}

		return self::rowOf(entity: $entity);
	}//end find()

	/**
	 * The objects of a schema matching equality filters, each with its `id`.
	 *
	 * @param string               $slug    The schema slug.
	 * @param array<string, mixed> $filters Field filters; a list value matches any of its values.
	 * @param integer              $limit   The most rows.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function search(string $slug, array $filters=[], int $limit=self::LIMIT): array {
		[$service, $register, $schema] = $this->target(slug: $slug);
		if ($service === null) {
			return [];
		}

		try {
			$found = $service->searchObjects(
				query: array_merge($filters, ['register' => $register, 'schema' => $schema, '_limit' => $limit]),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('EnvironmentRecords: search failed', ['slug' => $slug, 'error' => $e->getMessage()]);
			return [];
		}

		$rows = [];
		foreach ((is_array($found) === true ? $found : []) as $entity) {
			$row = self::rowOf(entity: $entity);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end search()

	/**
	 * Create or update an object; its data with `id`, or null when OpenRegister is absent.
	 *
	 * @param string               $slug The schema slug.
	 * @param array<string, mixed> $data The data.
	 * @param string|null          $id   The object to update, null to create.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws Throwable When OpenRegister refuses the write.
	 */
	public function save(string $slug, array $data, ?string $id=null): ?array {
		[$service, $register, $schema] = $this->target(slug: $slug);
		if ($service === null) {
			return null;
		}

		unset($data['id'], $data['@self']);
		$entity = $service->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $id),
			_rbac: false,
			_multitenancy: false
		);

		return self::rowOf(entity: $entity);
	}//end save()

	/**
	 * The catalogue application per Nextcloud app id, for the app ids that have one.
	 *
	 * @param list<string> $appIds The Nextcloud app ids.
	 *
	 * @return array<string, string> Module id by app id.
	 *
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-002-an-environment-holds-its-nextcloud-version-and-its-apps-with-installed-versions
	 */
	public function modulesByAppId(array $appIds): array {
		$register = $this->locator->getRegisterIdForObjectType('module');
		$schema   = $this->locator->getSchemaIdForObjectType('module');
		if ($appIds === [] || $register === null || $schema === null) {
			return [];
		}

		try {
			$service = $this->container->get(ObjectServiceInterface::class);
			$found   = $service->searchObjects(
				query: ['register' => $register, 'schema' => $schema, 'nextcloudAppId' => array_values($appIds), '_limit' => count($appIds) * 2],
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->debug('EnvironmentRecords: could not match apps to the catalogue', ['error' => $e->getMessage()]);
			return [];
		}

		$modules = [];
		foreach ((is_array($found) === true ? $found : []) as $entity) {
			$row   = self::rowOf(entity: $entity);
			$appId = (string) ($row['nextcloudAppId'] ?? '');
			if ($appId !== '' && in_array($appId, $appIds, true) === true && isset($modules[$appId]) === false) {
				$modules[$appId] = (string) $row['id'];
			}
		}

		return $modules;
	}//end modulesByAppId()

	/**
	 * An entity's data with its `id`.
	 *
	 * @param mixed $entity The entity.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function rowOf(mixed $entity): ?array {
		if (($entity instanceof ObjectEntityInterface) === false) {
			return null;
		}

		$data       = (array) $entity->getObject();
		$data['id'] = (string) $entity->getUuid();
		return $data;
	}//end rowOf()

	/**
	 * The object service, register id and schema id for a slug; nulls when any is missing.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array{0: ObjectServiceInterface|null, 1: int|null, 2: int|null}
	 */
	private function target(string $slug): array {
		$schema   = $this->schemaId(slug: $slug);
		$register = $this->locator->getVoorzieningenRegisterId();
		if ($schema === null || $register === null) {
			return [null, null, null];
		}

		try {
			$service = $this->container->get(ObjectServiceInterface::class);
		} catch (Throwable $e) {
			return [null, null, null];
		}

		if (($service instanceof ObjectServiceInterface) === false) {
			return [null, null, null];
		}

		return [$service, $register, $schema];
	}//end target()
}//end class
