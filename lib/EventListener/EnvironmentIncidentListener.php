<?php

/**
 * Stackiq environment incident listener.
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

use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Stackiq\BackgroundJob\EnvironmentEventsJob;
use OCA\Stackiq\Service\Environment\IncidentTransition;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns consecutive failed workplace results into an incident event on the
 * environment, and adds its duration when the check passes again (design D5).
 * The check keeps failingSince and incidentEvent; the event is written by
 * EnvironmentEventsJob, deferred.
 *
 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-004-an-outage-is-logged-as-an-incident-event
 *
 * @template-implements IEventListener<Event>
 */
class EnvironmentIncidentListener implements IEventListener {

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
	 * Apply the transition to an updating workplace check.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatingEvent) === false) {
			return;
		}

		$object = $event->getNewObject();
		if ($this->slugOf(schemaId: $object->getSchema()) !== 'environmentCheck') {
			return;
		}

		$old      = (array) ($event->getOldObject()?->getObject() ?? []);
		$new      = array_merge((array) ($object->getObject() ?? []), $event->getModifiedData());
		$decision = (new IncidentTransition())->decide(old: $old, new: $new, eventId: self::uuid());
		if ($decision['patch'] !== []) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $decision['patch']));
		}

		$environment = $new['environment'] ?? null;
		if ($decision['event'] === null || is_string($environment) === false || $environment === '') {
			return;
		}

		$client = null;
		if (is_string($new['client'] ?? null) === true) {
			$client = $new['client'];
		}

		$this->container->get(IJobList::class)->add(
			EnvironmentEventsJob::class,
			['environment' => $environment, 'client' => $client, 'events' => [$decision['event']]]
		);
	}//end handle()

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
					'EnvironmentIncidentListener: schema not readable',
					['schema' => $key, 'exception' => $exception->getMessage()]
				);
			}
		}

		return $this->slugs[$key];
	}//end slugOf()

	/**
	 * A random version 4 uuid for a new incident event.
	 *
	 * @return string
	 */
	public static function uuid(): string {
		$bytes    = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}//end uuid()
}//end class
