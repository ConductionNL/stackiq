<?php

/**
 * Stackiq Organisation Profile Plan
 *
 * Works out which organisation profiles to create or fill so the catalogue's
 * own facts survive the move onto OpenRegister's shared organisation.
 *
 * @category Service
 * @package  OCA\Stackiq\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Organisation;

/**
 * The profile writes that carry each local organisation's own facts onto its profile.
 *
 * `openregister:organisations:adopt` moves an organisation's identity facet onto
 * OpenRegister's Organisation and keeps its uuid, but a property Organisation
 * does not declare is reported, not moved. The catalogue's own facts (its
 * Contacts entry, contact persons, participations, status, publication dates
 * and the rest) live on the `catalogOrganization` profile instead, keyed by
 * that same uuid. This plan copies them there BEFORE adopt runs.
 *
 * Fill, never overwrite: a profile value that is already set is left alone,
 * so a second run, or a run after someone edited a profile, changes nothing it
 * should not. Pure: it reads arrays and returns arrays, the command does the I/O.
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
 */
class OrganisationProfilePlan {

	/**
	 * The `organization` properties the shared organisation has no column for.
	 *
	 * Exactly the `catalogOrganization` properties besides its `organization`
	 * reference; CatalogOrganizationRegisterShapeTest keeps the two equal.
	 *
	 * @var array<int, string>
	 */
	public const OWN_PROPERTIES = [
		'xml',
		'contactsUid',
		'contactpersonen',
		'deelnames',
		'participants',
		'status',
		'mergedInto',
		'publicationDate',
		'depublicationDate',
		'samenwerkingtype',
		'registeredBy',
		'inhabitants',
		'legacyId',
		'website',
		'registrationNumber',
		'registrationContactName',
		'registrationContactEmail',
	];

	/**
	 * The profile writes the local organisations need.
	 *
	 * @param array<int, array<string, mixed>> $organisations The local organisation objects.
	 * @param array<int, array<string, mixed>> $profiles      The existing profile objects.
	 *
	 * @return array<int, array{organization: string, profile: ?string, data: array<string, mixed>}>
	 *         One entry per profile to write: `profile` is the existing profile's
	 *         id, or null for a new one; `data` holds only the properties to set.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	public function plan(array $organisations, array $profiles): array {
		$existing = self::profilesByOrganisation(profiles: $profiles);
		$writes   = [];

		foreach ($organisations as $organisation) {
			$uuid = self::idOf(object: $organisation);
			if ($uuid === null) {
				continue;
			}

			$profile = ($existing[$uuid] ?? null);
			$data    = $this->missingOwnFacts(organisation: $organisation, profile: ($profile ?? []));
			if ($profile === null) {
				$writes[] = ['organization' => $uuid, 'profile' => null, 'data' => (['organization' => $uuid] + $data)];
				continue;
			}

			if ($data !== []) {
				$writes[] = ['organization' => $uuid, 'profile' => self::idOf(object: $profile), 'data' => $data];
			}
		}

		return $writes;
	}//end plan()

	/**
	 * The existing profiles, keyed by the organisation they belong to; the first one wins.
	 *
	 * @param array<int, array<string, mixed>> $profiles The profile objects.
	 *
	 * @return array<string, array<string, mixed>> The profiles by organisation uuid.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public static function profilesByOrganisation(array $profiles): array {
		$byOrganisation = [];
		foreach ($profiles as $profile) {
			$organisation = ($profile['organization'] ?? null);
			if (is_string($organisation) === false || $organisation === '' || isset($byOrganisation[$organisation]) === true) {
				continue;
			}

			$byOrganisation[$organisation] = $profile;
		}

		return $byOrganisation;
	}//end profilesByOrganisation()

	/**
	 * The organisation's own facts the profile does not hold yet.
	 *
	 * @param array<string, mixed> $organisation The local organisation object.
	 * @param array<string, mixed> $profile      The profile, or an empty array.
	 *
	 * @return array<string, mixed> The properties to set on the profile.
	 */
	private function missingOwnFacts(array $organisation, array $profile): array {
		$data = [];
		foreach (self::OWN_PROPERTIES as $property) {
			$value = ($organisation[$property] ?? null);
			if (self::isEmpty(value: $value) === true || self::isEmpty(value: ($profile[$property] ?? null)) === false) {
				continue;
			}

			$data[$property] = $value;
		}

		return $data;
	}//end missingOwnFacts()

	/**
	 * Whether a value holds nothing worth copying.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for null, an empty string and an empty list.
	 */
	private static function isEmpty(mixed $value): bool {
		return ($value === null || $value === '' || $value === []);
	}//end isEmpty()

	/**
	 * An object's uuid, from its metadata or its top level.
	 *
	 * @param array<string, mixed> $object The object.
	 *
	 * @return string|null The uuid, or null when it has none.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public static function idOf(array $object): ?string {
		$id = ($object['@self']['id'] ?? $object['id'] ?? null);
		if (is_string($id) === false || $id === '') {
			return null;
		}

		return $id;
	}//end idOf()
}//end class
