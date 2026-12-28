<?php

/**
 * Owner User Lookup.
 *
 * Turns the owners of a product's usages, or a list of contact person ids, into
 * Nextcloud user ids. It only reads; the maintenance recipient service records
 * the result.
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
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\IUserManager;

/**
 * Resolves usage owners and contact people to Nextcloud user ids.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
final class OwnerUserLookup {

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
	 * The Nextcloud users that own the usages of a product.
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
			$uid = $this->people->userIdFor(person: $person->getObject());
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
	 * The contact person objects with these ids, read without RBAC.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param array<int, string>     $contactIds    The contact person ids.
	 *
	 * @return array<int, ObjectEntityInterface> The people found; none when contactPerson is not configured.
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
	 * The contact person objects with these ids.
	 *
	 * OpenRegister main takes the id selection as one SearchOptions argument and
	 * older releases take `ids`; SearchSelection picks the one this install has.
	 * A failed read is thrown.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param mixed                  $register      The contact person register id.
	 * @param mixed                  $schema        The contact person schema id.
	 * @param array<int, string>     $contactIds    The ids to fetch.
	 *
	 * @return array The matching objects.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchSelection is a stateless adapter between OpenRegister search signatures.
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
			$ids = $this->withOwnerIds(ids: $ids, usage: $usage->getObject());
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
	private function withOwnerIds(array $ids, array $usage): array {
		foreach (self::OWNER_FIELDS as $field) {
			$id = (new RelationReference())->idOf(value: ($usage[$field] ?? null));
			if ($id !== null && in_array($id, $ids, true) === false) {
				$ids[] = $id;
			}
		}

		return $ids;
	}//end withOwnerIds()
}//end class
