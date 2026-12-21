<?php

/**
 * Stackiq environment health row guard.
 *
 * @category  EventListener
 * @package   OCA\Stackiq\EventListener
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\EventListener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A check, availability day or back-up run carries its environment's client,
 * stamped here from the stored environment, and is refused for a self-hosted
 * environment (environment-health-and-backups REQ-EHB-001, 006).
 *
 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-006-a-self-hosted-environment-has-no-health-or-back-up-rows
 *
 * @template-implements IEventListener<Event>
 */
class EnvironmentHealthRowGuard implements IEventListener {

	/**
	 * The schemas this guard covers.
	 */
	public const SCHEMAS = ['environmentCheck', 'availabilityDay', 'backupRun'];

	/**
	 * The message of a refused row.
	 */
	public const SELF_HOSTED_MESSAGE = 'A self-hosted environment has no health, availability or back-up rows';

	/**
	 * The message of a row whose environment cannot be found.
	 */
	public const UNKNOWN_ENVIRONMENT_MESSAGE = 'The environment of this row does not exist';

	/**
	 * Schema slugs by schema id, read once per request.
	 *
	 * @var array<string, string|null>
	 */
	private array $slugs = [];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Stamp or refuse a creating or updating row.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->apply(event: $event, object: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->apply(event: $event, object: $event->getNewObject());
		}
	}//end handle()

	/**
	 * What to do with a row: refuse it (error message) or patch its client.
	 *
	 * @param array<string, mixed>      $row         The row's data.
	 * @param array<string, mixed>|null $environment The stored environment, null when not found.
	 *
	 * @return array{error: string|null, patch: array<string, mixed>}
	 */
	public static function decide(array $row, ?array $environment): array {
		if ($environment === null) {
			return ['error' => self::UNKNOWN_ENVIRONMENT_MESSAGE, 'patch' => []];
		}

		if (($environment['kind'] ?? null) === 'self-hosted') {
			return ['error' => self::SELF_HOSTED_MESSAGE, 'patch' => []];
		}

		$client = $environment['client'] ?? null;
		if (is_string($client) === false || $client === '') {
			$client = null;
		}

		if (($row['client'] ?? null) === $client) {
			return ['error' => null, 'patch' => []];
		}

		return ['error' => null, 'patch' => ['client' => $client]];
	}//end decide()

	/**
	 * Apply the decision to a creating or updating row.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event.
	 * @param ObjectEntity                            $object The row.
	 *
	 * @return void
	 */
	private function apply(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $object): void {
		if ($this->isGuarded(object: $object) === false) {
			return;
		}

		$row = array_merge((array) ($object->getObject() ?? []), $event->getModifiedData());
		$id  = $row['environment'] ?? null;
		if (is_string($id) === false || $id === '') {
			// The schema requires an environment; hard validation refuses the row.
			return;
		}

		$decision = self::decide(row: $row, environment: $this->environment(id: $id));
		if ($decision['error'] !== null) {
			$event->setErrors(['message' => $decision['error']]);
			$event->stopPropagation();
			return;
		}

		if ($decision['patch'] !== []) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $decision['patch']));
		}
	}//end apply()

	/**
	 * Whether the object belongs to one of the guarded schemas.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool
	 */
	private function isGuarded(ObjectEntity $object): bool {
		$schemaId = $object->getSchema();
		if ($schemaId === null || $schemaId === '') {
			return false;
		}

		$key = (string) $schemaId;
		if (array_key_exists($key, $this->slugs) === false) {
			$this->slugs[$key] = null;
			try {
				$mapper            = $this->container->get('OCA\OpenRegister\Db\SchemaMapper');
				$this->slugs[$key] = $mapper->find($schemaId, [], _rbac: false, _multitenancy: false)->getSlug();
			} catch (Throwable $exception) {
				$this->container->get(LoggerInterface::class)->debug(
					'EnvironmentHealthRowGuard: schema not readable',
					['schema' => $key, 'exception' => $exception->getMessage()]
				);
			}
		}

		return in_array($this->slugs[$key], self::SCHEMAS, true);
	}//end isGuarded()

	/**
	 * The stored environment's data, or null when it cannot be found.
	 *
	 * @param string $id The environment uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function environment(string $id): ?array {
		try {
			$environment = $this->container->get(ObjectServiceInterface::class)->find(
				id: $id,
				options: new ObjectFindOptions(register: 'stackiq', schema: 'clientEnvironment'),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $exception) {
			$this->container->get(LoggerInterface::class)->info(
				'EnvironmentHealthRowGuard: environment not found',
				['environment' => $id, 'exception' => $exception->getMessage()]
			);
			return null;
		}

		if ($environment === null) {
			return null;
		}

		return (array) ($environment->getObject() ?? []);
	}//end environment()
}//end class
