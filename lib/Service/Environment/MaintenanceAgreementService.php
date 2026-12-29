<?php

/**
 * Stackiq maintenance agreement service.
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

use DateTimeInterface;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Stackiq\Service\OptionalObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Container\ContainerInterface;

/**
 * Opens the pipelinq ticket a planned environment window is agreed on, once
 * per window, and writes the client's agreement back onto the window
 * (design D1, D2, D3). Runs from MaintenanceAgreementJob, outside the write
 * that triggered it.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
 */
class MaintenanceAgreementService {

	/**
	 * Where a maintenance window lives: register and schema slug.
	 *
	 * @var array{0: string, 1: string}
	 */
	private const WINDOW = ['stackiq', 'maintenanceWindow'];

	/**
	 * Where a pipelinq ticket lives: register and schema slug.
	 *
	 * @var array{0: string, 1: string}
	 */
	private const TICKET = ['pipelinq', 'ticket'];

	/**
	 * Constructor.
	 *
	 * @param OptionalObjectService $objects   Resolves OpenRegister's object service.
	 * @param ContainerInterface    $container Resolves the lifecycle engine.
	 * @param ITimeFactory          $time      The clock.
	 */
	public function __construct(
		private readonly OptionalObjectService $objects,
		private readonly ContainerInterface $container,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Open the window's agreement ticket when it still needs one, and link it.
	 *
	 * @param string $windowUuid The window.
	 *
	 * @return string|null The ticket's uuid, or null when the window needs none.
	 *
	 * @throws \Throwable When OpenRegister refuses a write; the job decides whether to retry.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MaintenanceAgreementTicket holds the pure rules.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
	 */
	public function openTicket(string $windowUuid): ?string {
		$window = $this->find(id: $windowUuid, where: self::WINDOW);
		$data   = (array) $window?->getObject();
		if ($window === null || MaintenanceAgreementTicket::needsTicket(window: $data) === false) {
			return null;
		}

		$ticketUuid = ($this->existingTicket(windowUuid: $windowUuid) ?? $this->newTicket(window: $data, windowUuid: $windowUuid));
		$this->saveWindow(windowUuid: $windowUuid, data: array_merge($data, ['ticket' => $ticketUuid, 'agreement' => 'awaiting']));

		return $ticketUuid;
	}//end openTicket()

	/**
	 * Mark the window of an approved request as agreed, with the moment and the person.
	 *
	 * @param string               $requestUuid The approved request.
	 * @param array<string, mixed> $message     The approval message pipelinq filed.
	 *
	 * @return string|null The window's uuid, or null when the request is no maintenance agreement.
	 *
	 * @throws \Throwable When OpenRegister refuses the write; the job decides whether to retry.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MaintenanceAgreementTicket holds the pure rules.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
	 */
	public function recordAgreement(string $requestUuid, array $message): ?string {
		$request    = $this->find(id: $requestUuid, where: self::TICKET);
		$windowUuid = MaintenanceAgreementTicket::windowOf(request: (array) $request?->getObject());
		$window     = $this->find(id: (string) $windowUuid, where: self::WINDOW);
		if ($windowUuid === null || $window === null) {
			return null;
		}

		$now   = $this->time->getDateTime()->format(DateTimeInterface::ATOM);
		$patch = MaintenanceAgreementTicket::agreedPatch(message: $message, now: $now);
		$this->saveWindow(windowUuid: $windowUuid, data: array_merge((array) $window->getObject(), $patch, ['ticket' => $requestUuid]));

		return $windowUuid;
	}//end recordAgreement()

	/**
	 * Mark the window a client's ticket asks to move as move-requested, with that ticket; its date stays.
	 *
	 * A window that no longer awaits the answer, and the window's own agreement ticket, are left as they are.
	 *
	 * @param string $ticketUuid The ticket linked to the window.
	 *
	 * @return string|null The window's uuid, or null when the ticket is no ask to move a window.
	 *
	 * @throws \Throwable When OpenRegister refuses the write; the job decides whether to retry.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MaintenanceAgreementTicket holds the pure rules.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-006-an-environment-window-records-the-clients-answer-through-a-ticket
	 */
	public function recordMoveRequest(string $ticketUuid): ?string {
		$ticket	 = $this->find(id: $ticketUuid, where: self::TICKET);
		$windowUuid = MaintenanceAgreementTicket::windowOf(request: (array) $ticket?->getObject());
		$window	 = $this->find(id: (string) $windowUuid, where: self::WINDOW);
		$data	   = (array) $window?->getObject();
		$moves  = $this->movesWindow(window: $data, ticketUuid: $ticketUuid, ticket: (array) $ticket?->getObject());
		if ($windowUuid === null || $window === null || $moves === false) {
			return null;
		}

		$this->saveWindow(windowUuid: $windowUuid, data: array_merge($data, MaintenanceAgreementTicket::moveRequestedPatch(ticketUuid: $ticketUuid)));

		return $windowUuid;
	}//end recordMoveRequest()

	/**
	 * Whether the ticket is the window's own client asking to move a window that still awaits the answer.
	 *
	 * @param array<string, mixed> $window     The window's data.
	 * @param string               $ticketUuid The ticket.
	 * @param array<string, mixed> $ticket     The ticket's data.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MaintenanceAgreementTicket holds the pure rules.
	 */
	private function movesWindow(array $window, string $ticketUuid, array $ticket): bool {
		return MaintenanceAgreementTicket::asksToMove(window: $window, ticketUuid: $ticketUuid)
			&& MaintenanceAgreementTicket::sameClient(window: $window, ticket: $ticket);
	}//end movesWindow()

	/**
	 * Open the ticket for a window and move it to waiting on the client.
	 *
	 * @param array<string, mixed> $window     The window's data.
	 * @param string               $windowUuid The window.
	 *
	 * @return string The new ticket's uuid.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MaintenanceAgreementTicket holds the pure rules.
	 */
	private function newTicket(array $window, string $windowUuid): string {
		$ticket = $this->service()?->saveObject(
			object: MaintenanceAgreementTicket::ticketData(window: $window, windowUuid: $windowUuid),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::TICKET[0], schema: self::TICKET[1])),
			_rbac: false,
			_multitenancy: false
		);
		$uuid   = (string) $ticket?->getUuid();
		$this->container->get(TransitionEngine::class)->transitionAsSystem(objectId: $uuid, action: 'await', app: 'stackiq');

		return $uuid;
	}//end newTicket()

	/**
	 * The ticket already opened for this window, so a retried job opens no second one.
	 *
	 * @param string $windowUuid The window.
	 *
	 * @return string|null The ticket's uuid.
	 */
	private function existingTicket(string $windowUuid): ?string {
		$query = [
			'@self'          => ['register' => self::TICKET[0], 'schema' => self::TICKET[1]],
			'externalSystem' => MaintenanceAgreementTicket::SYSTEM,
			'externalKey'    => $windowUuid,
			'_limit'         => 1,
		];

		return self::firstUuid(found: $this->service()?->searchObjects(query: $query, _rbac: false, _multitenancy: false));
	}//end existingTicket()

	/**
	 * The uuid of the first object in a search result, or null.
	 *
	 * @param mixed $found The search result.
	 *
	 * @return string|null
	 */
	private static function firstUuid(mixed $found): ?string {
		foreach ((array) $found as $object) {
			if ($object instanceof ObjectEntityInterface) {
				return (string) $object->getUuid();
			}
		}

		return null;
	}//end firstUuid()

	/**
	 * One object as the system, or null when there is no service, no id or no such object.
	 *
	 * @param string                    $id    The object's uuid.
	 * @param array{0: string, 1: string} $where Its register and schema slug.
	 *
	 * @return ObjectEntityInterface|null
	 */
	private function find(string $id, array $where): ?ObjectEntityInterface {
		if ($id === '') {
			return null;
		}

		$options = new ObjectFindOptions(register: $where[0], schema: $where[1]);
		return $this->service()?->find(id: $id, options: $options, _rbac: false, _multitenancy: false);
	}//end find()

	/**
	 * Save the window in place as the system.
	 *
	 * @param string               $windowUuid The window.
	 * @param array<string, mixed> $data       Its full data.
	 *
	 * @return void
	 */
	private function saveWindow(string $windowUuid, array $data): void {
		$target = new ObjectFindTarget(register: self::WINDOW[0], schema: self::WINDOW[1]);
		$this->service()?->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: $target, uuid: $windowUuid),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveWindow()

	/**
	 * OpenRegister's object service, or null when OpenRegister is absent.
	 *
	 * @return ObjectServiceInterface|null
	 */
	private function service(): ?ObjectServiceInterface {
		return $this->objects->resolve(owner: self::class);
	}//end service()
}//end class
