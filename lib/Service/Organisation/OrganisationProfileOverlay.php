<?php

/**
 * Stackiq Organisation Profile Overlay
 *
 * Reads one organisation out of two records: its identity from OpenRegister's
 * shared organisation and its catalogue facts from its organisation profile.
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
 * Join organisations and their profiles for reading, and split a record for writing.
 *
 * Once the organisation lookup resolves to `nc-organisation`, a reader that
 * used to get one `organization` record gets its identity (name, OIN, type and
 * the rest) from the shared organisation and its catalogue facts (Contacts
 * entry, contact persons, participations, status, publication dates and the
 * rest of OrganisationProfilePlan::OWN_PROPERTIES) from the `catalogOrganization`
 * profile that references it. This joins the two so the reader sees the record
 * it always saw, and splits a record back so a writer sends each half to where
 * it lives.
 *
 * The profile is authoritative for the catalogue facts and never touches the
 * identity: an identity property on a profile is ignored. Pure: arrays in,
 * arrays out; the callers do the I/O.
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
class OrganisationProfileOverlay {

	/**
	 * Each organisation with its profile's catalogue facts on it.
	 *
	 * An organisation without a profile is returned as it is. When two profiles
	 * reference one organisation, the first wins, as in OrganisationProfilePlan.
	 *
	 * @param array<int, array<string, mixed>> $organisations The organisations, as read from the shared organisation.
	 * @param array<int, array<string, mixed>> $profiles      The profile objects.
	 *
	 * @return array<int, array<string, mixed>> The organisations, in their order, with the catalogue facts joined on.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function overlay(array $organisations, array $profiles): array {
		$plan           = new OrganisationProfilePlan();
		$byOrganisation = $plan->profilesByOrganisation(profiles: $profiles);
		$joined         = [];

		foreach ($organisations as $organisation) {
			$uuid    = $plan->idOf(object: $organisation);
			$profile = null;
			if ($uuid !== null) {
				$profile = ($byOrganisation[$uuid] ?? null);
			}

			$joined[] = $this->withProfile(organisation: $organisation, profile: $profile);
		}//end foreach

		return $joined;
	}//end overlay()

	/**
	 * Copy the profile's own properties onto an organisation.
	 *
	 * @param array<string, mixed>      $organisation The organisation.
	 * @param array<string, mixed>|null $profile      Its profile, or null when it has none.
	 *
	 * @return array<string, mixed> The organisation, joined with the profile when there is one.
	 */
	private function withProfile(array $organisation, ?array $profile): array {
		if ($profile === null) {
			return $organisation;
		}

		foreach (OrganisationProfilePlan::OWN_PROPERTIES as $property) {
			if (array_key_exists($property, $profile) === true) {
				$organisation[$property] = $profile[$property];
			}
		}

		return $organisation;
	}//end withProfile()

	/**
	 * Split a joined organisation record into what the shared organisation and the profile store.
	 *
	 * `@self` stays with neither half: it is metadata of whichever record it was read from.
	 *
	 * @param array<string, mixed> $record The joined record.
	 *
	 * @return array{identity: array<string, mixed>, own: array<string, mixed>}
	 *         `identity` for the shared organisation, `own` for the profile.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function split(array $record): array {
		unset($record['@self']);

		$own = [];
		foreach (OrganisationProfilePlan::OWN_PROPERTIES as $property) {
			if (array_key_exists($property, $record) === true) {
				$own[$property] = $record[$property];
				unset($record[$property]);
			}
		}

		return ['identity' => $record, 'own' => $own];
	}//end split()
}//end class
