<?php

/**
 * Stackiq environment availability listener.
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

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Stackiq\BackgroundJob\AvailabilityDayJob;
use OCA\Stackiq\Service\Environment\AvailabilityRollup;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Keeps the day counters on a workplace check and, when the first result of a
 * new date arrives, queues the availabilityDay of the day before (design D2).
 * The day is written by AvailabilityDayJob, deferred.
 *
 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
 *
 * @template-implements IEventListener<Event>
 */
class EnvironmentAvailabilityListener implements IEventListener {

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
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Count a new result of a workplace check.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatingEvent) === false && ($event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		[$object, $old] = $this->objectAndOld(event: $event);
		if ($this->slugOf(schemaId: $object->getSchema()) !== 'environmentCheck') {
			return;
		}

		$new      = array_merge((array) ($object->getObject() ?? []), $event->getModifiedData());
		$decision = (new AvailabilityRollup())->count(old: $old, new: $new);
		if ($decision['patch'] !== []) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $decision['patch']));
		}

		if ($decision['closed'] !== null) {
			$this->queue(check: $new, closed: $decision['closed']);
		}
	}//end handle()

	/**
	 * The object being written and the stored data ([] on a create).
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event The pre-save event.
	 *
	 * @return array{0: \OCA\OpenRegister\Db\ObjectEntity, 1: array<string, mixed>}
	 */
	private function objectAndOld(ObjectCreatingEvent|ObjectUpdatingEvent $event): array {
		if ($event instanceof ObjectCreatingEvent) {
			return [$event->getObject(), []];
		}

		return [$event->getNewObject(), (array) ($event->getOldObject()?->getObject() ?? [])];
	}//end objectAndOld()

	/**
	 * Queue the write of a closed day for the check's environment.
	 *
	 * @param array<string, mixed> $check  The check as it will be stored.
	 * @param array<string, mixed> $closed The closed day.
	 *
	 * @return void
	 */
	private function queue(array $check, array $closed): void {
		$environment = ($check['environment'] ?? null);
		if (is_string($environment) === false || $environment === '') {
			return;
		}

		$client = null;
		if (is_string($check['client'] ?? null) === true) {
			$client = $check['client'];
		}

		$this->container->get(IJobList::class)->add(
			AvailabilityDayJob::class,
			['environment' => $environment, 'client' => $client, 'closed' => $closed]
		);
	}//end queue()

	/**
	 * The slug of a schema id, or null when it cannot be read.
	 *
	 * @param mixed $schemaId The schema id.
	 *
	 * @return string|null
	 */
	private function slugOf(mixed $schemaId): ?string {
		if ($schemaId === null || $schemaId === '') {
			return null;
		}

		$key = (string) $schemaId;
		if (array_key_exists($key, $this->slugs) === false) {
			$this->slugs[$key] = null;
			try {
				$mapper            = $this->container->get('OCA\OpenRegister\Db\SchemaMapper');
				$this->slugs[$key] = $mapper->find($schemaId, [], _rbac: false, _multitenancy: false)->getSlug();
			} catch (Throwable $exception) {
				$this->container->get(LoggerInterface::class)->debug(
					'EnvironmentAvailabilityListener: schema not readable',
					['schema' => $key, 'exception' => $exception->getMessage()]
				);
			}
		}

		return $this->slugs[$key];
	}//end slugOf()
}//end class
