<?php

/**
 * Maintenance Recipient Service.
 *
 * Resolves who hears about planned maintenance on a product: the business
 * owner and the technical owner of every usage of that product, as Nextcloud
 * users. The service only computes who; OpenRegister's notification rules on
 * the maintenanceWindow schema deliver the messages (ADR-031).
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

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Kernel\Contracts\MaintenanceRecipientServiceInterface;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use Override;

/**
 * Resolves the owners of every usage of a product to Nextcloud user ids and
 * records them on a maintenance window.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
class MaintenanceRecipientService implements MaintenanceRecipientServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectTypeLocatorInterface $settingsService The register and schema lookups.
	 * @param OwnerUserLookup            $lookup          Resolves owners and contact people to Nextcloud users.
	 * @param RecipientRecordingStore    $store           Starts a recording on a window and writes it back.
	 * @param MaintenanceAnnouncerCheck  $announcers      Who may have a product's owners notified.
	 */
	public function __construct(
		private readonly ObjectTypeLocatorInterface $settingsService,
		private readonly OwnerUserLookup $lookup,
		private readonly RecipientRecordingStore $store,
		private readonly MaintenanceAnnouncerCheck $announcers,
	) {
	}//end __construct()

	/**
	 * Whether an object belongs to the maintenanceWindow schema.
	 *
	 * @param ObjectEntityInterface $object The object from the event.
	 *
	 * @return boolean True for a maintenance window.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	#[Override]
	public function isMaintenanceWindow(ObjectEntityInterface $object): bool {
		$schemaId = $this->settingsService->getSchemaIdForObjectType('maintenanceWindow');
		return $schemaId !== null && (string) $schemaId === (string) $object->getSchema();
	}//end isMaintenanceWindow()

	/**
	 * Load a maintenance window and record the owners to notify on it.
	 *
	 * @param string          $uuid     The window's id.
	 * @param string|int|null $register The register it lives in.
	 * @param string|int|null $schema   Its schema.
	 *
	 * @return array<int, string>|null The user ids recorded, or null when no owners were recorded.
	 *
	 * @throws \Throwable When the window or the product cannot be read (DoesNotExistException
	 *                    for a window that is gone), or the window cannot be written; the job
	 *                    decides whether to try again.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	#[Override]
	public function recordRecipientsFor(string $uuid, string|int|null $register, string|int|null $schema): ?array {
		$objectService = $this->store->objectService();
		if ($objectService === null) {
			return null;
		}

		$findOptions = new ObjectFindOptions(register: $register, schema: $schema);
		$window = $objectService->find(id: $uuid, options: $findOptions, _rbac: false, _multitenancy: false);
		if ($window === null) {
			return null;
		}

		return $this->recordRecipients(window: $window);
	}//end recordRecipientsFor()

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
	public function recordRecipients(ObjectEntityInterface $window, ?DateTimeImmutable $now=null): ?array {
		$recording = $this->store->start(window: $window);
		if ($recording === null) {
			return null;
		}

		if ($this->announcers->mayAnnounce(objectService: $recording->objectService, window: $window, moduleId: $recording->moduleId) === false) {
			$this->store->refuseForeignWindow(recording: $recording);
			return null;
		}

		return $this->recordOwners(recording: $recording, now: $now);
	}//end recordRecipients()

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

		$userIds = $this->ownerUserIds(objectService: $recording->objectService, moduleId: $recording->moduleId);

		$data                         = $recording->data;
		$data['notifyUserIds']        = $userIds;
		$data['recipientsResolvedAt'] = ($now ?? new DateTimeImmutable())->format(DATE_ATOM);
		$this->store->saveWindow(objectService: $recording->objectService, window: $recording->window, data: $data);

		return $userIds;
	}//end recordOwners()

	/**
	 * The Nextcloud user ids of the owners of every usage of a product.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param string                 $moduleId      The product's id.
	 *
	 * @return array<int, string> Unique user ids, in the order found.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function ownerUserIds(ObjectServiceInterface $objectService, string $moduleId): array {
		return $this->lookup->ownerUserIds(objectService: $objectService, moduleId: $moduleId);
	}//end ownerUserIds()

	/**
	 * The Nextcloud user of each contact person, by contact person id.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param array<int, string>     $contactIds    The contact person ids.
	 *
	 * @return array<string, string> User id per contact person id.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-001-an-information-manager-starts-a-confirmation-round-for-a-scope
	 */
	public function contactUserIds(ObjectServiceInterface $objectService, array $contactIds): array {
		return $this->lookup->contactUserIds(objectService: $objectService, contactIds: $contactIds);
	}//end contactUserIds()

	/**
	 * The id a relation value points at: a plain id, or an object carrying one.
	 *
	 * @param mixed $value The stored relation value.
	 *
	 * @return string|null The id, or null when the value names none.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public static function referenceId(mixed $value): ?string {
		return (new RelationReference())->idOf(value: $value);
	}//end referenceId()
}//end class
