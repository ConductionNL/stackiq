<?php

/**
 * Stackiq environment event writer.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\OptionalObjectService;
use Psr\Log\LoggerInterface;
use Psr\Container\ContainerInterface;

/**
 * Recognises environment objects, writes their change events and links their
 * installed apps to catalogue applications by Nextcloud app id.
 *
 * Every event carries the client of its environment, set here from the stored
 * environment and never from a request (design.md D4).
 *
 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
 */
class EnvironmentEventWriter {

	public const REGISTER = 'stackiq';

	public const ENVIRONMENT = 'clientEnvironment';

	public const EVENT = 'environmentEvent';

	public const MODULE = 'module';

	/**
	 * Schema slugs by schema id, read once per request.
	 *
	 * @var array<string, string|null>
	 */
	private array $slugs = [];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container, for OpenRegister's services.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether an object is an environment.
	 *
	 * @param ObjectEntityInterface $object The object from the event.
	 *
	 * @return boolean True for an environment.
	 */
	public function isEnvironment(ObjectEntityInterface $object): bool {
		return $this->slugOf(schemaId: $object->getSchema()) === self::ENVIRONMENT;
	}//end isEnvironment()

	/**
	 * Write one environmentEvent per payload, stamped with the environment and its client.
	 *
	 * @param string                           $environment The environment's uuid.
	 * @param string|null                      $client      The environment's client (uuid).
	 * @param list<array<string, mixed>>       $events      Payloads from EnvironmentChangeDiff.
	 *
	 * @return integer The number of events written.
	 *
	 * @throws \Throwable When OpenRegister refuses or fails a write; the job decides whether to retry.
	 *
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
	 */
	public function write(string $environment, ?string $client, array $events): int {
		$objectService = $this->objectService();
		if ($objectService === null) {
			return 0;
		}

		$written = 0;
		foreach ($events as $event) {
			$event['environment'] = $environment;
			$event['source']      = ($event['source'] ?? 'stackiq');
			if ($client !== null && $client !== '') {
				$event['client'] = $client;
			}

			// An event with a uuid is written in place, so an incident gets its duration later (REQ-EHB-004).
			$uuid = null;
			if (is_string($event['uuid'] ?? null) === true && $event['uuid'] !== '') {
				$uuid = $event['uuid'];
			}

			unset($event['uuid']);
			$objectService->saveObject(
				object: $event,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::EVENT), uuid: $uuid),
				_rbac: false,
				_multitenancy: false
			);
			$written++;
		}

		return $written;
	}//end write()

	/**
	 * Set apps[].module on an environment where the catalogue has an application
	 * with that Nextcloud app id (REQ-CEI-002, task 4). Writes only when a link changed.
	 *
	 * @param ObjectEntityInterface $environment The environment as stored.
	 *
	 * @return boolean True when the environment was written.
	 *
	 * @throws \Throwable When OpenRegister refuses or fails the write.
	 *
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
	 */
	public function linkModules(ObjectEntityInterface $environment): bool {
		$data = $environment->getObject();
		$apps = ($data['apps'] ?? null);
		if (is_array($apps) === false || $apps === []) {
			return false;
		}

		$modules = $this->modulesByAppId();
		$linked  = (new EnvironmentModuleLinker())->link(apps: $apps, modulesByAppId: $modules);
		if ($linked === $apps) {
			return false;
		}

		$objectService = $this->objectService();
		if ($objectService === null) {
			return false;
		}

		$objectService->saveObject(
			object: array_merge($data, ['apps' => $linked]),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $environment->getRegister(), schema: $environment->getSchema()),
				uuid: $environment->getUuid()
			),
			_rbac: false,
			_multitenancy: false
		);

		return true;
	}//end linkModules()

	/**
	 * Catalogue applications by their Nextcloud app id.
	 *
	 * @return array<string, string> Module uuid by app id.
	 */
	private function modulesByAppId(): array {
		$objectService = $this->objectService();
		if ($objectService === null) {
			return [];
		}

		try {
			$result = $objectService->searchObjects(
				query: [
					'@self' => ['register' => self::REGISTER, 'schema' => self::MODULE],
					'_limit' => 1000,
				],
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->warning('EnvironmentEventWriter: could not read the catalogue applications', ['error' => $e->getMessage()]);
			return [];
		}

		$byAppId = [];
		if (is_array($result) === false) {
			return [];
		}

		foreach ($result as $module) {
			if (($module instanceof ObjectEntityInterface) === false) {
				continue;
			}

			$row   = $module->getObject();
			$appId = ($row['nextcloudAppId'] ?? null);
			$uuid  = $module->getUuid();
			if (is_string($appId) === true && $appId !== '' && is_string($uuid) === true) {
				$byAppId[$appId] = $uuid;
			}
		}

		return $byAppId;
	}//end modulesByAppId()

	/**
	 * The slug of a schema id, or null when it cannot be read.
	 *
	 * @param mixed $schemaId The schema id on an object.
	 *
	 * @return string|null The slug.
	 */
	private function slugOf(mixed $schemaId): ?string {
		if ($schemaId === null || $schemaId === '') {
			return null;
		}

		$key = (string) $schemaId;
		if (array_key_exists($key, $this->slugs) === true) {
			return $this->slugs[$key];
		}

		$this->slugs[$key] = $this->lookupSlug(schemaId: $schemaId, key: $key);

		return $this->slugs[$key];
	}//end slugOf()

	/**
	 * Read a schema slug from OpenRegister; null when the schema is not readable.
	 *
	 * @param mixed  $schemaId The schema id.
	 * @param string $key      The schema id as a string, for the log.
	 *
	 * @return string|null
	 */
	private function lookupSlug(mixed $schemaId, string $key): ?string {
		try {
			$mapper = $this->container->get('OCA\OpenRegister\Db\SchemaMapper');
			return $mapper->find($schemaId, [], _rbac: false, _multitenancy: false)->getSlug();
		} catch (\Throwable $e) {
			$this->logger->debug('EnvironmentEventWriter: schema not readable', ['schema' => $key, 'error' => $e->getMessage()]);
		}

		return null;
	}//end lookupSlug()

	/**
	 * OpenRegister's object service, or null when OpenRegister is not there.
	 *
	 * @return ObjectServiceInterface|null The service.
	 */
	private function objectService(): ?ObjectServiceInterface {
		return (new OptionalObjectService(container: $this->container, logger: $this->logger))->resolve(owner: 'EnvironmentEventWriter');
	}//end objectService()
}//end class
