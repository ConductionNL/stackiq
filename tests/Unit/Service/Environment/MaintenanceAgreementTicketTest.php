<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\Stackiq\Service\Environment\MaintenanceAgreementTicket;
use PHPUnit\Framework\TestCase;

/**
 * The rules between a planned environment window and its agreement ticket.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
 */
final class MaintenanceAgreementTicketTest extends TestCase {

	private const WINDOW = ['environment' => 'env-zuiddrecht', 'client' => 'client-zuiddrecht', 'status' => 'planned', 'title' => 'Nextcloud 33.0.2', 'startsAt' => '2026-12-20T02:00:00+01:00'];

	public function testAPlannedEnvironmentWindowWithoutTicketNeedsOne(): void {
		self::assertTrue(MaintenanceAgreementTicket::needsTicket(window: self::WINDOW));
	}

	public function testAWindowWithATicketNeedsNoSecond(): void {
		self::assertFalse(MaintenanceAgreementTicket::needsTicket(window: self::WINDOW + ['ticket' => 'ticket-1']));
	}

	public function testAProductWindowOrOneWithoutClientNeedsNone(): void {
		$product = self::WINDOW;
		unset($product['environment']);
		$noClient = self::WINDOW;
		$noClient['client'] = '';
		self::assertFalse(MaintenanceAgreementTicket::needsTicket(window: $product));
		self::assertFalse(MaintenanceAgreementTicket::needsTicket(window: $noClient));
	}

	public function testACancelledWindowNeedsNone(): void {
		self::assertFalse(MaintenanceAgreementTicket::needsTicket(window: ['status' => 'cancelled'] + self::WINDOW));
	}

	public function testTheTicketIsARequestOfTheClientThatNamesTheWindow(): void {
		$ticket = MaintenanceAgreementTicket::ticketData(window: self::WINDOW, windowUuid: 'window-1');

		self::assertSame('request', $ticket['ticketType']);
		self::assertSame('new', $ticket['status']);
		self::assertSame('client-zuiddrecht', $ticket['client']);
		self::assertSame('env-zuiddrecht', $ticket['environment']);
		self::assertSame('stackiq-maintenance', $ticket['externalSystem']);
		self::assertSame('window-1', $ticket['externalKey']);
		self::assertSame('Akkoord op onderhoud: Nextcloud 33.0.2 (2026-12-20T02:00:00+01:00)', $ticket['title']);
	}

	public function testTheWindowOfARequestIsItsExternalKeyOnlyForMaintenanceTickets(): void {
		self::assertSame('window-1', MaintenanceAgreementTicket::windowOf(request: ['externalSystem' => 'stackiq-maintenance', 'externalKey' => 'window-1']));
		self::assertNull(MaintenanceAgreementTicket::windowOf(request: ['externalSystem' => 'jira', 'externalKey' => 'SALES-12']));
		self::assertNull(MaintenanceAgreementTicket::windowOf(request: ['externalSystem' => 'stackiq-maintenance']));
	}

	public function testAPortalApprovalNamesItsRequest(): void {
		$message = ['ticketType' => 'interaction', 'channel' => 'portal', 'direction' => 'inbound', 'description' => 'Akkoord gegeven.', 'parentTicket' => 'ticket-1'];

		self::assertSame('ticket-1', MaintenanceAgreementTicket::approvedRequest(message: $message));
		self::assertNull(MaintenanceAgreementTicket::approvedRequest(message: ['description' => 'Kan het later?'] + $message));
		self::assertNull(MaintenanceAgreementTicket::approvedRequest(message: ['direction' => 'outbound'] + $message));
		self::assertNull(MaintenanceAgreementTicket::approvedRequest(message: ['parentTicket' => ''] + $message));
	}

	public function testTheAgreementCarriesTheMomentAndTheName(): void {
		$patch = MaintenanceAgreementTicket::agreedPatch(message: ['occurredAt' => '2026-12-18T09:12:00+01:00', 'reporterName' => 'Fatima El-Amrani'], now: '2026-12-18T09:13:00+01:00');

		self::assertSame(['agreement' => 'agreed', 'agreedAt' => '2026-12-18T09:12:00+01:00', 'agreedBy' => 'Fatima El-Amrani'], $patch);
	}

	public function testWithoutAMomentOrNameTheAgreementUsesNowAndNamesNobody(): void {
		$patch = MaintenanceAgreementTicket::agreedPatch(message: [], now: '2026-12-18T09:13:00+01:00');

		self::assertSame(['agreement' => 'agreed', 'agreedAt' => '2026-12-18T09:13:00+01:00'], $patch);
	}

	public function testAnotherTicketLinkedToAWaitingWindowAsksToMoveIt(): void {
		$window = ['agreement' => 'awaiting', 'ticket' => 'ticket-1'];

		self::assertTrue(MaintenanceAgreementTicket::asksToMove(window: $window, ticketUuid: 'ticket-2'));
		self::assertFalse(MaintenanceAgreementTicket::asksToMove(window: $window, ticketUuid: 'ticket-1'));
		self::assertFalse(MaintenanceAgreementTicket::asksToMove(window: ['agreement' => 'agreed'] + $window, ticketUuid: 'ticket-2'));
		self::assertFalse(MaintenanceAgreementTicket::asksToMove(window: ['agreement' => 'awaiting'], ticketUuid: 'ticket-2'));
	}

	public function testAMoveRequestChangesTheAnswerAndLinksTheTicketButNotTheDate(): void {
		$patch = MaintenanceAgreementTicket::moveRequestedPatch(ticketUuid: 'ticket-2');

		self::assertSame(['agreement' => 'move-requested', 'ticket' => 'ticket-2'], $patch);
	}

	public function testOnlyATicketOfTheWindowsOwnClientMayMoveIt(): void {
		$window = ['client' => 'client-a'];

		self::assertTrue(MaintenanceAgreementTicket::sameClient(window: $window, ticket: ['client' => 'client-a']));
		self::assertFalse(MaintenanceAgreementTicket::sameClient(window: $window, ticket: ['client' => 'client-b']));
		self::assertFalse(MaintenanceAgreementTicket::sameClient(window: $window, ticket: []));
		self::assertFalse(MaintenanceAgreementTicket::sameClient(window: [], ticket: []));
	}
}
