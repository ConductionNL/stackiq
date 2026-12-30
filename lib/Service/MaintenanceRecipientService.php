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
use OCA\Stackiq\Kernel\Contracts\MaintenanceRecipientServiceInterface;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\IUserManager;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Resolves the owners of every usage of a product to Nextcloud user ids and
 * records them on a maintenance window.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
class MaintenanceRecipientService implements MaintenanceRecipientServiceInterface {

	/**
	 * Reads who owns the usages of a product.
	 *
	 * @var MaintenanceOwnerLookup
	 */
	private readonly MaintenanceOwnerLookup $owners;

	/**
	 * Records the owners on maintenance windows.
	 *
	 * @var MaintenanceWindowRecorder
	 */
	private readonly MaintenanceWindowRecorder $recorder;

	/**
	 * Constructor.
	 *
	 * @param ObjectTypeLocatorInterface $settingsService The register and schema lookups.
	 * @param StackiqContactSyncService  $contacts        The Nextcloud Contacts lookups.
	 * @param IUserManager               $userManager     The Nextcloud user manager.
	 * @param ContainerInterface         $container       The DI container, for OpenRegister's ObjectService.
	 * @param LoggerInterface            $logger          The logger.
	 * @param MaintenanceAnnouncerCheck  $announcers      Who may have a product's owners notified.
	 */
	public function __construct(
		private readonly ObjectTypeLocatorInterface $settingsService,
		StackiqContactSyncService $contacts,
		IUserManager $userManager,
		ContainerInterface $container,
		LoggerInterface $logger,
		MaintenanceAnnouncerCheck $announcers,
	) {
		$this->owners   = new MaintenanceOwnerLookup(settingsService: $settingsService, contacts: $contacts, userManager: $userManager);
		$this->recorder = new MaintenanceWindowRecorder(owners: $this->owners, announcers: $announcers, container: $container, logger: $logger);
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
		$window = $this->recorder->load(uuid: $uuid, place: ['register' => $register, 'schema' => $schema]);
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
		return $this->recorder->record(window: $window, now: $now);
	}//end recordRecipients()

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
		return $this->owners->ownerUserIds(objectService: $objectService, moduleId: $moduleId);
	}//end ownerUserIds()

	/**
	 * The Nextcloud user of each contact person, by contact person id.
	 *
	 * A contact person without a matching user is left out. A failed read is
	 * thrown, so a caller never mistakes it for "nobody has an account".
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param array<int, string>     $contactIds    The contact person ids.
	 *
	 * @return array<string, string> User id per contact person id.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-001-an-information-manager-starts-a-confirmation-round-for-a-scope
	 */
	public function contactUserIds(ObjectServiceInterface $objectService, array $contactIds): array {
		return $this->owners->contactUserIds(objectService: $objectService, contactIds: $contactIds);
	}//end contactUserIds()
}//end class