<?php

/**
 * Anonymous self-service registration intake.
 *
 * Hardened entry point for anonymous (self-service) organisation registrations.
 * A submission lands in a MODERATION state — `registratiestatus = pending` —
 * and is deliberately NOT given a `publicatiedatum`, so the public RBAC read
 * gate (`{group:public, match:{publicatiedatum:{$lte:$now}}}`) keeps it invisible
 * to anonymous open-data / federation readers until an admin approves it.
 *
 * The service is write-only to the moderation queue: it validates + sanitises
 * the anonymous payload (required fields, size caps, no caller-controlled
 * status/publicatiedatum/provenance), refuses obvious duplicate pending
 * submissions, and persists via the OpenRegister ObjectService (ADR-022). It
 * never provisions an account or grants any access — approval is a separate,
 * admin-gated step (ModerationService).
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Kernel\Contracts\IntakeServiceInterface;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Validates + queues anonymous organisation registrations as pending.
 */
class IntakeService implements IntakeServiceInterface {
	/**
	 * The catalog object type anonymous registrations create.
	 */
	public const INTAKE_TYPE = 'organization';

	/**
	 * Moderation state of a freshly-submitted anonymous registration.
	 */
	public const STATUS_PENDING = 'pending';

	/**
	 * Required fields on an anonymous intake payload.
	 *
	 * @var array<int,string>
	 */
	public const REQUIRED_FIELDS = ['name'];

	/**
	 * The fields a pending registration is matched on: the same organisation
	 * name, contact e-mail address or KvK/OIN number is the same registration.
	 *
	 * @var array<int,string>
	 */
	public const DUPLICATE_FIELDS = ['name', 'registrationContactEmail', 'registrationNumber'];

	/**
	 * The reason a duplicate of a still-pending registration is refused with.
	 */
	public const DUPLICATE_REASON = 'This organisation has already registered and is waiting for review';

	/**
	 * Maximum number of fields accepted on an anonymous payload (anti-abuse).
	 */
	public const MAX_FIELDS = 60;

	/**
	 * Maximum length of any single string value (anti-abuse).
	 */
	public const MAX_FIELD_LENGTH = 5000;

	/**
	 * Caller-controlled keys that MUST be stripped from an anonymous payload —
	 * a self-service submitter may never set its own moderation state,
	 * publication date, identifiers, or federation provenance.
	 *
	 * @var array<int,string>
	 */
	public const FORBIDDEN_KEYS = [
		'registrationStatus',
		'publicationDate',
		'depublicationDate',
		'_source',
		'id',
		'uuid',
		'beoordeling',
		'owner',
		'_organisation',
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (lazy OR lookup).
	 * @param ObjectTypeLocatorInterface $settingsService Resolves register/schema ids.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ObjectTypeLocatorInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Submit an anonymous organisation registration into the moderation queue.
	 *
	 * Validates + sanitises the payload, refuses a duplicate pending submission
	 * for the same organisation (name, contact e-mail or KvK/OIN number), then persists it with
	 * `registratiestatus = pending` and NO `publicatiedatum` (so the public RBAC
	 * gate keeps it invisible until approval).
	 *
	 * The save runs without RBAC and without multitenancy: the intake is the one
	 * path an anonymous registration may take (rate limit, sanitising, duplicate
	 * check, moderation defaults), so it must not depend on the organisation
	 * schema granting `public` create, which REQ-CLR-019 takes away.
	 *
	 * @param array<string,mixed> $payload The anonymous registration payload.
	 *
	 * @return array{ok:bool, reason:string, uuid:?string, status:?string, duplicate?:bool} Result;
	 *         duplicate is true for a duplicate of a pending registration.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/open-data-publishing/spec.md#requirement-a-new-organisation-signs-itself-up-on-a-public-form-req-clr-019
	 */
	#[Override]
	public function submit(array $payload): array {
		$validation = $this->validate(payload: $payload);
		if ($validation !== null) {
			return ['ok' => false, 'reason' => $validation, 'uuid' => null, 'status' => null];
		}

		$clean = $this->sanitise(payload: $payload);

		$target = $this->resolveTarget();
		if ($target === null) {
			return ['ok' => false, 'reason' => 'intake register/schema not configured', 'uuid' => null, 'status' => null];
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return ['ok' => false, 'reason' => 'ObjectService unavailable', 'uuid' => null, 'status' => null];
		}

		if ($this->hasPendingDuplicate(objectService: $objectService, target: $target, clean: $clean) === true) {
			return [
				'ok' => false,
				'reason' => self::DUPLICATE_REASON,
				'uuid' => null,
				'status' => null,
				'duplicate' => true,
			];
		}

		return $this->storePending(objectService: $objectService, target: $target, clean: $clean);
	}//end submit()

	/**
	 * Stores a sanitised registration as pending moderation. The moderation
	 * defaults are enforced server-side (never from the caller): pending and
	 * no publicationDate, so it stays invisible to the public RBAC gate.
	 *
	 * @param object                          $objectService The OpenRegister ObjectService.
	 * @param array{register:int, schema:int} $target        The intake register/schema.
	 * @param array<string,mixed>             $clean         The sanitised payload.
	 *
	 * @return array{ok:bool, reason:string, uuid:?string, status:?string} The submit result.
	 *
	 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/open-data-publishing/spec.md#requirement-a-new-organisation-signs-itself-up-on-a-public-form-req-clr-019
	 */
	private function storePending(object $objectService, array $target, array $clean): array {
		$clean['registrationStatus'] = self::STATUS_PENDING;
		$clean['publicationDate'] = null;

		try {
			$entity = $objectService->saveObject(
				object: $clean,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $target['register'], schema: $target['schema'])),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->error('IntakeService: submit failed', ['error' => $e->getMessage()]);
			return ['ok' => false, 'reason' => 'could not store registration', 'uuid' => null, 'status' => null];
		}

		$uuid = $this->entityUuid(entity: $entity);
		$this->logger->info(
			'IntakeService: anonymous registration queued (pending)',
			['uuid' => $uuid, 'name' => $clean['name']]
		);

		return ['ok' => true, 'reason' => 'queued for moderation', 'uuid' => $uuid, 'status' => self::STATUS_PENDING];
	}//end storePending()

	/**
	 * Validate an anonymous payload (anti-spam): required fields present, field
	 * count + value sizes capped. Returns a reason string on failure, or null
	 * when the payload is acceptable.
	 *
	 * @param array<string,mixed> $payload The payload.
	 *
	 * @return string|null The rejection reason, or null when valid.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 */
	public function validate(array $payload): ?string {
		if ($payload === []) {
			return 'empty payload';
		}

		if (count($payload) > self::MAX_FIELDS) {
			return 'too many fields';
		}

		return ($this->missingRequiredField(payload: $payload) ?? $this->oversizedValue(payload: $payload));
	}//end validate()

	/**
	 * The rejection reason for the first required field that is absent or blank.
	 *
	 * @param array<string,mixed> $payload The payload.
	 *
	 * @return string|null The rejection reason, or null when every required field is filled.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 */
	private function missingRequiredField(array $payload): ?string {
		foreach (self::REQUIRED_FIELDS as $field) {
			$value = $payload[$field] ?? null;
			if (is_string($value) === false || trim($value) === '') {
				return 'missing required field: ' . $field;
			}
		}

		return null;
	}//end missingRequiredField()

	/**
	 * The rejection reason when any string value exceeds the maximum length.
	 *
	 * @param array<string,mixed> $payload The payload.
	 *
	 * @return string|null The rejection reason, or null when every value fits.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 */
	private function oversizedValue(array $payload): ?string {
		foreach ($payload as $value) {
			if (is_string($value) === true && strlen($value) > self::MAX_FIELD_LENGTH) {
				return 'field value exceeds the maximum length';
			}
		}

		return null;
	}//end oversizedValue()

	/**
	 * Strip the caller-controlled / privileged keys from an anonymous payload.
	 *
	 * @param array<string,mixed> $payload The raw payload.
	 *
	 * @return array<string,mixed> The sanitised payload.
	 */
	private function sanitise(array $payload): array {
		foreach (self::FORBIDDEN_KEYS as $key) {
			unset($payload[$key]);
		}

		return $payload;
	}//end sanitise()

	/**
	 * Whether a pending registration already exists for the same organisation.
	 *
	 * The same organisation name, contact e-mail address or KvK/OIN number
	 * (DUPLICATE_FIELDS; each one the payload carries) is a duplicate, so a
	 * second sign-up under another name with the same number is refused too.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param array{register:int,schema:int} $target The intake register/schema.
	 * @param array<string,mixed> $clean The sanitised payload.
	 *
	 * @return bool True when a pending duplicate exists.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 */
	private function hasPendingDuplicate(object $objectService, array $target, array $clean): bool {
		foreach (self::DUPLICATE_FIELDS as $field) {
			$value = trim((string)($clean[$field] ?? ''));
			if ($value === '') {
				continue;
			}

			if ($this->hasPendingMatch(objectService: $objectService, target: $target, field: $field, value: $value) === true) {
				return true;
			}
		}

		return false;
	}//end hasPendingDuplicate()

	/**
	 * Whether a pending registration holds $value in $field.
	 *
	 * @param object $objectService The OR ObjectService.
	 * @param array{register:int,schema:int} $target The intake register/schema.
	 * @param string $field The field to match.
	 * @param string $value The value to match.
	 *
	 * @return bool
	 */
	private function hasPendingMatch(object $objectService, array $target, string $field, string $value): bool {
		try {
			$matches = $objectService->searchObjects(
				query: [
					'@self' => ['register' => $target['register'], 'schema' => $target['schema']],
					$field => $value,
					'registrationStatus' => self::STATUS_PENDING,
					'_limit' => 1,
				],
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->warning('IntakeService: duplicate check failed (allowing)', ['error' => $e->getMessage()]);
			return false;
		}

		return is_array($matches) === true && $matches !== [];
	}//end hasPendingDuplicate()

	/**
	 * Resolve the register/schema anonymous registrations land in.
	 *
	 * @return array{register:int, schema:int}|null The target, or null.
	 */
	private function resolveTarget(): ?array {
		return (new ObjectTypeTarget(locator: $this->settingsService))->resolve(type: self::INTAKE_TYPE);
	}//end resolveTarget()

	/**
	 * The uuid of a saved entity (handles entity or array result shapes).
	 *
	 * `ObjectService::saveObject()` returns an `ObjectEntity`, whose
	 * `getUuid()` is an `@method` docblock served by `Entity::__call()` over
	 * `protected ?string $uuid`. A bare `method_exists()` probe is therefore
	 * FALSE, and because an object is not an array the array arm below cannot
	 * rescue it — so this method used to return `null` for EVERY real save,
	 * putting `uuid: null` in the submit response and the audit log
	 * (stackiq#490). `property_exists()` is the instrument
	 * `Entity::getter()` itself decides on; `method_exists()` is kept as the
	 * second arm for genuinely concrete accessors, and the call is wrapped
	 * because neither probe guarantees the other object's shape.
	 *
	 * @param mixed $entity The saveObject result.
	 *
	 * @return string|null The uuid, or null.
	 */
	private function entityUuid(mixed $entity): ?string {
		return (new SavedEntityUuid(logger: $this->logger, owner: 'IntakeService'))->read(entity: $entity);
	}//end entityUuid()

	/**
	 * Get the OpenRegister ObjectService from the DI container.
	 *
	 * @return object|null The object service, or null when OR is absent.
	 */
	private function getObjectService(): ?object {
		try {
			return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (\Throwable $e) {
			$this->logger->error('IntakeService: ObjectService unavailable', ['error' => $e->getMessage()]);
			return null;
		}
	}//end getObjectService()
}//end class
