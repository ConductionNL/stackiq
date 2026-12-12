<?php

/**
 * Maintenance Recipients Listener.
 *
 * When a supplier announces a maintenance window, queues the job that records
 * the owners of every usage of the product on it, so the schema's
 * notification rules can reach them. The listener only queues: reading the
 * usages and writing the window happen in the background job, off the
 * supplier's request (ADR-078).
 *
 * @category  EventListener
 * @package   OCA\Stackiq\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\EventListener;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\Stackiq\BackgroundJob\MaintenanceRecipientsJob;
use OCA\Stackiq\Kernel\Contracts\MaintenanceRecipientServiceInterface;
use OCA\Stackiq\Service\MaintenanceRecipientService;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Queues the owner resolution for a newly created maintenance window.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-006-an-environment-window-records-the-clients-answer-through-a-ticket
 */
class MaintenanceRecipientsListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param MaintenanceRecipientServiceInterface $recipients The schema check.
	 * @param IJobList                    $jobList    The background job list.
	 * @param LoggerInterface             $logger     The logger.
	 */
	public function __construct(
		private readonly MaintenanceRecipientServiceInterface $recipients,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an object created event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function handle(Event $event): void {
		if (($event instanceof ObjectCreatedEvent) === false) {
			return;
		}

		$object = $event->getObject();
		try {
			$this->queueOwnerResolution(object: $object);
		} catch (\Throwable $e) {
			$this->logger->error(
				'MaintenanceRecipientsListener: could not queue the owner resolution',
				['uuid' => $object->getUuid(), 'error' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Queue the owner resolution when the object is a maintenance window.
	 *
	 * @param ObjectEntityInterface $object The created object.
	 *
	 * @return void
	 */
	private function queueOwnerResolution(ObjectEntityInterface $object): void {
		if ($this->recipients->isMaintenanceWindow(object: $object) === false) {
			return;
		}

		// A window on one client environment is told through the portal and its ticket, not to usage owners (REQ-MSR-006).
		if (MaintenanceRecipientService::isEnvironmentWindow(data: (array) $object->getObject()) === true) {
			return;
		}

		$this->jobList->add(
			MaintenanceRecipientsJob::class,
			[
				'uuid'     => $object->getUuid(),
				'register' => $object->getRegister(),
				'schema'   => $object->getSchema(),
			]
		);
	}//end queueOwnerResolution()
}//end class
