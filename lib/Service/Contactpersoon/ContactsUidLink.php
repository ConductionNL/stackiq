<?php

/**
 * Stackiq ContactsUid Link
 *
 * Reads and writes the `contactsUid` link of a catalogue record, on the
 * record itself or, for an organisation that resolves to the shared
 * organisation, on its organisation profile.
 *
 * @category Service
 * @package  OCA\Stackiq\Service\Contactpersoon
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

namespace OCA\Stackiq\Service\Contactpersoon;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Organisation\OrganisationProfileWriter;

/**
 * Where a record's `contactsUid` link is read from and written to.
 *
 * A target is `['register' => int, 'schema' => int, 'onProfile' => bool]`:
 * where the record lives, and whether its catalogue facts (the link among
 * them) live on its organisation profile instead.
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
class ContactsUidLink {

	/**
	 * Constructor.
	 *
	 * @param OrganisationProfileWriter|null $profiles The organisation profiles; null keeps every link on its record.
	 */
	public function __construct(
		private readonly ?OrganisationProfileWriter $profiles = null,
	) {
	}//end __construct()

	/**
	 * Whether organisations keep their link on their profile.
	 *
	 * @return bool True once organisations resolve to the shared organisation and the profile schema is there.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function organisationsOnProfile(): bool {
		return ($this->profiles?->isOnProfile() === true);
	}//end organisationsOnProfile()

	/**
	 * The record with the catalogue facts its link is read from.
	 *
	 * @param array<string, mixed>                                $data   The record as read.
	 * @param string                                              $uuid   The record's uuid, or '' for none.
	 * @param array{register: int, schema: int, onProfile: bool} $target Where the record lives.
	 *
	 * @return array<string, mixed> The record, with its profile's facts joined on when the link lives there.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function read(array $data, string $uuid, array $target): array {
		if ($this->isOnProfile(uuid: $uuid, target: $target) === false) {
			return $data;
		}

		return $this->profiles->read(organisationUuid: $uuid, record: $data);
	}//end read()

	/**
	 * Save a record with its refreshed link, as a system write, to its profile when the link lives there.
	 *
	 * @param object                                              $objectService The OpenRegister ObjectService.
	 * @param array<string, mixed>                                $data          The record with its new contactsUid.
	 * @param string                                              $uuid          The record's uuid, or '' for none.
	 * @param array{register: int, schema: int, onProfile: bool} $target        Where the record lives.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function save(object $objectService, array $data, string $uuid, array $target): void {
		if ($this->isOnProfile(uuid: $uuid, target: $target) === true) {
			$this->profiles->save(organisationUuid: $uuid, record: $data);
			return;
		}

		$objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']),
				uuid: $this->uuidOrNull(uuid: $uuid)
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()

	/**
	 * An empty uuid means "create a new object": answer null for it.
	 *
	 * @param string $uuid The uuid, possibly empty
	 *
	 * @return string|null The uuid, or null when it is empty
	 */
	private function uuidOrNull(string $uuid): ?string {
		if ($uuid === '') {
			return null;
		}

		return $uuid;
	}//end uuidOrNull()

	/**
	 * Whether this record's link lives on its organisation profile.
	 *
	 * @param string                                              $uuid   The record's uuid, or '' for none.
	 * @param array{register: int, schema: int, onProfile: bool} $target Where the record lives.
	 *
	 * @return bool True for an organisation with a uuid on the shared organisation.
	 *
	 * @psalm-assert-if-true OrganisationProfileWriter $this->profiles
	 */
	private function isOnProfile(string $uuid, array $target): bool {
		return ($target['onProfile'] === true && $uuid !== '' && $this->profiles !== null);
	}//end isOnProfile()
}//end class
