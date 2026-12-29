<?php

/**
 * Maintenance Owner Lookup.
 *
 * Reads the owners of every usage of a product and the Nextcloud users the
 * owners' contact persons stand for.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\IUserManager;

/**
 * Resolves the owners of every usage of a product to Nextcloud user ids.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
class MaintenanceOwnerLookup {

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
	 * Finds the Nextcloud user a contact person stands for.
	 *
	 * @var ContactPersonUserResolver
	 */
	private readonly ContactPersonUserResolver $people;

	/**
	 * Constructor.
	 *
	 * @param ObjectTypeLocatorInterface $settingsService The register and schema lookups.
	 * @param StackiqContactSyncService  $contacts        The Nextcloud Contacts lookups.
	 * @param IUserManager               $userManager     The Nextcloud user manager.
	 */
	public function __construct(
		private readonly ObjectTypeLocatorInterface $settingsService,
		StackiqContactSyncService $contacts,
		IUserManager $userManager,
	) {
		$this->people = new ContactPersonUserResolver(contacts: $contacts, userManager: $userManager);
	}//end __construct()

	/**
	 * The Nextcloud user ids of the owners of every usage of a product.
	 *
	 * @param ObjectServiceInterface $objectService The object service to read with.
	 * @param string                 $moduleId      The product's id.
	 *
	 * @return array<int, string> The user ids, each once.
	 *
	 * @throws \Throwable When a register read fails; a failed read must not be taken as "nobody to notify".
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
			$uid = $this->people->userIdFor(person: $person->getObject());
			if ($uid !== null && in_array($uid, $userIds, true) === false) {
				$userIds[] = $uid;
			}
		}

		return $userIds;
	}//end ownerUserIds()

	/**
	 * The Nextcloud user ids that contact persons stand for, keyed by contact id.
	 *
	 * @param ObjectServiceInterface $objectService The object service to read with.
	 * @param array<int, string>     $contactIds    The contact person ids.
	 *
	 * @return array<string, string> The user id per contact id that has one.
	 *
	 * @throws \Throwable When the register read fails.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function contactUserIds(ObjectServiceInterface $objectService, array $contactIds): array {
		$contactIds = array_values(array_unique($contactIds));
		if ($contactIds === []) {
			return [];
		}

		$userIds = [];
		foreach ((array) $this->contactPeople(objectService: $objectService, contactIds: $contactIds) as $person) {
			$uid = $this->people->userIdFor(person: $person->getObject());
			$id  = (string) $person->getUuid();
			if ($uid !== null && in_array($id, $contactIds, true) === true) {
				$userIds[$id] = $uid;
			}
		}

		return $userIds;
	}//end contactUserIds()

	/**
	 * The id a reference value points at.
	 *
	 * @param mixed $value A reference: an id string or an object carrying one.
	 *
	 * @return string|null The id, or null when the value names none.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function referenceId(mixed $value): ?string {
		return (new RelationReference())->idOf(value: $value);
	}//end referenceId()

	/**
	 * Read the contact persons with the given ids.
	 *
	 * @param ObjectServiceInterface $objectService The object service to read with.
	 * @param array<int, string>     $contactIds    The contact person ids.
	 *
	 * @return array<int, mixed> The contact person objects.
	 */
	private function contactPeople(ObjectServiceInterface $objectService, array $contactIds): array {
		$register = $this->settingsService->getRegisterIdForObjectType('contactPerson');
		$schema   = $this->settingsService->getSchemaIdForObjectType('contactPerson');
		if ($register === null || $schema === null) {
			return [];
		}

		return $this->searchContacts(objectService: $objectService, register: $register, schema: $schema, contactIds: $contactIds);
	}//end contactPeople()

	/**
	 * Search the contact person register for the given ids.
	 *
	 * @param ObjectServiceInterface $objectService The object service to read with.
	 * @param mixed                  $register      The contact person register.
	 * @param mixed                  $schema        The contact person schema.
	 * @param array<int, string>     $contactIds    The contact person ids.
	 *
	 * @return array<int, mixed> The contact person objects.
	 */
	private function searchContacts(ObjectServiceInterface $objectService, mixed $register, mixed $schema, array $contactIds): array {
		return (array) $objectService->searchObjects(
			...array_merge(
				[
					'query' => ['register' => $register, 'schema' => $schema, '_limit' => count($contactIds)],
					'_rbac' => false,
					'_multitenancy' => false,
				],
				(new SearchSelection())->ids(service: $objectService, method: 'searchObjects', ids: $contactIds)
			)
		);
	}//end searchContacts()

	/**
	 * The contact ids named as owner on any usage of a product.
	 *
	 * @param ObjectServiceInterface $objectService The object service to read with.
	 * @param string                 $moduleId      The product's id.
	 *
	 * @return array<int, string> The contact ids, each once.
	 */
	private function ownerContactIds(ObjectServiceInterface $objectService, string $moduleId): array {
		$ids = [];
		foreach ((array) $this->usagesOfProduct(objectService: $objectService, moduleId: $moduleId) as $usage) {
			$ids = $this->withOwnerIds(ids: $ids, usage: $usage->getObject());
		}

		return $ids;
	}//end ownerContactIds()

	/**
	 * Read the usages of a product.
	 *
	 * @param ObjectServiceInterface $objectService The object service to read with.
	 * @param string                 $moduleId      The product's id.
	 *
	 * @return array<int, mixed>|int The usage objects.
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
	 * Add the owner ids of one usage to a list, skipping ids already in it.
	 *
	 * @param array<int, string>   $ids   The ids so far.
	 * @param array<string, mixed> $usage The usage's data.
	 *
	 * @return array<int, string> The ids with the usage's owners added.
	 */
	private function withOwnerIds(array $ids, array $usage): array {
		foreach (self::OWNER_FIELDS as $field) {
			$id = $this->referenceId(value: ($usage[$field] ?? null));
			if ($id !== null && in_array($id, $ids, true) === false) {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end withOwnerIds()
}//end class
