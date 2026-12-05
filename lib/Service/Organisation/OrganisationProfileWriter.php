<?php

/**
 * Stackiq Organisation Profile Writer
 *
 * Writes the catalogue facts of a joined organisation record onto its
 * organisation profile, once organisations resolve to OpenRegister's shared
 * organisation.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use RuntimeException;

/**
 * Send the catalogue-facts half of an organisation record to its profile.
 *
 * The write half of OrganisationProfileReader. The shared organisation is
 * OpenRegister's and holds the identity; a catalogue fact (status, publication
 * dates, Contacts entry and the rest of OrganisationProfilePlan::OWN_PROPERTIES)
 * written to it would be dropped. So a writer that changes a catalogue fact
 * saves it here: onto the organisation's existing profile, or onto a new one
 * that references the organisation. The identity half is never written.
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
class OrganisationProfileWriter {

	/**
	 * Constructor.
	 *
	 * @param OrganisationProfileReader     $reader         Finds the profile target and the existing profile.
	 * @param RegisterConfigReaderInterface $registerConfig Gives OpenRegister's object service.
	 */
	public function __construct(
		private readonly OrganisationProfileReader $reader,
		private readonly RegisterConfigReaderInterface $registerConfig,
	) {
	}//end __construct()

	/**
	 * Whether an organisation's catalogue facts live on its profile.
	 *
	 * @return bool True once organisations resolve to the shared organisation and the profile schema is there.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function isOnProfile(): bool {
		return ($this->reader->profileTarget() !== null);
	}//end isOnProfile()

	/**
	 * One organisation record with its profile's catalogue facts joined on.
	 *
	 * @param string               $organisationUuid The organisation's uuid.
	 * @param array<string, mixed> $record           The organisation as read from the shared organisation.
	 *
	 * @return array<string, mixed> The record, with its own `id` (or none) as it came in.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function read(string $organisationUuid, array $record): array {
		$probe       = $record;
		$probe['id'] = $organisationUuid;
		$joined      = $this->reader->joinOne(organisation: $probe);

		unset($joined['id']);
		if (array_key_exists('id', $record) === true) {
			$joined['id'] = $record['id'];
		}

		return $joined;
	}//end read()

	/**
	 * Save the catalogue facts of a joined record onto the organisation's profile.
	 *
	 * The profile's other values stay; the record's catalogue facts replace
	 * theirs, and `organization` always names the organisation.
	 *
	 * @param string               $organisationUuid The organisation's uuid.
	 * @param array<string, mixed> $record           The joined organisation record.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When there is no profile to write to, or OpenRegister is unavailable.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function save(string $organisationUuid, array $record): void {
		$target = $this->reader->profileTarget();
		if ($target === null) {
			throw new RuntimeException('Organisations do not resolve to the shared organisation: there is no profile to write.');
		}

		$objectService = $this->registerConfig->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is unavailable.');
		}

		$own      = (new OrganisationProfileOverlay())->split(record: $record)['own'];
		$existing = ($this->reader->profileOf(organisationUuid: $organisationUuid) ?? []);
		$id       = (new OrganisationProfilePlan())->idOf(object: $existing);
		unset($existing['@self']);

		$objectService->saveObject(
			object: array_merge($existing, $own, ['organization' => $organisationUuid]),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']),
				uuid: $id
			)
		);
	}//end save()
}//end class
