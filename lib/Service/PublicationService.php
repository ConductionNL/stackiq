<?php

/**
 * Publication Service.
 *
 * Open-data publish / depublish of catalog entries using the LIVE OpenRegister
 * RBAC publication model: "published" = a `publicatiedatum` (publication date)
 * in the past/present on the object, surfaced anonymously by the schema's
 * `authorization.read` rule `{group:public, match:{publicatiedatum:{$lte:$now}}}`.
 *
 * Publishing sets `publicatiedatum` (and clears any `depublicatiedatum`) via the
 * OpenRegister `ObjectService::saveObject()` abstraction (ADR-022) — there is no
 * app-local `published` flag and the deprecated/removed `@self.published`
 * predicate and `ObjectService::publish()` are NOT used.
 *
 * Depublishing sets `depublicatiedatum` and clears `publicatiedatum`, so the
 * `$lte:$now` predicate no longer matches and the entry leaves the anonymous
 * (public + federation) read surface.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/open-data-publishing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Kernel\Contracts\PublicationServiceInterface;
use OCA\Stackiq\Service\Organisation\OrganisationProfileWriter;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Sets/clears the publicatiedatum publish gate on catalog entries.
 */
class PublicationService implements PublicationServiceInterface {
	/**
	 * The object types that carry the open-data publish gate
	 * (publicatiedatum/depublicatiedatum + the public read predicate).
	 *
	 * @var array<int,string>
	 */
	public const PUBLISHABLE_TYPES = ['catalogService', 'module', 'connection', 'organization'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (lazy OR lookup).
	 * @param ObjectTypeLocatorInterface $settingsService Resolves register/schema ids.
	 * @param LoggerInterface $logger Logger.
	 * @param OrganisationProfileWriter|null $profiles Where an organisation's publication dates go once organisations
	 *                                                 resolve to the shared organisation; null keeps them on the entry.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ObjectTypeLocatorInterface $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ?OrganisationProfileWriter $profiles = null,
	) {
	}//end __construct()

	/**
	 * Whether the given object type is publishable as open data.
	 *
	 * @param string $objectType The catalog object type.
	 *
	 * @return bool True when the type carries the publish gate.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 */
	#[Override]
	public function isPublishableType(string $objectType): bool {
		return in_array($objectType, self::PUBLISHABLE_TYPES, true);
	}//end isPublishableType()

	/**
	 * Resolve the data bag of a catalog entry, with its register/schema, so the
	 * caller can run an ownership (IDOR) check before mutating it.
	 *
	 * @param string $objectType The catalog object type.
	 * @param string $uuid The entry uuid.
	 *
	 * @return array{register:int, schema:int, data:array<string,mixed>, onProfile?:bool}|null
	 *                                                                        The resolved entry, or null when not resolvable/found.
	 *                                                                        `onProfile` marks an organisation whose catalogue
	 *                                                                        facts were joined on from its profile.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	#[Override]
	public function resolveEntry(string $objectType, string $uuid): ?array {
		if ($this->isPublishableType(objectType: $objectType) === false) {
			return null;
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$schemaId = $this->settingsService->getSchemaIdForObjectType($objectType);
		$registerId = $this->settingsService->getRegisterIdForObjectType($objectType);
		if ($schemaId === null || $registerId === null) {
			$this->logger->warning('PublicationService: register/schema not configured', ['objectType' => $objectType]);
			return null;
		}

		try {
			$entity = $objectService->find(
				id: $uuid,
				options: new ObjectFindOptions(register: (string)$registerId, schema: (string)$schemaId)
			);
		} catch (\Throwable $e) {
			$this->logger->debug('PublicationService: entry not found', ['objectType' => $objectType, 'uuid' => $uuid]);
			return null;
		}

		if ($entity === null) {
			return null;
		}

		$entry = [
			'register' => (int)$registerId,
			'schema' => (int)$schemaId,
			'data' => $entity->getObject(),
		];

		return $this->withProfile(objectType: $objectType, uuid: $uuid, entry: $entry);
	}//end resolveEntry()

	/**
	 * An organisation entry with its profile's catalogue facts, once organisations resolve to the shared organisation.
	 *
	 * The publication dates of a shared organisation live on its profile, so the
	 * entry reads them from there and `save()` writes them back there.
	 *
	 * @param string $objectType The catalog object type.
	 * @param string $uuid The entry uuid.
	 * @param array{register:int, schema:int, data:array<string,mixed>} $entry The entry as read.
	 *
	 * @return array{register:int, schema:int, data:array<string,mixed>, onProfile?:bool} The entry.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function withProfile(string $objectType, string $uuid, array $entry): array {
		if ($objectType !== 'organization' || $this->profiles === null || $this->profiles->isOnProfile() === false) {
			return $entry;
		}

		$entry['data']      = $this->profiles->read(organisationUuid: $uuid, record: $entry['data']);
		$entry['onProfile'] = true;
		return $entry;
	}//end withProfile()

	/**
	 * Publish a catalog entry as open data: set `publicatiedatum` to now (when
	 * not already set) and clear any `depublicatiedatum`. The schema's public
	 * read predicate then makes the entry anonymously visible.
	 *
	 * The caller MUST have authorized the mutation (ownership/manage check) —
	 * this service performs the write only; it is never reachable from an
	 * unauthenticated route.
	 *
	 * @param string $objectType The catalog object type.
	 * @param string $uuid The entry uuid.
	 * @param string|null $when Optional ISO-8601 publication moment
	 *                          (defaults to now); a future value keeps
	 *                          the entry hidden until that moment.
	 *
	 * @return array{ok:bool, reason:string, publicationDate:?string} Result.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 */
	#[Override]
	public function publish(string $objectType, string $uuid, ?string $when = null): array {
		$entry = $this->resolveEntry(objectType: $objectType, uuid: $uuid);
		if ($entry === null) {
			return ['ok' => false, 'reason' => 'entry not resolvable', 'publicationDate' => null];
		}

		$publicationDate = $this->normaliseDate(when: $when) ?? $this->now();

		$entry['data']['publicationDate']   = $publicationDate;
		$entry['data']['depublicationDate'] = null;
		$entry['publicationDate']           = $publicationDate;
		$entry['action']                    = 'published';

		return $this->save(objectType: $objectType, uuid: $uuid, entry: $entry);
	}//end publish()

	/**
	 * Depublish a catalog entry: set `depublicatiedatum` to now and clear
	 * `publicatiedatum`, so the `$lte:$now` public predicate no longer matches
	 * and the entry leaves the anonymous + federation read surface.
	 *
	 * @param string $objectType The catalog object type.
	 * @param string $uuid The entry uuid.
	 *
	 * @return array{ok:bool, reason:string, publicationDate:?string} Result.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 */
	#[Override]
	public function depublish(string $objectType, string $uuid): array {
		$entry = $this->resolveEntry(objectType: $objectType, uuid: $uuid);
		if ($entry === null) {
			return ['ok' => false, 'reason' => 'entry not resolvable', 'publicationDate' => null];
		}

		$entry['data']['publicationDate']   = null;
		$entry['data']['depublicationDate'] = $this->now();
		$entry['publicationDate']           = null;
		$entry['action']                    = 'depublished';

		return $this->save(objectType: $objectType, uuid: $uuid, entry: $entry);
	}//end depublish()

	/**
	 * Persist the mutated data bag via the OpenRegister ObjectService.
	 *
	 * @param string $objectType The object type (logging).
	 * @param string $uuid The entry uuid.
	 * @param array<string,mixed> $entry The resolved entry (register, schema) with its mutated data bag,
	 *                                   the resulting publicationDate and the action ('published'|'depublished').
	 *
	 * @return array{ok:bool, reason:string, publicationDate:?string} Result.
	 */
	private function save(string $objectType, string $uuid, array $entry): array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return ['ok' => false, 'reason' => 'ObjectService unavailable', 'publicationDate' => null];
		}

		try {
			$this->persist(objectService: $objectService, uuid: $uuid, entry: $entry);
		} catch (\Throwable $e) {
			$this->logger->error('PublicationService: save failed', ['objectType' => $objectType, 'uuid' => $uuid, 'error' => $e->getMessage()]);
			return ['ok' => false, 'reason' => $e->getMessage(), 'publicationDate' => null];
		}

		return $this->saved(objectType: $objectType, uuid: $uuid, entry: $entry);
	}//end save()

	/**
	 * Write the entry's data bag: to the profile store for a profile entry, else as a register object.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param string              $uuid          The entry uuid.
	 * @param array<string,mixed> $entry         The resolved entry (register, schema, data, onProfile).
	 *
	 * @return void
	 */
	private function persist(ObjectServiceInterface $objectService, string $uuid, array $entry): void {
		if (($entry['onProfile'] ?? false) === true && $this->profiles !== null) {
			$this->profiles->save(organisationUuid: $uuid, record: $entry['data']);
			return;
		}

		$objectService->saveObject(
			object: $entry['data'],
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $entry['register'], schema: $entry['schema']),
				uuid: $uuid
			)
		);
	}//end persist()

	/**
	 * Log a saved publication change and report it.
	 *
	 * @param string $objectType The object type (logging).
	 * @param string $uuid The entry uuid.
	 * @param array<string,mixed> $entry The entry with its resulting publicationDate and action.
	 *
	 * @return array{ok:bool, reason:string, publicationDate:?string} Result.
	 */
	private function saved(string $objectType, string $uuid, array $entry): array {
		$publicationDate = $entry['publicationDate'];
		$action          = $entry['action'];
		$this->logger->info('PublicationService: ' . $action, ['objectType' => $objectType, 'uuid' => $uuid, 'publicationDate' => $publicationDate]);

		return ['ok' => true, 'reason' => $action, 'publicationDate' => $publicationDate];
	}//end saved()

	/**
	 * Normalise a caller-supplied date to a comparable ISO-8601 string, or null
	 * when absent/invalid.
	 *
	 * @param string|null $when The candidate value.
	 *
	 * @return string|null The normalised date, or null.
	 */
	private function normaliseDate(?string $when): ?string {
		if ($when === null || trim($when) === '') {
			return null;
		}

		$timestamp = strtotime($when);
		if ($timestamp === false) {
			return null;
		}

		return gmdate('Y-m-d\TH:i:sP', $timestamp);
	}//end normaliseDate()

	/**
	 * The current moment as a comparable ISO-8601 string.
	 *
	 * @return string Now.
	 */
	private function now(): string {
		return gmdate('Y-m-d\TH:i:sP');
	}//end now()

	/**
	 * Get the OpenRegister ObjectService from the DI container.
	 *
	 * @return ObjectServiceInterface|null The object service, or null when OR is absent.
	 */
	private function getObjectService(): ?ObjectServiceInterface {
		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Throwable $e) {
			$this->logger->error('PublicationService: Failed to get ObjectService', ['exception' => $e->getMessage()]);
			return null;
		}
	}//end getObjectService()
}//end class
