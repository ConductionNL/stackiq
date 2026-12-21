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
			$schemaId = $this->locator->getSchemaIdForObjectType('maintenanceWindow');
			if ($schemaId === null || ((int) $new->getSchema()) !== $schemaId) {
				return;
			}

			$old    = $event->getOldObject();
			$before = [];
			if ($old !== null) {
				$before = $old->getObject();
			}

			$data    = $new->getObject();
			$payload = (new MaintenanceCompletedEvent())->for(
				old: $before,
				new: $data,
				now: $this->time->getDateTime()->format(DateTimeInterface::ATOM)
			);
			if ($payload === null) {
				return;
			}

			$client = null;
			if (is_string($data['client'] ?? null) === true) {
				$client = $data['client'];
			}

			$this->jobList->add(
				EnvironmentEventsJob::class,
				['environment' => $data['environment'], 'client' => $client, 'events' => [$payload]]
			);
		} catch (Throwable $e) {
			$context = ['uuid' => $new->getUuid(), 'error' => $e->getMessage()];
			$this->logger->error('MaintenanceCompletedListener: could not queue the maintenance-completed event', $context);
		}//end try
	}//end handle()
}//end class
