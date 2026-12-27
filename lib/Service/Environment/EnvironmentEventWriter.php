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
use OCA\Stackiq\Service\SearchBounds;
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
	 * The search for the catalogue applications.
	 *
	 * @var array<string, mixed>
	 */
	private const MODULE_QUERY = ['@self' => ['register' => self::REGISTER, 'schema' => self::MODULE], '_limit' => 1000];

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
			$prepared = self::prepared(event: $event, owner: ['environment' => $environment, 'client' => $client]);
			$target = new ObjectFindTarget(register: self::REGISTER, schema: self::EVENT);
			self::save(objectService: $objectService, write: ($prepared + ['target' => $target]));
			$written++;
		}

		return $written;
	}//end write()

	/**
	 * Save one object as the system, in place under the uuid when given.
	 *
	 * @param ObjectServiceInterface                                                              $objectService The object service.
	 * @param array{object: array<string, mixed>, target: ObjectFindTarget, uuid: string|null} $write The object, its target and uuid (null to create).
	 *
	 * @return void
	 *
	 * @throws \Throwable When OpenRegister refuses or fails the write.
	 */
	private static function save(ObjectServiceInterface $objectService, array $write): void {
		$objectService->saveObject(
			object: $write['object'],
			options: new ObjectSaveOptions(target: $write['target'], uuid: $write['uuid']),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()

	/**
	 * An event stamped with its environment, source and client, and the uuid it is written in place under, if any.
	 *
	 * @param array<string, mixed>                              $event The event.
	 * @param array{environment: string, client: string|null} $owner The environment uuid and the client uuid.
	 *
	 * @return array{object: array<string, mixed>, uuid: string|null}
	 */
	private static function prepared(array $event, array $owner): array {
		$client               = $owner['client'];
		$event['environment'] = $owner['environment'];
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

		return ['object' => $event, 'uuid' => $uuid];
	}//end prepared()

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

		$linked = (new EnvironmentModuleLinker())->link(apps: $apps, catalogue: $this->catalogueByAppId());
		if ($linked === $apps) {
			return false;
		}

		return $this->saveLinks(environment: $environment, linked: $linked);
	}//end linkModules()

	/**
	 * Write the environment with its linked apps.
	 *
	 * @param ObjectEntityInterface $environment The environment as stored.
	 * @param array<mixed>          $linked      The apps with their module links.
	 *
	 * @return boolean True when written, false when OpenRegister is not available.
	 *
	 * @throws \Throwable When OpenRegister refuses or fails the write.
	 */
	private function saveLinks(ObjectEntityInterface $environment, array $linked): bool {
		$objectService = $this->objectService();
		if ($objectService === null) {
			return false;
		}

		self::save(
			objectService: $objectService,
			write: [
				'object' => array_merge($environment->getObject(), ['apps' => $linked]),
				'target' => new ObjectFindTarget(register: $environment->getRegister(), schema: $environment->getSchema()),
				'uuid'   => $environment->getUuid(),
			]
		);

		return true;
	}//end saveLinks()

	/**
	 * Catalogue applications by their Nextcloud app id: their uuid, and the icon and colour they carry.
	 *
	 * @return array{modules: array<string, string>, appearance: array<string, array{icon?: string, color?: string}>} Uuid and look by app id.
	 */
	private function catalogueByAppId(): array {
		$result = $this->searchModules();
		$out    = ['modules' => [], 'appearance' => []];
		if (is_array($result) === false) {
			return $out;
		}

		foreach ($result as $module) {
			$entry = self::moduleEntry(module: $module);
			if ($entry !== null) {
				$out['modules'][$entry[0]]    = $entry[1];
				$out['appearance'][$entry[0]] = self::appearanceOf(data: $module->getObject());
			}
		}

		return $out;
	}//end catalogueByAppId()

	/**
	 * The icon and colour an application carries, when set.
	 *
	 * @param array<string, mixed> $data The application's data.
	 *
	 * @return array{icon?: string, color?: string} The set ones.
	 */
	private static function appearanceOf(array $data): array {
		return array_filter(
			array_intersect_key($data, ['icon' => 1, 'color' => 1]),
			static fn (mixed $value): bool => is_string($value) === true && $value !== ''
		);
	}//end appearanceOf()

	/**
	 * The Nextcloud app id and uuid of a catalogue application, or null when it has either missing.
	 *
	 * @param mixed $module A search result entry.
	 *
	 * @return array{0: string, 1: string}|null The app id and the uuid.
	 */
	private static function moduleEntry(mixed $module): ?array {
		if (($module instanceof ObjectEntityInterface) === false) {
			return null;
		}

		$appId = ($module->getObject()['nextcloudAppId'] ?? null);
		$uuid  = $module->getUuid();
		if (self::isPresent(value: $appId) === true && is_string($uuid) === true) {
			return [$appId, $uuid];
		}

		return null;
	}//end moduleEntry()

	/**
	 * Whether a value is a non-empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True when it is.
	 */
	private static function isPresent(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isPresent()

	/**
	 * The catalogue applications as OpenRegister answers them, or null when they cannot be read.
	 *
	 * @return mixed The search result.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchBounds::bounded() is the pure query guard every search in lib/ shares.
	 */
	private function searchModules(): mixed {
		$objectService = $this->objectService();
		if ($objectService === null) {
			return null;
		}

		try {
			return $objectService->searchObjects(query: SearchBounds::bounded(query: self::MODULE_QUERY), _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->warning('EnvironmentEventWriter: could not read the catalogue applications', ['error' => $e->getMessage()]);
			return null;
		}
	}//end searchModules()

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
