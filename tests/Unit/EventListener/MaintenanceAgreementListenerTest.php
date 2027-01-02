<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\Stackiq\BackgroundJob\MaintenanceAgreementJob;
use OCA\Stackiq\EventListener\MaintenanceAgreementListener;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The listener only queues the agreement work, for a planned window or a portal approval.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
 */
final class MaintenanceAgreementListenerTest extends TestCase {

	private function entity(string $schema, string $uuid, array $data): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getSchema')->willReturn($schema);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getObject')->willReturn($data);
		return $entity;
	}

	private function listener(IJobList $jobs): MaintenanceAgreementListener {
		$locator = $this->createMock(ObjectTypeLocatorInterface::class);
		$locator->method('getSchemaIdForObjectType')->willReturn(42);
		return new MaintenanceAgreementListener($locator, $jobs, $this->createMock(LoggerInterface::class));
	}

	public function testAPlannedEnvironmentWindowQueuesItsTicket(): void {
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects(self::once())->method('add')->with(MaintenanceAgreementJob::class, ['kind' => 'open', 'window' => 'window-1']);

		$window = ['environment' => 'env-1', 'client' => 'client-1', 'status' => 'planned'];
		$this->listener($jobs)->handle(new ObjectCreatedEvent($this->entity('42', 'window-1', $window)));
	}

	public function testAWindowWithATicketQueuesNothing(): void {
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects(self::never())->method('add');

		$window = ['environment' => 'env-1', 'client' => 'client-1', 'status' => 'planned', 'ticket' => 'ticket-1'];
		$this->listener($jobs)->handle(new ObjectCreatedEvent($this->entity('42', 'window-1', $window)));
	}

	public function testAPortalApprovalQueuesTheWriteBack(): void {
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects(self::once())->method('add')->with(
			MaintenanceAgreementJob::class,
			['kind' => 'agreed', 'request' => 'ticket-1', 'message' => ['occurredAt' => '2026-12-18T09:12:00+01:00', 'reporterName' => null]]
		);

		$message = ['ticketType' => 'interaction', 'channel' => 'portal', 'direction' => 'inbound', 'description' => 'Akkoord gegeven.', 'parentTicket' => 'ticket-1', 'occurredAt' => '2026-12-18T09:12:00+01:00'];
		$this->listener($jobs)->handle(new ObjectCreatedEvent($this->entity('7', 'message-1', $message)));
	}

	public function testAnOrdinaryMessageQueuesNothing(): void {
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects(self::never())->method('add');

		$message = ['ticketType' => 'interaction', 'channel' => 'portal', 'direction' => 'inbound', 'description' => 'Kan het later?', 'parentTicket' => 'ticket-1'];
		$this->listener($jobs)->handle(new ObjectCreatedEvent($this->entity('7', 'message-1', $message)));
	}

	public function testANewTicketLinkedToAWindowQueuesTheMoveCheck(): void {
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects(self::once())->method('add')->with(MaintenanceAgreementJob::class, ['kind' => 'move', 'ticket' => 'ticket-2']);

		$ticket = ['ticketType' => 'request', 'channel' => 'portal', 'externalSystem' => 'stackiq-maintenance', 'externalKey' => 'window-1'];
		$this->listener($jobs)->handle(new ObjectCreatedEvent($this->entity('7', 'ticket-2', $ticket)));
	}
}
