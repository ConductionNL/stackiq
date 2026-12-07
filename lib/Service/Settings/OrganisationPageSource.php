<?php

/**
 * Organisation Page Source for Stackiq
 *
 * Where the manifest pages read an organisation from: this app's own
 * `organization` schema on an un-migrated instance, OpenRegister's shared
 * `nc-organisation` projection once organisations resolve to it.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Settings;

use stdClass;

/**
 * Answers the three `@resolve:` sentinels the organisation pages read.
 *
 * `organisation_register`, `organisation_schema` and `organisation_index_filter`
 * in src/manifest.json. On a local instance they answer what the pages read
 * before (the catalogue register, `organization`, the status filter that hides
 * merge tombstones), so nothing changes there.
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
class OrganisationPageSource {

	/**
	 * The local organisation schema's slug.
	 */
	public const LOCAL_SCHEMA = 'organization';

	/**
	 * OpenRegister's shared organisation projection's slug.
	 */
	public const SHARED_SCHEMA = 'nc-organisation';

	/**
	 * The statuses the Organisations index lists on the local schema.
	 *
	 * Leaves out `merged`: a merge tombstone stays readable by its uuid but is
	 * never listed. Coupled to the local schema's status enum.
	 *
	 * @var array<int, string>
	 */
	public const LOCAL_LISTED_STATUSES = ['Draft', 'Active', 'Inactive'];

	/**
	 * The shared organisation's register id, once looked up; false before.
	 *
	 * @var int|null|false
	 */
	private int|null|false $sharedRegisterId = false;

	/**
	 * Constructor
	 *
	 * @param CatalogueLocator $catalogueLocator Where the catalogue's objects live.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CatalogueLocator $catalogueLocator,
	) {
	}//end __construct()

	/**
	 * The register the organisation pages read from.
	 *
	 * @param string|null $catalogueRegister The catalogue register sentinel's value, for a local organisation.
	 *
	 * @return string|null The register id, or null when neither is known.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function register(?string $catalogueRegister): ?string {
		$shared = $this->sharedRegisterId();
		if ($shared !== null) {
			return (string)$shared;
		}

		return $catalogueRegister;
	}//end register()

	/**
	 * The schema the organisation pages read.
	 *
	 * @return string The schema slug.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function schema(): string {
		if ($this->sharedRegisterId() !== null) {
			return self::SHARED_SCHEMA;
		}

		return self::LOCAL_SCHEMA;
	}//end schema()

	/**
	 * The Organisations index's fixed filter.
	 *
	 * The local schema's status filter hides merge tombstones. The shared
	 * projection carries no `status` (it is a catalogue fact, on the profile),
	 * and a filter on a property a record cannot hold lists nothing, so there
	 * the index is unfiltered: OpenRegister merges organisations itself.
	 *
	 * @return array<string, array<int, string>>|stdClass The filter map; an empty object for none.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function indexFilter(): array|stdClass {
		if ($this->sharedRegisterId() !== null) {
			return new stdClass();
		}

		return ['status' => self::LOCAL_LISTED_STATUSES];
	}//end indexFilter()

	/**
	 * The shared organisation's register id, looked up once.
	 *
	 * @return int|null The register id, or null for a local organisation.
	 */
	private function sharedRegisterId(): ?int {
		if ($this->sharedRegisterId === false) {
			$this->sharedRegisterId = $this->catalogueLocator->getSharedOrganisationRegisterId();
		}

		return $this->sharedRegisterId;
	}//end sharedRegisterId()
}//end class
