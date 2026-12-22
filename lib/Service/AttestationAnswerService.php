<?php

/**
 * Answers confirmation requests: confirm, corrected by an edit, overdue.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 * @spec      openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use DateTimeZone;
use DomainException;
use OCA\Stackiq\Kernel\Contracts\AttestationAnswerServiceInterface;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OutOfBoundsException;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use UnexpectedValueException;

/**
 * The three ways a request is answered (landscape-owner-attestation D3).
 *
 * Confirm: the request's own assignee sets the entry's `lastConfirmedAt`
 * through a normal save under their own rights, then the request reads
 * confirmed. Corrected: when the assignee saves the entry themselves, their
 * open request for it reads corrected and the entry's `lastConfirmedAt` is
 * set. Overdue: a pending request past its deadline reads overdue; nothing
 * else moves. Each answer updates the round's `answeredCount`. Requests and
 * rounds are written without RBAC: the assignee check, or the job, stands in.
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
 */
class AttestationAnswerService implements AttestationAnswerServiceInterface {

	/**
	 * The statuses a request can still be answered in.
	 */
	public const OPEN = ['pending', 'overdue'];

	/**
	 * The statuses that count as answered.
	 */
	public const ANSWERED = ['confirmed', 'corrected'];

	/**
	 * Fields a save writes by itself (the confirmation, the derived scores and
	 * stamps, the metadata). A save that changes only these is no correction.
	 */
	public const DERIVED_FIELDS = [
		'lastConfirmedAt',
		'qualityScore',
		'qualityStatus',
		'bbnLevel',
		'classifiedAt',
		'classifiedBy',
		'@self',
		'id',
		'uuid',
		'updated',
		'created',
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectTypeLocatorInterface $locator   Register and schema per object type.
	 * @param ContainerInterface         $container Resolves OpenRegister's ObjectService.
	 * @param ITimeFactory               $time      The clock.
	 * @param LoggerInterface            $logger    The logger.
	 */
	public function __construct(
		private readonly ObjectTypeLocatorInterface $locator,
		private readonly ContainerInterface $container,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
		$this->objects = new AttestationObjects(locator: $this->locator, container: $this->container);
	}//end __construct()

	/**
	 * Reads and writes the attestation requests, rounds and entries in OpenRegister.
	 *
	 * @var AttestationObjects
	 */
	private readonly AttestationObjects $objects;

	/**
	 * Confirm a request: the entry's lastConfirmedAt is now and the request reads confirmed.
	 *
	 * @param string $requestId The request id.
	 * @param string $uid       The signed-in user.
	 *
	 * @return array<string, mixed> The confirmed request.
	 *
	 * @throws OutOfBoundsException      When the request or its entry does not exist.
	 * @throws DomainException           When the user is not the request's assignee.
	 * @throws UnexpectedValueException  When the request was already answered.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	#[Override]
	public function confirm(string $requestId, string $uid): array {
		$this->objects->objectService();
		$request = $this->findRequest(requestId: $requestId);
		$this->assertCanAnswer(request: $request, uid: $uid);

		$now = $this->now();
		$this->confirmEntry(request: $request, now: $now);

		$request['status']      = 'confirmed';
		$request['respondedAt'] = $now;
		$saved = $this->objects->save(type: 'attestationRequest', object: $request, uuid: $requestId);
		$this->recount(roundId: (string) ($request['round'] ?? ''));

		return $saved;
	}//end confirm()

	/**
	 * Only the owner a request was sent to may answer it, and only once.
	 *
	 * @param array<string, mixed> $request The attestation request.
	 * @param string               $uid     The user answering.
	 *
	 * @return void
	 *
	 * @throws DomainException When the user is not the owner the request was sent to.
	 * @throws UnexpectedValueException When the request was already answered.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	private function assertCanAnswer(array $request, string $uid): void {
		if ($uid === '' || (string) ($request['assigneeUserId'] ?? '') !== $uid) {
			throw new DomainException('Only the owner this request was sent to can answer it');
		}

		if (self::isOpen(request: $request) === false) {
			throw new UnexpectedValueException('This request was already answered');
		}
	}//end assertCanAnswer()

	/**
	 * The assignee saved the entry themselves: their open requests for it read corrected.
	 *
	 * The entry's lastConfirmedAt is set when at least one request was marked;
	 * that write changes only a derived field, so it answers nothing again.
	 *
	 * @param string $entrySchema The entry type (usage or module).
	 * @param string $entryId     The entry id.
	 * @param string $uid         The user who saved.
	 *
	 * @return int How many requests were marked corrected.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	#[Override]
	public function markCorrected(string $entrySchema, string $entryId, string $uid): int {
		if ($uid === '' || $entryId === '' || array_key_exists($entrySchema, AttestationService::SCOPES) === false) {
			return 0;
		}

		$this->objects->objectService();
		$now = $this->now();
		$ref = ['entrySchema' => $entrySchema, 'entryId' => $entryId, 'assigneeUserId' => $uid];
		[$marked, $rounds] = $this->correctOpenRequests(ref: $ref, now: $now);
		if ($marked === 0) {
			return 0;
		}

		$this->stampEntryQuietly(ref: $ref, now: $now);
		$this->recountAll(rounds: $rounds);
		return $marked;
	}//end markCorrected()

	/**
	 * Stamp the entry's lastConfirmedAt, logging instead of failing.
	 *
	 * @param array<string, string> $ref Entry reference (entrySchema, entryId, assigneeUserId).
	 * @param string                $now Timestamp.
	 *
	 * @return void
	 */
	private function stampEntryQuietly(array $ref, string $now): void {
		try {
			$this->stampEntry(ref: $ref, now: $now);
		} catch (Throwable $e) {
			$entry = $ref['entrySchema'] . ' ' . $ref['entryId'];
			$this->logger->warning('[AttestationAnswerService] could not set lastConfirmedAt on ' . $entry . ': ' . $e->getMessage());
		}
	}//end stampEntryQuietly()

	/**
	 * Every pending request past its deadline reads overdue. Idempotent: only pending moves.
	 *
	 * @return int How many requests became overdue.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	#[Override]
	public function markOverdue(): int {
		$this->objects->objectService();
		$today  = $this->time->now()->format('Y-m-d');
		$rounds = [];
		$moved  = 0;
		foreach ($this->objects->requests(filters: ['status' => 'pending']) as $id => $request) {
			if ($this->isPastDeadline(request: $request, today: $today) === false) {
				continue;
			}

			$rounds[$this->markRequestOverdue(id: (string) $id, request: $request)] = true;
			$moved++;
		}

		$this->recountAll(rounds: $rounds);
		return $moved;
	}//end markOverdue()

	/**
	 * Store a request as overdue.
	 *
	 * @param string               $id      The request's uuid.
	 * @param array<string, mixed> $request The attestation request.
	 *
	 * @return string The round the request belongs to.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	private function markRequestOverdue(string $id, array $request): string {
		$request['status'] = 'overdue';
		$this->objects->store(type: 'attestationRequest', object: $request, uuid: $id);

		return (string) ($request['round'] ?? '');
	}//end markRequestOverdue()

	/**
	 * Whether a request is still pending and its deadline is before today.
	 *
	 * @param array<string, mixed> $request The attestation request.
	 * @param string               $today   Today, as Y-m-d.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	private function isPastDeadline(array $request, string $today): bool {
		$deadline = substr((string) ($request['deadline'] ?? ''), 0, 10);

		return (string) ($request['status'] ?? '') === 'pending' && $deadline !== '' && $deadline < $today;
	}//end isPastDeadline()

	/**
	 * Whether an update changed anything a person typed, for callers that hold the contract.
	 *
	 * @param array<string, mixed> $before The entry before the save.
	 * @param array<string, mixed> $after  The entry after the save.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	#[Override]
	public function isChangedByHand(array $before, array $after): bool {
		return self::changedByHand(before: $before, after: $after);
	}//end isChangedByHand()

	/**
	 * Whether an update changed anything a person typed: a field outside DERIVED_FIELDS.
	 *
	 * @param array<string, mixed> $before The entry before the save.
	 * @param array<string, mixed> $after  The entry after the save.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	public static function changedByHand(array $before, array $after): bool {
		foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $field) {
			if (in_array($field, self::DERIVED_FIELDS, true) === true) {
				continue;
			}

			if (json_encode($before[$field] ?? null) !== json_encode($after[$field] ?? null)) {
				return true;
			}
		}

		return false;
	}//end changedByHand()

	/**
	 * Whether a request still waits for an answer.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return bool
	 */
	private static function isOpen(array $request): bool {
		return in_array((string) ($request['status'] ?? ''), self::OPEN, true);
	}//end isOpen()

	/**
	 * Mark the assignee's open requests for one entry corrected.
	 *
	 * @param array{entrySchema: string, entryId: string, assigneeUserId: string} $ref The entry and the assignee.
	 * @param string                                                             $now The answer time.
	 *
	 * @return array{0: int, 1: array<string, bool>} How many were marked, and the rounds they belong to.
	 */
	private function correctOpenRequests(array $ref, string $now): array {
		$rounds = [];
		$marked = 0;
		foreach ($this->objects->requests(filters: ['entryId' => $ref['entryId'], 'assigneeUserId' => $ref['assigneeUserId']]) as $id => $request) {
			if ((string) ($request['entrySchema'] ?? '') !== $ref['entrySchema'] || self::isOpen(request: $request) === false) {
				continue;
			}

			$request['status']      = 'corrected';
			$request['respondedAt'] = $now;
			$this->objects->store(type: 'attestationRequest', object: $request, uuid: $id);
			$rounds[(string) ($request['round'] ?? '')] = true;
			$marked++;
		}

		return [$marked, $rounds];
	}//end correctOpenRequests()

	/**
	 * Set the entry's lastConfirmedAt as the assignee (RBAC applies).
	 *
	 * @param array<string, mixed> $request The request, naming the entry by entrySchema and entryId.
	 * @param string               $now     The confirmation time.
	 *
	 * @return void
	 *
	 * @throws OutOfBoundsException When the entry is not known or not found.
	 */
	private function confirmEntry(array $request, string $now): void {
		$entrySchema = (string) ($request['entrySchema'] ?? '');
		$entryId     = (string) ($request['entryId'] ?? '');
		if (array_key_exists($entrySchema, AttestationService::SCOPES) === false || $entryId === '') {
			throw new OutOfBoundsException('The entry of this request is not known');
		}

		[$register, $schema] = $this->objects->location(type: $entrySchema);
		$entry = $this->objects->findOrNull(location: [$register, $schema, true], id: $entryId);
		if ($entry === null) {
			throw new OutOfBoundsException('The entry of this request was not found');
		}

		$data = (array) $entry->getObject();
		$data['lastConfirmedAt'] = $now;
		$this->objects->saveEntry(location: [$register, $schema, true], id: $entryId, data: $data);
	}//end confirmEntry()

	/**
	 * Set the entry's lastConfirmedAt without RBAC (after the assignee's own save).
	 *
	 * @param array{entrySchema: string, entryId: string} $ref The entry.
	 * @param string                                       $now The answer time.
	 *
	 * @return void
	 */
	private function stampEntry(array $ref, string $now): void {
		[$register, $schema] = $this->objects->location(type: $ref['entrySchema']);
		$entry = $this->objects->findOrNull(location: [$register, $schema, false], id: $ref['entryId']);
		if ($entry === null) {
			return;
		}

		$data = (array) $entry->getObject();
		$data['lastConfirmedAt'] = $now;
		$this->objects->saveEntry(location: [$register, $schema, false], id: $ref['entryId'], data: $data);
	}//end stampEntry()

	/**
	 * Recount each round named in the set.
	 *
	 * @param array<string, bool> $rounds Round ids as keys.
	 *
	 * @return void
	 */
	private function recountAll(array $rounds): void {
		foreach (array_keys($rounds) as $roundId) {
			$this->recount(roundId: (string) $roundId);
		}
	}//end recountAll()

	/**
	 * Recount a round's answered requests; a failure is logged, never thrown.
	 *
	 * @param string $roundId The round id.
	 *
	 * @return void
	 */
	private function recount(string $roundId): void {
		if ($roundId === '') {
			return;
		}

		try {
			$round = $this->objects->findOrNull(location: [...$this->objects->location(type: 'attestationRound'), false], id: $roundId);
			if ($round === null) {
				return;
			}

			$answered = $this->answeredIn(roundId: $roundId);
			$data     = (array) $round->getObject();
			if (($data['answeredCount'] ?? null) === $answered) {
				return;
			}

			$data['answeredCount'] = $answered;
			$this->objects->store(type: 'attestationRound', object: $data, uuid: $roundId);
		} catch (Throwable $e) {
			$this->logger->warning('[AttestationAnswerService] could not recount round ' . $roundId . ': ' . $e->getMessage());
		}//end try
	}//end recount()

	/**
	 * How many of a round's requests are answered.
	 *
	 * @param string $roundId The round id.
	 *
	 * @return int
	 */
	private function answeredIn(string $roundId): int {
		$answered = 0;
		foreach ($this->objects->requests(filters: ['round' => $roundId]) as $request) {
			if (in_array((string) ($request['status'] ?? ''), self::ANSWERED, true) === true) {
				$answered++;
			}
		}

		return $answered;
	}//end answeredIn()

	/**
	 * A request by id.
	 *
	 * @param string $requestId The request id.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws OutOfBoundsException When it does not exist.
	 */
	private function findRequest(string $requestId): array {
		$location = [...$this->objects->location(type: 'attestationRequest'), false];
		$request  = null;
		if ($requestId !== '') {
			$request = $this->objects->findOrNull(location: $location, id: $requestId);
		}

		if ($request === null) {
			throw new OutOfBoundsException('Confirmation request not found');
		}

		return (array) $request->getObject();
	}//end findRequest()

	/**
	 * The current time, ISO 8601 in UTC.
	 *
	 * @return string
	 */
	private function now(): string {
		return $this->time->now()->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
	}//end now()

}//end class
