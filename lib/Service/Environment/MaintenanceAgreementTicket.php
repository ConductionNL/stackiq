<?php

/**
 * Stackiq maintenance agreement ticket rules.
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

/**
 * The pure rules between a planned environment maintenance window and the
 * pipelinq request ticket the client agrees on (design D1, D2).
 *
 * A ticket names its window through pipelinq's generic `externalSystem` and
 * `externalKey` fields, so pipelinq needs no stackiq field and the pair is
 * also the key that keeps one ticket per window.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
 */
final class MaintenanceAgreementTicket {

	/**
	 * The `externalSystem` value of a maintenance agreement ticket.
	 *
	 * @var string
	 */
	public const SYSTEM = 'stackiq-maintenance';

	/**
	 * The words pipelinq files when the client agrees (PortalTicketApprove::WORDS).
	 *
	 * @var string
	 */
	public const APPROVAL_WORDS = 'Akkoord gegeven.';

	/**
	 * The fixed fields of an agreement ticket: a portal request, created new.
	 *
	 * @var array<string, string>
	 */
	private const REQUEST = [
		'ticketType'     => 'request',
		'status'         => 'new',
		'channel'        => 'portal',
		'description'    => 'We hebben onderhoud aan je omgeving gepland. Geef akkoord of vraag om het te verplaatsen.',
		'externalSystem' => self::SYSTEM,
	];

	/**
	 * The shape of pipelinq's approval message: an inbound portal interaction with the approval words.
	 *
	 * @var array<string, string>
	 */
	private const APPROVAL = [
		'ticketType'  => 'interaction',
		'channel'     => 'portal',
		'direction'   => 'inbound',
		'description' => self::APPROVAL_WORDS,
	];

	/**
	 * The longest ticket title pipelinq stores.
	 *
	 * @var integer
	 */
	private const MAX_TITLE = 255;

	/**
	 * Whether this window is a planned environment window for a client without a ticket yet.
	 *
	 * @param array<string, mixed> $window The window's data.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
	 */
	public static function needsTicket(array $window): bool {
		foreach (['environment', 'client'] as $field) {
			if (self::text(value: ($window[$field] ?? null)) === '') {
				return false;
			}
		}

		if (($window['status'] ?? 'planned') !== 'planned') {
			return false;
		}

		return self::text(value: ($window['ticket'] ?? null)) === '';
	}//end needsTicket()

	/**
	 * The pipelinq request ticket for a window: a request of the window's client that waits for it.
	 *
	 * @param array<string, mixed> $window     The window's data.
	 * @param string               $windowUuid The window's uuid.
	 *
	 * @return array<string, mixed> The ticket's data, created as `new` and moved to `awaiting_customer`.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
	 */
	public static function ticketData(array $window, string $windowUuid): array {
		return self::REQUEST + [
			'client'         => self::text(value: ($window['client'] ?? null)),
			'environment'    => self::text(value: ($window['environment'] ?? null)),
			'title'          => mb_substr('Akkoord op onderhoud: '.self::title(window: $window), 0, self::MAX_TITLE),
			'externalKey'    => $windowUuid,
		];
	}//end ticketData()

	/**
	 * The window's title with its start, as the ticket names it.
	 *
	 * @param array<string, mixed> $window The window's data.
	 *
	 * @return string
	 */
	private static function title(array $window): string {
		$title = trim(self::text(value: ($window['title'] ?? null)));
		if ($title === '') {
			$title = 'Gepland onderhoud';
		}

		$startsAt = self::text(value: ($window['startsAt'] ?? null));
		if ($startsAt === '') {
			return $title;
		}

		return $title.' ('.$startsAt.')';
	}//end title()

	/**
	 * The window a request ticket was opened for, or null when it is not a maintenance agreement ticket.
	 *
	 * @param array<string, mixed> $request The request ticket's data.
	 *
	 * @return string|null The window's uuid.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
	 */
	public static function windowOf(array $request): ?string {
		if (($request['externalSystem'] ?? null) !== self::SYSTEM) {
			return null;
		}

		$key = self::text(value: ($request['externalKey'] ?? null));
		if ($key === '') {
			return null;
		}

		return $key;
	}//end windowOf()

	/**
	 * The request a pipelinq message agrees to, or null when the message is no portal approval.
	 *
	 * @param array<string, mixed> $message The new ticket's data.
	 *
	 * @return string|null The request's uuid.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
	 */
	public static function approvedRequest(array $message): ?string {
		foreach (self::APPROVAL as $field => $value) {
			if (($message[$field] ?? null) !== $value) {
				return null;
			}
		}

		$parent = self::text(value: ($message['parentTicket'] ?? null));
		if ($parent === '') {
			return null;
		}

		return $parent;
	}//end approvedRequest()

	/**
	 * The window patch for a ticket that asks to move it: only the answer changes, the date stays with staff.
	 *
	 * @param string $ticketUuid The ticket that asks to move the window.
	 *
	 * @return array<string, string> The patch.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-006-an-environment-window-records-the-clients-answer-through-a-ticket
	 */
	public static function moveRequestedPatch(string $ticketUuid): array {
		return ['agreement' => 'move-requested', 'ticket' => $ticketUuid];
	}//end moveRequestedPatch()

	/**
	 * Whether a ticket linked to the window is a client's ask to move it, not the agreement request itself.
	 *
	 * @param array<string, mixed> $window     The window's data.
	 * @param string               $ticketUuid The ticket linked to the window.
	 *
	 * @return bool True while the window awaits the answer and the ticket is another one than its own.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-006-an-environment-window-records-the-clients-answer-through-a-ticket
	 */
	public static function asksToMove(array $window, string $ticketUuid): bool {
		$own = self::text(value: ($window['ticket'] ?? null));
		return ($window['agreement'] ?? null) === 'awaiting' && $own !== '' && $own !== $ticketUuid;
	}//end asksToMove()

	/**
	 * Whether a ticket belongs to the same client as the window, so only the window's own client can move it.
	 *
	 * @param array<string, mixed> $window The window's data.
	 * @param array<string, mixed> $ticket The ticket's data.
	 *
	 * @return bool True when both name the same, non-empty client.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-006-an-environment-window-records-the-clients-answer-through-a-ticket
	 */
	public static function sameClient(array $window, array $ticket): bool {
		$client = self::text(value: ($window['client'] ?? null));
		return $client !== '' && $client === self::text(value: ($ticket['client'] ?? null));
	}//end sameClient()

	/**
	 * The window patch for an approval: agreed, when, and by whom when the message names a person.
	 *
	 * @param array<string, mixed> $message The approval message's data.
	 * @param string               $now     The current time, used when the message has no moment.
	 *
	 * @return array<string, string> The patch.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
	 */
	public static function agreedPatch(array $message, string $now): array {
		$agreedAt = self::text(value: ($message['occurredAt'] ?? null));
		if ($agreedAt === '') {
			$agreedAt = $now;
		}

		$patch = ['agreement' => 'agreed', 'agreedAt' => $agreedAt];
		$name  = trim(self::text(value: ($message['reporterName'] ?? null)));
		if ($name !== '') {
			$patch['agreedBy'] = mb_substr($name, 0, 255);
		}

		return $patch;
	}//end agreedPatch()

	/**
	 * A value as a string, or '' when it is not one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return $value;
	}//end text()
}//end class
