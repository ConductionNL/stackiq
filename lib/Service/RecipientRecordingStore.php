<?php

/**
 * Recipient Recording Store.
 *
 * Reads the maintenance window a recording starts from and writes it back:
 * the window's data, the product it names, OpenRegister's object service, and
 * the refusal of a window that is not from the product's supplier.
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
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Starts a recording on a maintenance window and writes the window back.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
final class RecipientRecordingStore {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container, for OpenRegister's ObjectService.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The window's data, the product it names and the object service, when both are there.
	 *
	 * @param ObjectEntityInterface $window The maintenance window.
	 *
	 * @return RecipientRecording|null The recording, or null when the window names no product or OpenRegister is absent.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function start(ObjectEntityInterface $window): ?RecipientRecording {
		$data          = $window->getObject();
		$moduleId      = (new RelationReference())->idOf(value: ($data['module'] ?? null));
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
	}//end start()

	/**
	 * Refuse a window that is not from the supplier of the product, clearing the owners it names.
	 *
	 * @param RecipientRecording $recording The recording.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the window cannot be written.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function refuseForeignWindow(RecipientRecording $recording): void {
		$this->logger->warning(
			'MaintenanceRecipientService: the window is not from the supplier of the product; no owners are notified',
			['uuid' => $recording->window->getUuid(), 'module' => $recording->moduleId, 'organisation' => $recording->window->getOrganisation()]
		);
		if (empty($recording->data['notifyUserIds']) === false) {
			$data = $recording->data;
			$data['notifyUserIds'] = [];
			$this->saveWindow(objectService: $recording->objectService, window: $recording->window, data: $data);
		}
	}//end refuseForeignWindow()

	/**
	 * Write a maintenance window back, without RBAC: the two notification fields
	 * are writable only by the catalogue's administrators over the API.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param ObjectEntityInterface  $window        The window.
	 * @param array<string, mixed>   $data          Its data to store.
	 *
	 * @return void
	 *
	 * @throws \Throwable When OpenRegister refuses or fails the write.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function saveWindow(ObjectServiceInterface $objectService, ObjectEntityInterface $window, array $data): void {
		$objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $window->getRegister(), schema: $window->getSchema()),
				uuid: $window->getUuid()
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveWindow()

	/**
	 * Lazily resolve OpenRegister's ObjectService.
	 *
	 * @return ObjectServiceInterface|null The service, or null when OpenRegister is absent.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function objectService(): ?ObjectServiceInterface {
		return (new OptionalObjectService(container: $this->container, logger: $this->logger))->resolve(owner: 'MaintenanceRecipientService');
	}//end objectService()
}//end class
