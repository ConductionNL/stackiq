<?php

/**
 * Stackiq availability day writer.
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
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes availabilityDay rows from closed days of workplace checks, and closes
 * the day of a check that got no result on a later date (design D2). Writes
 * as the system: the day carries the environment's client, read from the check.
 *
 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
 */
class AvailabilityDayWriter {

	public const REGISTER = 'stackiq';

	public const CHECK = 'environmentCheck';

	public const DAY = 'availabilityDay';

	public const EVENT = 'environmentEvent';

	/**
	 * The most rows read in one search.
	 */
	private const LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container, for OpenRegister's services.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write (or rewrite) the availabilityDay of one closed day.
	 *
	 * @param string               $environment The environment's uuid.
	 * @param string|null          $client      The environment's client.
	 * @param array<string, mixed> $closed      The closed day from AvailabilityRollup.
	 *
	 * @return boolean True when a day was written.
	 *
	 * @throws Throwable When OpenRegister refuses or fails the write; the job decides whether to retry.
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public function write(string $environment, ?string $client, array $closed): bool {
		$service = $this->objectService();
		$date    = self::closedDate(closed: $closed);
		if ($service === null || $date === null) {
			return false;
		}

		$service->saveObject(
			object: $this->dayRecord(owner: ['environment' => $environment, 'client' => $client], closed: $closed),
			options: $this->dayOptions(environment: $environment, date: $date),
			_rbac: false,
			_multitenancy: false
		);

		return true;
	}//end write()

	/**
	 * The date of a closed day that has samples to write, or null when there is nothing to write.
	 *
	 * @param array<string, mixed> $closed The closed day from AvailabilityRollup.
	 *
	 * @return string|null The day (Y-m-d), or null.
	 */
	private static function closedDate(array $closed): ?string {
		$date = ($closed['date'] ?? null);
		if (is_string($date) === false || $date === '' || (int) ($closed['samples'] ?? 0) <= 0) {
			return null;
		}

		return $date;
	}//end closedDate()

	/**
	 * The availabilityDay object of one closed day, with the environment's incidents counted in.
	 *
	 * @param array{environment: string, client: string|null} $owner  The environment's uuid and its client.
	 * @param array<string, mixed>                            $closed The closed day from AvailabilityRollup.
	 *
	 * @return array<string, mixed> The object to save.
	 */
	private function dayRecord(array $owner, array $closed): array {
		$environment = $owner['environment'];
		$client      = $owner['client'];
		$events = $this->rows(schema: self::EVENT, filters: ['environment' => $environment, 'type' => 'incident']);
		$day    = (new AvailabilityRollup())->day(closed: $closed, incidents: $events) + ['environment' => $environment];
		if ($client !== null && $client !== '') {
			$day['client'] = $client;
		}

		return $day;
	}//end dayRecord()

	/**
	 * The save options of one availabilityDay: its schema, and the uuid when the day is rewritten.
	 *
	 * @param string $environment The environment's uuid.
	 * @param string $date        The day (Y-m-d).
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function dayOptions(string $environment, string $date): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: self::REGISTER, schema: self::DAY),
			uuid: $this->dayUuid(environment: $environment, date: $date)
		);
	}//end dayOptions()

	/**
	 * The uuid of the availabilityDay already stored for this environment and date.
	 *
	 * @param string $environment The environment's uuid.
	 * @param string $date        The day (Y-m-d).
	 *
	 * @return string|null The uuid, or null when the day is new.
	 */
	private function dayUuid(string $environment, string $date): ?string {
		$existing = $this->rows(schema: self::DAY, filters: ['environment' => $environment, 'date' => $date]);
		if ($existing !== [] && is_string($existing[0]['id'] ?? null) === true) {
			return $existing[0]['id'];
		}

		return null;
	}//end dayUuid()

	/**
	 * Close the counted day of every workplace check that got no result after it.
	 *
	 * @param string $today Today's date (Y-m-d, UTC).
	 *
	 * @return integer The number of days written.
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public function closeStale(string $today): int {
		$service = $this->objectService();
		if ($service === null) {
			return 0;
		}

		$written = 0;
		foreach ($this->entities(schema: self::CHECK, filters: ['service' => IncidentTransition::SERVICE]) as $entity) {
			if ($this->closeOne(entity: $entity, today: $today) === true) {
				$written++;
			}
		}

		return $written;
	}//end closeStale()

	/**
	 * Close the counted day of one workplace check and reset its counters.
	 *
	 * @param object $entity The check entity.
	 * @param string $today  Today's date (Y-m-d, UTC).
	 *
	 * @return boolean True when a day was written.
	 */
	private function closeOne(object $entity, string $today): bool {
		$check  = (array) ($entity->getObject() ?? []);
		$closed = (new AvailabilityRollup())->stale(check: $check, today: $today);
		$env    = ($check['environment'] ?? null);
		if ($closed === null || is_string($env) === false || $env === '') {
			return false;
		}

		try {
			$this->write(environment: $env, client: $this->clientOf(check: $check), closed: $closed);
			return $this->resetCounters(entity: $entity, check: $check);
		} catch (Throwable $e) {
			$this->logCloseFailure(context: ['check' => (string) $entity->getUuid(), 'date' => (string) $closed['date']], error: $e);
			return false;
		}
	}//end closeOne()

	/**
	 * Log that the day of a check could not be closed.
	 *
	 * @param array{check: string, date: string} $context The check's uuid and the day that was being closed.
	 * @param Throwable                          $error   What went wrong.
	 *
	 * @return void
	 */
	private function logCloseFailure(array $context, Throwable $error): void {
		$this->logger->error(
			'AvailabilityDayWriter: could not close the day of a check',
			$context + ['error' => $error->getMessage()]
		);
	}//end logCloseFailure()

	/**
	 * The client a check belongs to, when it names one.
	 *
	 * @param array<string, mixed> $check The check's data.
	 *
	 * @return string|null The client, or null.
	 */
	private function clientOf(array $check): ?string {
		if (is_string($check['client'] ?? null) === true) {
			return $check['client'];
		}

		return null;
	}//end clientOf()

	/**
	 * Save a check back with its counters emptied.
	 *
	 * @param object               $entity The check entity.
	 * @param array<string, mixed> $check  The check's data.
	 *
	 * @return boolean True when the check was saved.
	 */
	private function resetCounters(object $entity, array $check): bool {
		$service = $this->objectService();
		if ($service === null) {
			return false;
		}

		$service->saveObject(
			object: array_merge($check, AvailabilityRollup::EMPTY_COUNTERS),
			options: self::entityOptions(entity: $entity),
			_rbac: false,
			_multitenancy: false
		);

		return true;
	}//end resetCounters()

	/**
	 * The save options that write an entity back in place: its register, schema and uuid.
	 *
	 * @param object $entity The entity.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private static function entityOptions(object $entity): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $entity->getRegister(), schema: $entity->getSchema()),
			uuid: $entity->getUuid()
		);
	}//end entityOptions()

	/**
	 * Rows of one schema matching the filters, each with its uuid as id.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Property filters.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(string $schema, array $filters): array {
		$rows = [];
		foreach ($this->entities(schema: $schema, filters: $filters) as $entity) {
			$rows[] = (array) ($entity->getObject() ?? []) + ['id' => $entity->getUuid()];
		}

		return $rows;
	}//end rows()

	/**
	 * Objects of one schema matching the filters, read as the system.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Property filters.
	 *
	 * @return list<ObjectEntityInterface>
	 */
	private function entities(string $schema, array $filters): array {
		$result = $this->search(schema: $schema, filters: $filters);
		if (is_array($result) === false) {
			return [];
		}

		$entities = [];
		foreach ((array) ($result['results'] ?? $result) as $row) {
			if ($row instanceof ObjectEntityInterface) {
				$entities[] = $row;
			}
		}

		return $entities;
	}//end entities()

	/**
	 * What OpenRegister answers to a search of one schema, read as the system; null when it is not there or fails.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Property filters.
	 *
	 * @return mixed The search result, or null.
	 */
	private function search(string $schema, array $filters): mixed {
		$service = $this->objectService();
		if ($service === null) {
			return null;
		}

		$query = ['@self' => ['register' => self::REGISTER, 'schema' => $schema], '_limit' => self::LIMIT] + $filters;
		try {
			return $service->searchObjects(query: $query, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->warning('AvailabilityDayWriter: could not read '.$schema, ['error' => $e->getMessage()]);
			return null;
		}
	}//end search()

	/**
	 * OpenRegister's object service, or null when OpenRegister is not there.
	 *
	 * @return ObjectServiceInterface|null
	 */
	private function objectService(): ?ObjectServiceInterface {
		try {
			return $this->container->get(ObjectServiceInterface::class);
		} catch (Throwable $e) {
			$this->logger->warning('AvailabilityDayWriter: OpenRegister is not available', ['error' => $e->getMessage()]);
			return null;
		}
	}//end objectService()
}//end class
