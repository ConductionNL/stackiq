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
 * @spec openspec/changes/maintenance-agreement-ticket/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
 */
class MaintenanceAgreementService {

	private const REGISTER = 'stackiq';

	private const WINDOW = 'maintenanceWindow';

	private const TICKETS = 'pipelinq';

	private const TICKET = 'ticket';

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
	 * @spec openspec/changes/maintenance-agreement-ticket/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
	 */
	public function openTicket(string $windowUuid): ?string {
		$service = $this->objects->resolve(owner: self::class);
		$window  = $this->find(service: $service, id: $windowUuid, register: self::REGISTER, schema: self::WINDOW);
		if ($service === null || $window === null) {
			return null;
		}

		$data = (array) $window->getObject();
		if (MaintenanceAgreementTicket::needsTicket(window: $data) === false) {
			return null;
		}

		$ticket = $this->existingTicket(service: $service, windowUuid: $windowUuid);
		if ($ticket === null) {
			$ticket = $service->saveObject(
				object: MaintenanceAgreementTicket::ticketData(window: $data, windowUuid: $windowUuid),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::TICKETS, schema: self::TICKET)),
				_rbac: false,
				_multitenancy: false
			);
			$this->container->get(TransitionEngine::class)->transitionAsSystem(
				objectId: (string) $ticket->getUuid(),
				action: 'await',
				app: 'stackiq'
			);
		}

		$ticketUuid = (string) $ticket->getUuid();
		$this->saveWindow(
			service: $service,
			windowUuid: $windowUuid,
			data: array_merge($data, ['ticket' => $ticketUuid, 'agreement' => 'awaiting'])
		);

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
	 * @spec openspec/changes/maintenance-agreement-ticket/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
	 */
	public function recordAgreement(string $requestUuid, array $message): ?string {
		$service = $this->objects->resolve(owner: self::class);
		$request = $this->find(service: $service, id: $requestUuid, register: self::TICKETS, schema: self::TICKET);
		if ($service === null || $request === null) {
			return null;
		}

		$windowUuid = MaintenanceAgreementTicket::windowOf(request: (array) $request->getObject());
		if ($windowUuid === null) {
			return null;
		}

		$window = $this->find(service: $service, id: $windowUuid, register: self::REGISTER, schema: self::WINDOW);
		if ($window === null) {
			return null;
		}

		$now   = $this->time->getDateTime()->format(DateTimeInterface::ATOM);
		$patch = MaintenanceAgreementTicket::agreedPatch(message: $message, now: $now);
		$this->saveWindow(
			service: $service,
			windowUuid: $windowUuid,
			data: array_merge((array) $window->getObject(), $patch, ['ticket' => $requestUuid])
		);

		return $windowUuid;
	}//end recordAgreement()

	/**
	 * The ticket already opened for this window, so a retried job opens no second one.
	 *
	 * @param ObjectServiceInterface $service    The object service.
	 * @param string                 $windowUuid The window.
	 *
	 * @return ObjectEntityInterface|null
	 */
	private function existingTicket(ObjectServiceInterface $service, string $windowUuid): ?ObjectEntityInterface {
		$found = $service->searchObjects(
			query: [
				'@self'          => ['register' => self::TICKETS, 'schema' => self::TICKET],
				'externalSystem' => MaintenanceAgreementTicket::SYSTEM,
				'externalKey'    => $windowUuid,
				'_limit'         => 1,
			],
			_rbac: false,
			_multitenancy: false
		);
		if (is_array($found) === false) {
			return null;
		}

		foreach ($found as $ticket) {
			if ($ticket instanceof ObjectEntityInterface) {
				return $ticket;
			}
		}

		return null;
	}//end existingTicket()

	/**
	 * One object as the system, or null when there is no service or no such object.
	 *
	 * @param ObjectServiceInterface|null $service  The object service.
	 * @param string                      $id       The object's uuid.
	 * @param string                      $register The register slug.
	 * @param string                      $schema   The schema slug.
	 *
	 * @return ObjectEntityInterface|null
	 */
	private function find(?ObjectServiceInterface $service, string $id, string $register, string $schema): ?ObjectEntityInterface {
		if ($service === null || $id === '') {
			return null;
		}

		return $service->find(
			id: $id,
			options: new ObjectFindOptions(register: $register, schema: $schema),
			_rbac: false,
			_multitenancy: false
		);
	}//end find()

	/**
	 * Save the window in place as the system.
	 *
	 * @param ObjectServiceInterface $service    The object service.
	 * @param string                 $windowUuid The window.
	 * @param array<string, mixed>   $data       Its full data.
	 *
	 * @return void
	 */
	private function saveWindow(ObjectServiceInterface $service, string $windowUuid, array $data): void {
		$service->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: self::WINDOW),
				uuid: $windowUuid
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveWindow()
}//end class
