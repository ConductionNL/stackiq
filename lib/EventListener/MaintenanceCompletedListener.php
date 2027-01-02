<?php

/**
 * Stackiq maintenance completed listener.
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

use DateTimeInterface;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Stackiq\BackgroundJob\EnvironmentEventsJob;
use OCA\Stackiq\Service\Environment\MaintenanceCompletedEvent;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * When an environment maintenance window is set to completed, queues its
 * `maintenance-completed` event for the environment's change log; the write
 * runs deferred in EnvironmentEventsJob.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-008-a-completed-environment-window-is-logged
 *
 * @template-implements IEventListener<Event>
 */
class MaintenanceCompletedListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ObjectTypeLocatorInterface $locator The schema lookups.
	 * @param IJobList                   $jobList Queues the write.
	 * @param ITimeFactory               $time    The clock.
	 * @param LoggerInterface            $logger  The logger.
	 */
	public function __construct(
		private readonly ObjectTypeLocatorInterface $locator,
		private readonly IJobList $jobList,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an OpenRegister object update.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-008-a-completed-environment-window-is-logged
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return;
		}

		$new = $event->getNewObject();
		try {
			$this->queueCompleted(event: $event, new: $new);
		} catch (Throwable $e) {
			$context = ['uuid' => $new->getUuid(), 'error' => $e->getMessage()];
			$this->logger->error('MaintenanceCompletedListener: could not queue the maintenance-completed event', $context);
		}//end try
	}//end handle()

	/**
	 * Queue the environment events when a maintenance window has just completed.
	 *
	 * @param ObjectUpdatedEvent $event The update.
	 * @param object             $new   The updated object.
	 *
	 * @return void
	 */
	private function queueCompleted(ObjectUpdatedEvent $event, object $new): void {
		$schemaId = $this->locator->getSchemaIdForObjectType('maintenanceWindow');
		if ($schemaId === null || ((int) $new->getSchema()) !== $schemaId) {
			return;
		}

		$data    = $new->getObject();
		$payload = $this->completion(event: $event, data: $data);
		if ($payload === null) {
			return;
		}

		$arguments = ['environment' => $data['environment'], 'client' => self::clientOf(data: $data), 'events' => [$payload]];
		$this->jobList->add(EnvironmentEventsJob::class, $arguments);
	}//end queueCompleted()

	/**
	 * The completion event, or null when the update did not complete a window.
	 *
	 * @param ObjectUpdatedEvent   $event The update.
	 * @param array<string, mixed> $data  The updated object's data.
	 *
	 * @return array<string, mixed>|null
	 */
	private function completion(ObjectUpdatedEvent $event, array $data): ?array {
		$old    = $event->getOldObject();
		$before = [];
		if ($old !== null) {
			$before = $old->getObject();
		}

		return (new MaintenanceCompletedEvent())->for(
			old: $before,
			new: $data,
			now: $this->time->getDateTime()->format(DateTimeInterface::ATOM)
		);
	}//end completion()

	/**
	 * The window's client uuid, or null when it names none.
	 *
	 * @param array<string, mixed> $data The window's data.
	 *
	 * @return string|null
	 */
	private static function clientOf(array $data): ?string {
		if (is_string($data['client'] ?? null) === true) {
			return $data['client'];
		}

		return null;
	}//end clientOf()
}//end class
