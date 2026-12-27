<?php

/**
 * Stackiq maintenance agreement listener.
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

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Stackiq\BackgroundJob\MaintenanceAgreementJob;
use OCA\Stackiq\Service\Environment\MaintenanceAgreementTicket;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Queues the agreement work after a write (ADR-078, design D3): a planned
 * environment window without a ticket gets one, and a client's approval of a
 * request in pipelinq is written back onto its window. Nothing is written here.
 *
 * @spec openspec/changes/maintenance-agreement-ticket/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
 *
 * @template-implements IEventListener<Event>
 */
class MaintenanceAgreementListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ObjectTypeLocatorInterface $locator The schema id of maintenanceWindow.
	 * @param IJobList                   $jobList Where the work is queued.
	 * @param LoggerInterface            $logger  The logger.
	 */
	public function __construct(
		private readonly ObjectTypeLocatorInterface $locator,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Queue the work for a saved window or a new approval message.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MaintenanceAgreementTicket holds the pure rules.
	 *
	 * @spec openspec/changes/maintenance-agreement-ticket/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
	 */
	#[Override]
	public function handle(Event $event): void {
		$object = null;
		if ($event instanceof ObjectCreatedEvent) {
			$object = $event->getObject();
		}

		if ($event instanceof ObjectUpdatedEvent) {
			$object = $event->getNewObject();
		}

		if ($object === null) {
			return;
		}

		try {
			$data = (array) ($object->getObject() ?? []);
			if ($this->isWindow(schema: $object->getSchema()) === true) {
				if (MaintenanceAgreementTicket::needsTicket(window: $data) === true) {
					$this->jobList->add(MaintenanceAgreementJob::class, ['kind' => MaintenanceAgreementJob::OPEN, 'window' => (string) $object->getUuid()]);
				}

				return;
			}

			$request = MaintenanceAgreementTicket::approvedRequest(message: $data);
			if ($event instanceof ObjectCreatedEvent && $request !== null) {
				$message = ['occurredAt' => ($data['occurredAt'] ?? null), 'reporterName' => ($data['reporterName'] ?? null)];
				$this->jobList->add(MaintenanceAgreementJob::class, ['kind' => MaintenanceAgreementJob::AGREED, 'request' => $request, 'message' => $message]);
			}
		} catch (Throwable $e) {
			$context = ['uuid' => $object->getUuid(), 'error' => $e->getMessage()];
			$this->logger->error('MaintenanceAgreementListener: could not queue the agreement work', $context);
		}
	}//end handle()

	/**
	 * Whether the object's schema is the maintenance window's.
	 *
	 * @param string|null $schema The object's schema id.
	 *
	 * @return bool
	 */
	private function isWindow(?string $schema): bool {
		$schemaId = $this->locator->getSchemaIdForObjectType('maintenanceWindow');
		return $schemaId !== null && (int) $schema === $schemaId;
	}//end isWindow()
}//end class
