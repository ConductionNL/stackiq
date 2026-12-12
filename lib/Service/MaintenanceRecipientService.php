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
use DateTimeInterface;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Kernel\Contracts\MaintenanceRecipientServiceInterface;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\IUserManager;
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
	 * The usage fields that name an owner.
	 *
	 * @var array<int, string>
	 */
	public const OWNER_FIELDS = ['businessOwner', 'technicalOwner'];

	/**
	 * Upper bound on the usages read for one product.
	 */
	private const USAGE_LIMIT = 1000;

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
		private readonly StackiqContactSyncService $contacts,
		private readonly IUserManager $userManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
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
	public function recordRecipientsFor(string $uuid, string|int|null $register, string|int|null $schema): ?array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$window = $objectService->find(
			id: $uuid,
			options: new ObjectFindOptions(register: $register, schema: $schema),
			_rbac: false,
			_multitenancy: false
		);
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
		$recording = $this->startRecording(window: $window);
		if ($recording === null) {
			return null;
		}

		if ($this->announcers->mayAnnounce(objectService: $recording->objectService, window: $window, moduleId: $recording->moduleId) === false) {
			$this->refuseForeignWindow(recording: $recording);
			return null;
		}

		return $this->recordOwners(recording: $recording, now: $now);
	}//end recordRecipients()

	/**
	 * The window's data, the product it names and the object service, when both are there.
	 *
	 * @param ObjectEntityInterface $window The maintenance window.
	 *
	 * @return RecipientRecording|null The recording, or null when the window names no product or OpenRegister is absent.
	 */
	private function startRecording(ObjectEntityInterface $window): ?RecipientRecording {
		$data          = $window->getObject();
		$moduleId      = self::referenceId(value: ($data['module'] ?? null));
		$objectService = $this->getObjectService();
		if ($moduleId === null || $objectService === null || self::isEnvironmentWindow(data: $data) === true) {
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
			$this->saveWindow(objectService: $recording->objectService, window: $recording->window, data: $data);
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

		$userIds = $this->ownerUserIds(objectService: $recording->objectService, moduleId: $recording->moduleId);

		$data                         = $recording->data;
		$data['notifyUserIds']        = $userIds;
		$data['recipientsResolvedAt'] = ($now ?? new DateTimeImmutable())->format(DateTimeInterface::ATOM);
		$this->saveWindow(objectService: $recording->objectService, window: $recording->window, data: $data);

		return $userIds;
	}//end recordOwners()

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
	 */
	private function saveWindow(ObjectServiceInterface $objectService, ObjectEntityInterface $window, array $data): void {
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
		$contactIds = $this->ownerContactIds(objectService: $objectService, moduleId: $moduleId);
		if ($contactIds === []) {
			return [];
		}

		// A failed read is thrown, not taken as "nobody to notify": the job tries
		// again, while an empty list would be recorded as resolved for good.
		$people = $this->contactPeople(objectService: $objectService, contactIds: $contactIds);

		$userIds = [];
		foreach ((array) $people as $person) {
			$uid = $this->userIdForContactPerson(person: $person->getObject());
			if ($uid !== null && in_array($uid, $userIds, true) === false) {
				$userIds[] = $uid;
			}
		}

		return $userIds;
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
		$contactIds = array_values(array_unique($contactIds));
		if ($contactIds === []) {
			return [];
		}

		$people = $this->contactPeople(objectService: $objectService, contactIds: $contactIds);

		$userIds = [];
		foreach ((array) $people as $person) {
			$uid = $this->userIdForContactPerson(person: $person->getObject());
			$id  = (string) $person->getUuid();
			if ($uid !== null && in_array($id, $contactIds, true) === true) {
				$userIds[$id] = $uid;
			}
		}

		return $userIds;
	}//end contactUserIds()

	/**
	 * The contact person objects with these ids, read without RBAC.
	 *
	 * OpenRegister main takes the id selection as one SearchOptions argument and
	 * older releases take `ids`; SearchSelection picks the one this install has.
	 * A failed read is thrown.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param array<int, string>     $contactIds    The contact person ids.
	 *
	 * @return array<int, ObjectEntityInterface> The people found; none when contactPerson is not configured.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-001-an-information-manager-starts-a-confirmation-round-for-a-scope
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchSelection is a stateless adapter between OpenRegister search signatures.
	 */
	private function contactPeople(ObjectServiceInterface $objectService, array $contactIds): array {
		$register = $this->settingsService->getRegisterIdForObjectType('contactPerson');
		$schema   = $this->settingsService->getSchemaIdForObjectType('contactPerson');
		if ($register === null || $schema === null) {
			return [];
		}

		return (array) $objectService->searchObjects(
			...array_merge(
				[
					'query' => ['register' => $register, 'schema' => $schema, '_limit' => count($contactIds)],
					'_rbac' => false,
					'_multitenancy' => false,
				],
				SearchSelection::ids(service: $objectService, method: 'searchObjects', ids: $contactIds)
			)
		);
	}//end contactPeople()

	/**
	 * The contact person ids named as owner on the usages of a product.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param string                 $moduleId      The product's id.
	 *
	 * @return array<int, string> Unique contact person ids.
	 */
	private function ownerContactIds(ObjectServiceInterface $objectService, string $moduleId): array {
		$ids = [];
		foreach ((array) $this->usagesOfProduct(objectService: $objectService, moduleId: $moduleId) as $usage) {
			$ids = self::withOwnerIds(ids: $ids, usage: $usage->getObject());
		}

		return $ids;
	}//end ownerContactIds()

	/**
	 * The usages of a product.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param string                 $moduleId      The product's id.
	 *
	 * @return array|int The usages, or [] when the usage register or schema is not configured.
	 */
	private function usagesOfProduct(ObjectServiceInterface $objectService, string $moduleId): array|int {
		$register = $this->settingsService->getRegisterIdForObjectType('usage');
		$schema   = $this->settingsService->getSchemaIdForObjectType('usage');
		if ($register === null || $schema === null) {
			return [];
		}

		return $objectService->searchObjects(
			query: ['register' => $register, 'schema' => $schema, 'module' => $moduleId, '_limit' => self::USAGE_LIMIT],
			_rbac: false,
			_multitenancy: false
		);
	}//end usagesOfProduct()

	/**
	 * Add the contact person ids a usage names as owner, skipping those already listed.
	 *
	 * @param array<int, string>   $ids   The contact person ids so far.
	 * @param array<string, mixed> $usage The usage data.
	 *
	 * @return array<int, string> The ids, in the order found.
	 */
	private static function withOwnerIds(array $ids, array $usage): array {
		foreach (self::OWNER_FIELDS as $field) {
			$id = self::referenceId(value: ($usage[$field] ?? null));
			if ($id !== null && in_array($id, $ids, true) === false) {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end withOwnerIds()

	/**
	 * The Nextcloud user a contact person stands for.
	 *
	 * A contact in the system address book carries the user id as its UID;
	 * any other contact is matched to a user by e-mail address.
	 *
	 * @param array<string, mixed> $person The contact person object.
	 *
	 * @return string|null The user id, or null when no user matches.
	 */
	private function userIdForContactPerson(array $person): ?string {
		$contact = $this->contacts->findContactByUid((string) ($person['contactsUid'] ?? ''));
		if ($contact === null) {
			return null;
		}

		if ($this->isSystemBookUser(contact: $contact) === true) {
			return (string) $contact['UID'];
		}

		return $this->userIdForContactEmail(contact: $contact);
	}//end userIdForContactPerson()

	/**
	 * Whether a contact is the system address book entry of an existing user.
	 *
	 * @param array<string, mixed> $contact The contact.
	 *
	 * @return bool True when its UID is the id of an existing user.
	 */
	private function isSystemBookUser(array $contact): bool {
		return ($contact['isLocalSystemBook'] ?? false) === true && $this->userManager->userExists((string) ($contact['UID'] ?? '')) === true;
	}//end isSystemBookUser()

	/**
	 * The user of the first e-mail address of a contact that exactly one user has.
	 *
	 * @param array<string, mixed> $contact The contact.
	 *
	 * @return string|null The user id, or null when no address matches exactly one user.
	 */
	private function userIdForContactEmail(array $contact): ?string {
		foreach ((array) ($contact['EMAIL'] ?? []) as $email) {
			$uid = $this->userIdForEmail(email: self::emailAddress(email: $email));
			if ($uid !== null) {
				return $uid;
			}
		}

		return null;
	}//end userIdForContactEmail()

	/**
	 * The address of a contact e-mail entry: a plain string, or an entry carrying a value.
	 *
	 * @param mixed $email The e-mail entry.
	 *
	 * @return string The address, or '' when the entry carries none.
	 */
	private static function emailAddress(mixed $email): string {
		if (is_array($email) === true) {
			$email = ($email['value'] ?? '');
		}

		if (is_string($email) === false) {
			return '';
		}

		return $email;
	}//end emailAddress()

	/**
	 * The user an e-mail address belongs to, when exactly one user has it.
	 *
	 * @param string $email The address.
	 *
	 * @return string|null The user id, or null for an empty address or none or several users.
	 */
	private function userIdForEmail(string $email): ?string {
		if ($email === '') {
			return null;
		}

		$users = $this->userManager->getByEmail($email);
		if (count($users) === 1) {
			return $users[0]->getUID();
		}

		return null;
	}//end userIdForEmail()

	/**
	 * Whether a window is on one client environment rather than on a product.
	 *
	 * @param array<string, mixed> $data The window's data.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-006-an-environment-window-records-the-clients-answer-through-a-ticket
	 */
	public static function isEnvironmentWindow(array $data): bool {
		return self::referenceId(value: ($data['environment'] ?? null)) !== null;
	}//end isEnvironmentWindow()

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
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		if (is_array($value) === true) {
			return self::relationObjectId(relation: $value);
		}

		return null;
	}//end referenceId()

	/**
	 * The id a relation object carries: its non-empty string `id`, else its non-empty string `uuid`.
	 *
	 * @param array<string, mixed> $relation The stored relation object.
	 *
	 * @return string|null The id, or null when the object carries none.
	 */
	private static function relationObjectId(array $relation): ?string {
		foreach (['id', 'uuid'] as $key) {
			if (is_string($relation[$key] ?? null) === true && $relation[$key] !== '') {
				return $relation[$key];
			}
		}

		return null;
	}//end relationObjectId()

	/**
	 * Lazily resolve OpenRegister's ObjectService.
	 *
	 * @return ObjectServiceInterface|null The service, or null when OpenRegister is absent.
	 */
	private function getObjectService(): ?ObjectServiceInterface {
		try {
			$service = $this->container->get(ObjectServiceInterface::class);
			if ($service instanceof ObjectServiceInterface) {
				return $service;
			}
		} catch (\Throwable $e) {
			$this->logger->debug('MaintenanceRecipientService: ObjectService not resolvable', ['error' => $e->getMessage()]);
		}

		return null;
	}//end getObjectService()
}//end class
