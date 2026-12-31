<?php

/**
 * Stackiq Organisation Profile Reader
 *
 * Reads the organisation profiles of a set of organisations and joins their
 * catalogue facts onto them, once organisations resolve to OpenRegister's
 * shared organisation.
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

use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Join the catalogue facts of each organisation's profile onto it, for a reader.
 *
 * The I/O half of OrganisationProfileOverlay. While organisations resolve to
 * this app's own `organization` schema the catalogue facts are on the
 * organisation itself, so the organisations are returned as they are. Once
 * they resolve to OpenRegister's `nc-organisation`, the facts live on the
 * `catalogOrganization` profiles in this app's catalogue register; those
 * referencing the given organisations are read and joined on.
 *
 * Failing open: when the profiles cannot be read, the organisations are
 * returned without their catalogue facts rather than not at all, and the
 * failure is logged.
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
class OrganisationProfileReader {

	/**
	 * The slug of OpenRegister's shared organisation projection.
	 */
	public const SHARED_SCHEMA = 'nc-organisation';

	/**
	 * The slug of this app's organisation profile schema.
	 */
	public const PROFILE_SCHEMA = 'catalogOrganization';

	/**
	 * The parties whose active profile is public, as the profile's read rules say.
	 *
	 * `registeredBy` mirrors the organisation's type (RegisteredByFromOrganisation),
	 * so these stand in for the local schema's `type: Municipality|Collaboration`
	 * rules, whose `type` is the shared organisation's identity facet.
	 */
	public const PUBLIC_ACTIVE_PARTIES = ['Supplier', 'Municipality', 'Collaboration'];

	/**
	 * The most profiles one "every published organisation" question reads.
	 */
	private const ALL_PROFILES = 5000;

	/**
	 * Constructor.
	 *
	 * @param RegisterConfigReaderInterface $registerConfig The register and schema lookups and the object service.
	 * @param ContainerInterface            $container      Resolves OpenRegister's schema mapper lazily.
	 * @param LoggerInterface               $logger         Logs a profile read that failed.
	 */
	public function __construct(
		private readonly RegisterConfigReaderInterface $registerConfig,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The organisations, each with its profile's catalogue facts joined on.
	 *
	 * @param array<int, array<string, mixed>> $organisations The organisations, as read from the organisation schema.
	 *
	 * @return array<int, array<string, mixed>> The organisations, in their order.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function join(array $organisations): array {
		$uuids = $this->uuidsOf(organisations: $organisations);
		if ($uuids === []) {
			return $organisations;
		}

		$target = $this->profileTarget();
		if ($target === null) {
			return $organisations;
		}

		$profiles = $this->profilesOf(uuids: $uuids, target: $target);

		return (new OrganisationProfileOverlay())->overlay(organisations: $organisations, profiles: $profiles);
	}//end join()

	/**
	 * One organisation with its profile's catalogue facts joined on.
	 *
	 * @param array<string, mixed> $organisation The organisation, as read from the organisation schema.
	 *
	 * @return array<string, mixed> The organisation.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function joinOne(array $organisation): array {
		return ($this->join(organisations: [$organisation])[0] ?? $organisation);
	}//end joinOne()

	/**
	 * One stored organisation's data with its profile's catalogue facts joined on.
	 *
	 * For readers that hold an object's data without its id (OpenRegister's
	 * `getObject()`): the id is lent for the join and taken off again, so the
	 * data comes back in the shape it went in, plus the profile's facts.
	 *
	 * @param string               $uuid The organisation's uuid.
	 * @param array<string, mixed> $data The organisation's data.
	 *
	 * @return array<string, mixed> The data, with `status`, the contact persons and the
	 *                              other catalogue facts from the profile when there is one.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function joinObject(string $uuid, array $data): array {
		if ($uuid === '') {
			return $data;
		}

		$joined = $this->joinOne(organisation: ['id' => $uuid] + $data);
		if (array_key_exists('id', $data) === false) {
			unset($joined['id']);
		}

		return $joined;
	}//end joinObject()

	/**
	 * The profile of one organisation, or null when it has none or organisations are local.
	 *
	 * @param string $organisationUuid The organisation's uuid.
	 *
	 * @return array<string, mixed>|null The profile, with its `@self`.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function profileOf(string $organisationUuid): ?array {
		$target = $this->profileTarget();
		if ($target === null || $organisationUuid === '') {
			return null;
		}

		$profiles = $this->profilesOf(uuids: [$organisationUuid], target: $target);

		return ((new OrganisationProfilePlan())->profilesByOrganisation(profiles: $profiles)[$organisationUuid] ?? null);
	}//end profileOf()

	/**
	 * The shared organisations whose profile is published as open data at this moment.
	 *
	 * Published means what the profile's own public read rules open: a
	 * `publicationDate` that is set and not in the future with no
	 * `depublicationDate` that has passed, or an `Active` status registered by a
	 * supplier, a municipality or a collaboration. Answers OpenRegister's
	 * organisation publication question (REQ-ORP-108), so the shared organisation
	 * is readable wherever its profile is.
	 *
	 * @param array<int, string>|null $candidates The organisation uuids asked about, or null for all.
	 * @param string                  $now        The moment, ISO-8601.
	 *
	 * @return array<int, string> The published organisation uuids; none while organisations are local.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function publishedOrganisations(?array $candidates, string $now): array {
		if ($candidates === []) {
			return [];
		}

		$target = $this->profileTarget();
		if ($target === null) {
			return [];
		}

		$profiles = $this->profilesOf(uuids: $candidates, target: $target);
		return $this->publishedUuids(profiles: $profiles, now: $now);
	}//end publishedOrganisations()

	/**
	 * The organisations whose profile is published or belongs to a public party.
	 *
	 * @param array<int, mixed> $profiles The profile objects.
	 * @param string            $now      The current time.
	 *
	 * @return array<int, string>
	 */
	private function publishedUuids(array $profiles, string $now): array {
		$published = [];
		foreach ((new OrganisationProfilePlan())->profilesByOrganisation(profiles: $profiles) as $uuid => $profile) {
			if (self::isPublished(profile: $profile, now: $now) === true || self::isPublicParty(profile: $profile) === true) {
				$published[] = (string) $uuid;
			}
		}

		return $published;
	}//end publishedUuids()

	/**
	 * Whether a profile is published at a moment.
	 *
	 * @param array<string, mixed> $profile The profile.
	 * @param string               $now     The moment, ISO-8601.
	 *
	 * @return bool True when its publication date has come and no depublication date has.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public static function isPublished(array $profile, string $now): bool {
		$from  = self::moment(value: ($profile['publicationDate'] ?? null));
		$until = self::moment(value: ($profile['depublicationDate'] ?? null));
		$at    = self::moment(value: $now);
		if ($from === null || $at === null || $from > $at) {
			return false;
		}

		return ($until === null || $until > $at);
	}//end isPublished()

	/**
	 * Whether a profile is public by its party: active and registered by a public party.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return bool True when its status is Active and its registeredBy is one of PUBLIC_ACTIVE_PARTIES.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public static function isPublicParty(array $profile): bool {
		if (($profile['status'] ?? null) !== 'Active') {
			return false;
		}

		return in_array(($profile['registeredBy'] ?? null), self::PUBLIC_ACTIVE_PARTIES, true);
	}//end isPublicParty()

	/**
	 * A date value as a timestamp.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null The timestamp, or null when it is not a readable date.
	 */
	private static function moment(mixed $value): ?int {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		$time = strtotime($value);
		if ($time === false) {
			return null;
		}

		return $time;
	}//end moment()

	/**
	 * The uuids of the organisations, without duplicates.
	 *
	 * @param array<int, array<string, mixed>> $organisations The organisations.
	 *
	 * @return array<int, string> The uuids.
	 */
	private function uuidsOf(array $organisations): array {
		$plan  = new OrganisationProfilePlan();
		$uuids = [];
		foreach ($organisations as $organisation) {
			$uuid = $plan->idOf(object: $organisation);
			if ($uuid !== null) {
				$uuids[$uuid] = $uuid;
			}
		}

		return array_values($uuids);
	}//end uuidsOf()

	/**
	 * Where the profiles live, when organisations resolve to the shared organisation.
	 *
	 * @return array{register: int, schema: int}|null The catalogue register and the profile schema,
	 *                                                or null while organisations are local or either is missing.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function profileTarget(): ?array {
		$ids = $this->profileIds();
		if ($ids === null || $ids['register'] === 0 || $ids['schema'] === 0) {
			return null;
		}

		return $ids;
	}//end profileTarget()

	/**
	 * The register and profile schema ids, or null while organisations are local or the lookup fails.
	 *
	 * @return array{register: int, schema: int}|null
	 */
	private function profileIds(): ?array {
		try {
			$schemaMapper = $this->container->get('OCA\\OpenRegister\\Db\\SchemaMapper');
			return $this->lookupProfileIds(schemaMapper: $schemaMapper);
		} catch (Throwable $e) {
			$this->logger->debug('Organisation profiles: no profile schema to read', ['error' => $e->getMessage()]);
			return null;
		}
	}//end profileIds()

	/**
	 * Look the register and profile schema ids up; null while organisations are local or no register is configured.
	 *
	 * @param object $schemaMapper OpenRegister's schema mapper.
	 *
	 * @return array{register: int, schema: int}|null The ids, or null.
	 *
	 * @throws Throwable When a schema cannot be resolved.
	 */
	private function lookupProfileIds(object $schemaMapper): array|null {
		$shared = (int) $schemaMapper->find(self::SHARED_SCHEMA)->getId();
		if ($this->registerConfig->getSchemaIdForObjectType('organization') !== $shared) {
			return null;
		}

		$profile  = (int) $schemaMapper->find(self::PROFILE_SCHEMA)->getId();
		$register = $this->registerConfig->getVoorzieningenRegisterId();
		if ($register === null) {
			return null;
		}

		return ['register' => $register, 'schema' => $profile];
	}//end lookupProfileIds()

	/**
	 * The profiles referencing the organisations, as arrays.
	 *
	 * @param array<int, string>|null           $uuids  The organisation uuids, or null for every profile.
	 * @param array{register: int, schema: int} $target The catalogue register and the profile schema.
	 *
	 * @return array<int, array<string, mixed>> The profiles; empty when they cannot be read.
	 */
	private function profilesOf(?array $uuids, array $target): array {
		try {
			// The search's `_limit` is set by profileQuery().
			$found = $this->registerConfig->getObjectService()?->searchObjects(
				query: $this->profileQuery(uuids: $uuids, target: $target),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('Organisation profiles could not be read', ['error' => $e->getMessage()]);
			return [];
		}

		return $this->profileArrays(found: $found);
	}//end profilesOf()

	/**
	 * The search query for the profiles of the organisations, or of every profile.
	 *
	 * @param array<int, string>|null           $uuids  The organisation uuids, or null for every profile.
	 * @param array{register: int, schema: int} $target The catalogue register and the profile schema.
	 *
	 * @return array<string, mixed> The query.
	 */
	private function profileQuery(?array $uuids, array $target): array {
		$query = ['@self' => ['register' => $target['register'], 'schema' => $target['schema']], '_limit' => self::ALL_PROFILES];
		if ($uuids !== null) {
			$query['organization'] = $uuids;
			$query['_limit']       = max(count($uuids), 1) * 2;
		}

		return $query;
	}//end profileQuery()

	/**
	 * The found profiles as arrays; anything that is not a profile is left out.
	 *
	 * @param mixed $found What the search returned.
	 *
	 * @return array<int, array<string, mixed>> The profiles.
	 */
	private function profileArrays(mixed $found): array {
		if (is_array($found) === false) {
			return [];
		}

		$profiles = [];
		foreach ($found as $profile) {
			if (is_object($profile) === true && method_exists($profile, 'jsonSerialize') === true) {
				$profile = $profile->jsonSerialize();
			}

			$profiles[] = $profile;
		}

		return array_values(array_filter($profiles, 'is_array'));
	}//end profileArrays()
}//end class
