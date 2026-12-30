<?php

/**
 * Maintenance Window Recorder.
 *
 * Records the owners to notify on a maintenance window, through OpenRegister's object service.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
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

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use DateTimeImmutable;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Records the owners of a product on its maintenance windows.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
class MaintenanceWindowRecorder {

	/**
	 * Constructor.
	 *
	 * @param MaintenanceOwnerLookup    $owners     Reads who owns the usages of a product.
	 * @param MaintenanceAnnouncerCheck $announcers Who may have a product's owners notified.
	 * @param ContainerInterface        $container  The DI container, for OpenRegister's ObjectService.
	 * @param LoggerInterface           $logger     The logger.
	 */
	public function __construct(
		private readonly MaintenanceOwnerLookup $owners,
		private readonly MaintenanceAnnouncerCheck $announcers,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * OpenRegister's object service, or null when OpenRegister is not available.
	 *
	 * @return ObjectServiceInterface|null The object service.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function objectService(): ?ObjectServiceInterface {
		return (new OptionalObjectService(container: $this->container, logger: $this->logger))->resolve(owner: 'MaintenanceRecipientService');
	}//end objectService()

	/**
	 * Load a maintenance window.
	 *
	 * @param ObjectServiceInterface $objectService The object service to read with.
	 * @param WindowAddress          $address       Where the window lives.
	 *
	 * @return ObjectEntityInterface|null The window, or null when it is not found.
	 *
	 * @throws \Throwable When the window cannot be read.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	private function find(ObjectServiceInterface $objectService, WindowAddress $address): ?ObjectEntityInterface {
		return $objectService->find(id: $address->uuid, options: $address->findOptions(), _rbac: false, _multitenancy: false);
	}//end find()

	/**
	 * Save new data on a maintenance window.
	 *
	 * @param RecipientRecording   $recording The recording whose window is updated and whose object service writes it.
	 * @param array<string, mixed> $data      The window's new data.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the window cannot be written.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function save(RecipientRecording $recording, array $data): void {
		$window = $recording->window;
		$recording->objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $window->getRegister(), schema: $window->getSchema()),
				uuid: $window->getUuid()
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()

	/**
	 * Load the maintenance window with this id, register and schema and record the owners to notify on it.
	 *
	 * @param string          $uuid     The window's id.
	 * @param string|int|null $register The register it lives in.
	 * @param string|int|null $schema   Its schema.
	 *
	 * @return array<int, string>|null The user ids recorded, or null when no owners were recorded.
	 *
	 * @throws \Throwable As recordFor().
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function recordAt(string $uuid, string|int|null $register, string|int|null $schema): ?array {
		$address           = new WindowAddress();
		$address->uuid     = $uuid;
		$address->register = $register;
		$address->schema   = $schema;
		return $this->recordFor(address: $address);
	}//end recordAt()

	/**
	 * Load a maintenance window and record the owners to notify on it.
	 *
	 * @param WindowAddress $address Where the window lives.
	 *
	 * @return array<int, string>|null The user ids recorded, or null when no owners were recorded.
	 *
	 * @throws \Throwable When the window or the product cannot be read (DoesNotExistException
	 *                    for a window that is gone), or the window cannot be written; the job
	 *                    decides whether to try again.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function recordFor(WindowAddress $address): ?array {
		$objectService = $this->objectService();
		if ($objectService === null) {
			return null;
		}

		$window = $this->find(objectService: $objectService, address: $address);
		if ($window === null) {
			return null;
		}

		return $this->record(window: $window);
	}//end recordFor()

	/**
	 * Record the owners to notify on a newly announced maintenance window.
	 *
	 * Writes `notifyUserIds` and `recipientsResolvedAt`; the rule
	 * `maintenance-announced` fires on the change of the latter. A window that
	 * already carries a resolved time is left alone, so the write this method
	 * makes cannot start it again.
	 *
	 * Only the supplier of the product, or a catalogue administrator, may have
	 * its owners notified. A window from any other organisation is refused,
	 * whether or not it carries a resolved time: its `notifyUserIds` is
	 * written back empty, so neither the announcement nor the reminder a day
	 * before (`maintenance-starts-tomorrow`) reaches anyone it names.
	 *
	 * @param ObjectEntityInterface  $window The maintenance window.
	 * @param DateTimeImmutable|null $now    The moment of resolution (defaults to now).
	 *
	 * @return array<int, string>|null The user ids written, or null when no owners were recorded.
	 *
	 * @throws \Throwable When the product or the owners cannot be read, or the window cannot be written.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function record(ObjectEntityInterface $window, ?DateTimeImmutable $now=null): ?array {
		$recording = $this->startRecording(window: $window);
		if ($recording === null) {
			return null;
		}

		if ($this->announcers->mayAnnounce(objectService: $recording->objectService, window: $window, moduleId: $recording->moduleId) === false) {
			$this->refuseForeignWindow(recording: $recording);
			return null;
		}

		return $this->recordOwners(recording: $recording, now: $now);
	}//end record()

	/**
	 * The window's data, the product it names and the object service, when both are there.
	 *
	 * @param ObjectEntityInterface $window The maintenance window.
	 *
	 * @return RecipientRecording|null The recording, or null when the window names no product or OpenRegister is absent.
	 */
	private function startRecording(ObjectEntityInterface $window): ?RecipientRecording {
		$data          = $window->getObject();
		$moduleId      = $this->owners->referenceId(value: ($data['module'] ?? null));
		$objectService = $this->objectService();
		if ($moduleId === null || $objectService === null) {
			return null;
		}

		$recording                = new RecipientRecording();
		$recording->window        = $window;
		$recording->data          = $data;
		$recording->moduleId      = $moduleId;
		$recording->objectService = $objectService;
		return $recording;
	}//end startRecording()

	/**
	 * Refuse a window that is not from the supplier of the product, clearing the owners it names.
	 *
	 * @param RecipientRecording $recording The recording.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the window cannot be written.
	 */
	private function refuseForeignWindow(RecipientRecording $recording): void {
		$this->logger->warning(
			'MaintenanceRecipientService: the window is not from the supplier of the product; no owners are notified',
			['uuid' => $recording->window->getUuid(), 'module' => $recording->moduleId, 'organisation' => $recording->window->getOrganisation()]
		);
		if (empty($recording->data['notifyUserIds']) === false) {
			$data = $recording->data;
			$data['notifyUserIds'] = [];
			$this->save(recording: $recording, data: $data);
		}
	}//end refuseForeignWindow()

	/**
	 * Record the owners of every usage of the product, and the moment of resolution, on a window not resolved yet.
	 *
	 * @param RecipientRecording     $recording The recording.
	 * @param DateTimeImmutable|null $now       The moment of resolution (defaults to now).
	 *
	 * @return array<int, string>|null The user ids written, or null when the window already carries a resolved time.
	 *
	 * @throws \Throwable When the owners cannot be read, or the window cannot be written.
	 */
	private function recordOwners(RecipientRecording $recording, ?DateTimeImmutable $now): ?array {
		if (empty($recording->data['recipientsResolvedAt']) === false) {
			return null;
		}

		$userIds = $this->owners->ownerUserIds(objectService: $recording->objectService, moduleId: $recording->moduleId);

		$data                         = $recording->data;
		$data['notifyUserIds']        = $userIds;
		$data['recipientsResolvedAt'] = ($now ?? new DateTimeImmutable())->format(DATE_ATOM);
		$this->save(recording: $recording, data: $data);

		return $userIds;
	}//end recordOwners()
}//end class
