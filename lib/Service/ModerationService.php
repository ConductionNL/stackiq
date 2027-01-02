<?php

/**
 * Registration / review moderation / approval queue.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin-only counterpart to IntakeService (organisatie) and
 * ReviewService (beoordeeling) — a single generalised mechanism, not two
 * parallel ones (catalog-ratings, stackiq#375: "reuse the
 * ModerationQueue.vue pattern... do not invent a second moderation
 * mechanism"). Every method takes an explicit `$type` selecting which
 * moderated type/field/values to operate on; it defaults to the original
 * `organisatie` behavior so every pre-existing caller (and
 * `IntakeModerationTest.php`'s assertions, none of which pass a `$type`) is
 * unaffected byte-for-byte.
 *
 * `organisatie` (default): field `registratiestatus`, decided into
 * `active`/`rejected`; approval ALSO stamps `publicatiedatum = now` so the
 * open-data public RBAC gate (`publicatiedatum<=$now`) makes the entry
 * anonymously visible — the exact same gate as open-data publish.
 *
 * `beoordeeling`: field `status`, decided into `approved`/`rejected`; no
 * `publicatiedatum` involved — the schema's own `status: approved`-matched
 * public RBAC rule (register.d/catalog-ratings.json) does the same job for
 * reviews that `publicatiedatum` does for organisaties.
 *
 * All writes go through the OpenRegister ObjectService (ADR-022). The service
 * itself performs no auth — it is only ever reachable from the admin-gated
 * ModerationController.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/open-data-publishing/spec.md
 * @spec openspec/specs/catalog-ratings/spec.md#requirement-review-moderation-must-reuse-the-existing-moderation-queue-mechanism-not-a-second-one
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Kernel\Contracts\ModerationServiceInterface;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Lists + decides the organisatie / beoordeeling moderation queues.
 *
 * @spec openspec/specs/open-data-publishing/spec.md
 * @spec openspec/specs/catalog-ratings/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess) SearchBounds::bounded() is the shared query guard.
 */
class ModerationService implements ModerationServiceInterface {

	/**
	 * The review moderated catalog object type.
	 */
	public const MODERATED_TYPE_REVIEW = 'software-review';

	/**
	 * Pending (awaiting moderation) state — shared field value across types.
	 */
	public const STATUS_PENDING = 'pending';

	/**
	 * Approved (active, publishable) state for organisatie.
	 */
	public const STATUS_ACTIVE = 'active';

	/**
	 * Approved (publicly visible) state for beoordeeling.
	 */
	public const STATUS_APPROVED = 'approved';

	/**
	 * Rejected state — shared field value across types.
	 */
	public const STATUS_REJECTED = 'rejected';

	/**
	 * The organisation status an approved registration gets, so user
	 * provisioning treats it as active.
	 */
	public const ORGANISATION_STATUS_ACTIVE = 'Active';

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
	 * List the pending entries (of the given type) awaiting moderation.
	 *
	 * @param string $type The moderated object type (default: organisatie).
	 *
	 * @return array{ok:bool, reason:string, items:array<int,array<string,mixed>>}
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 * @spec openspec/specs/catalog-ratings/spec.md#requirement-review-moderation-must-reuse-the-existing-moderation-queue-mechanism-not-a-second-one
	 */
	#[Override]
	public function listPending(string $type = self::MODERATED_TYPE): array {
		$target = $this->resolveTarget(type: $type);
		if ($target === null) {
			return ['ok' => false, 'reason' => 'register/schema not configured', 'items' => []];
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return ['ok' => false, 'reason' => 'ObjectService unavailable', 'items' => []];
		}

		$query   = $this->pendingQuery(target: $target, statusField: $this->typeConfig(type: $type)['statusField']);
		$objects = $this->searchPending(objectService: $objectService, search: ['query' => $query, 'type' => $type]);
		if ($objects === null) {
			return ['ok' => false, 'reason' => 'query failed', 'items' => []];
		}

		return ['ok' => true, 'reason' => 'ok', 'items' => array_map(fn ($object): array => $this->toDataBag(object: $object), array_values($objects))];
	}//end listPending()

	/**
	 * The search query for the pending entries of a target.
	 *
	 * @param array<string, mixed> $target      The register and schema ids.
	 * @param string               $statusField The field that holds the moderation status.
	 *
	 * @return array<string, mixed>
	 */
	private function pendingQuery(array $target, string $statusField): array {
		return [
			'@self'      => ['register' => $target['register'], 'schema' => $target['schema']],
			$statusField => self::STATUS_PENDING,
			'_limit'     => 500,
		];
	}//end pendingQuery()

	/**
	 * Search the pending objects; null (and a logged error) when the search fails.
	 *
	 * @param object               $objectService The object service.
	 * @param array<string, mixed> $search        `query` (the search query) and `type` (the moderated object type, for the log).
	 *
	 * @return array<int|string, mixed>|null The matching objects.
	 */
	private function searchPending(object $objectService, array $search): ?array {
		try {
			$objects = $objectService->searchObjects(query: SearchBounds::bounded(query: $search['query']), _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->error('ModerationService: listPending failed', ['type' => $search['type'], 'error' => $e->getMessage()]);
			return null;
		}

		if (is_array($objects) === false) {
			return [];
		}

		return $objects;
	}//end searchPending()

	/**
	 * Approve a pending entry: set it to the type's "approved" value and, for
	 * organisatie only, publish it (`publicatiedatum = now`) so the public
	 * RBAC read gate makes it anonymously visible.
	 *
	 * @param string $uuid The entry uuid.
	 * @param string $type The moderated object type (default: organisatie).
	 *
	 * @return array{ok:bool, reason:string, status:?string} Result.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 * @spec openspec/specs/catalog-ratings/spec.md#requirement-a-newly-submitted-review-must-require-moderation-approval-before-becoming-public
	 */
	#[Override]
	public function approve(string $uuid, string $type = self::MODERATED_TYPE): array {
		$config = $this->typeConfig(type: $type);
		return $this->decide(
			context: ['uuid' => $uuid, 'type' => $type, 'status' => $config['approvedValue'], 'action' => 'approved'],
			mutator: static fn (array $data): array => self::approvedData(data: $data, config: $config)
		);
	}//end approve()

	/**
	 * Reject a pending entry: set it to the type's "rejected" value; for
	 * organisatie, never give it a `publicatiedatum` (stays invisible).
	 *
	 * @param string $uuid The entry uuid.
	 * @param string $type The moderated object type (default: organisatie).
	 *
	 * @return array{ok:bool, reason:string, status:?string} Result.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 * @spec openspec/specs/catalog-ratings/spec.md#requirement-a-newly-submitted-review-must-require-moderation-approval-before-becoming-public
	 */
	#[Override]
	public function reject(string $uuid, string $type = self::MODERATED_TYPE): array {
		$config = $this->typeConfig(type: $type);
		return $this->decide(
			context: ['uuid' => $uuid, 'type' => $type, 'status' => self::STATUS_REJECTED, 'action' => 'rejected'],
			mutator: static fn (array $data): array => self::rejectedData(data: $data, config: $config)
		);
	}//end reject()

	/**
	 * The entry's data once approved: the moderation field says so, the type's other approval fields are set, and a type published by date is stamped.
	 *
	 * @param array<string, mixed> $data   The entry's data.
	 * @param array<string, mixed> $config The type's moderation configuration.
	 *
	 * @return array<string, mixed> The data to save.
	 */
	private static function approvedData(array $data, array $config): array {
		$data[$config['statusField']] = $config['approvedValue'];
		foreach ($config['alsoOnApprove'] as $field => $value) {
			$data[$field] = $value;
		}

		if ($config['stampPublication'] === true) {
			$data['publicationDate']   = gmdate('Y-m-d\TH:i:sP');
			$data['depublicationDate'] = null;
		}

		return $data;
	}//end approvedData()

	/**
	 * The entry's data once rejected: the moderation field says so, and a type that is published by date loses it.
	 *
	 * @param array<string, mixed> $data   The entry's data.
	 * @param array<string, mixed> $config The type's moderation configuration.
	 *
	 * @return array<string, mixed> The data to save.
	 */
	private static function rejectedData(array $data, array $config): array {
		$data[$config['statusField']] = self::STATUS_REJECTED;
		if ($config['stampPublication'] === true) {
			$data['publicationDate'] = null;
		}

		return $data;
	}//end rejectedData()

	/**
	 * Per-type moderation configuration: which field carries the moderation
	 * state, what its "approved" value is, and whether approval also stamps
	 * `publicatiedatum` (organisatie only — beoordeeling's public visibility
	 * is governed entirely by its own `status` field via the schema RBAC
	 * rule, no publication date involved), and the other fields approval sets
	 * in the same save (organisatie: its own `status` becomes Active, so the
	 * organisation is active everywhere, not only in the moderation queue).
	 *
	 * @param string $type The moderated object type.
	 *
	 * @return array{statusField:string, approvedValue:string, stampPublication:bool, alsoOnApprove:array<string, string>} The config.
	 *
	 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/open-data-publishing/spec.md#requirement-approving-a-self-registered-organisation-makes-it-active-req-clr-010
	 */
	private function typeConfig(string $type): array {
		if ($type === self::MODERATED_TYPE_REVIEW) {
			return ['statusField' => 'status', 'approvedValue' => self::STATUS_APPROVED, 'stampPublication' => false, 'alsoOnApprove' => []];
		}

		return [
			'statusField'      => 'registrationStatus',
			'approvedValue'    => self::STATUS_ACTIVE,
			'stampPublication' => true,
			'alsoOnApprove'    => ['status' => self::ORGANISATION_STATUS_ACTIVE],
		];
	}//end typeConfig()

	/**
	 * Apply a moderation decision to a pending entry.
	 *
	 * Only an entry that is currently `pending` may be decided — this keeps
	 * the action idempotent and prevents re-deciding an already-approved
	 * entry (which would re-stamp its publicatiedatum for organisatie).
	 *
	 * @param array{uuid:string, type:string, status:string, action:string} $context The decision: uuid, object type, resulting status, log label.
	 * @param callable(array<string,mixed>):array<string,mixed>             $mutator The state mutation.
	 *
	 * @return array{ok:bool, reason:string, status:?string} Result.
	 */
	private function decide(array $context, callable $mutator): array {
		$loaded = $this->loadDecidable(uuid: $context['uuid'], type: $context['type']);
		if (isset($loaded['reason']) === true) {
			return self::refusal(reason: $loaded['reason']);
		}

		$data = $mutator($loaded['data']);
		unset($data['id']);
		$loaded['data'] = $data;

		return $this->persistDecision(entry: $loaded, context: $context);
	}//end decide()

	/**
	 * Load the entry's data when it exists and is still decidable.
	 *
	 * @param string $uuid The entry uuid.
	 * @param string $type The moderated object type.
	 *
	 * @return array{reason?:string, objectService?:object, target?:array{register:int, schema:int},
	 *     data?:array<string,mixed>} The entry, or the refusal reason.
	 */
	private function loadDecidable(string $uuid, string $type): array {
		$context = $this->decisionContext(type: $type);
		if (isset($context['reason']) === true) {
			return $context;
		}

		$data = $this->findEntryData(context: $context, uuid: $uuid);
		if ($data === null) {
			return ['reason' => 'entry not found'];
		}

		$notDecidable = self::notDecidableReason(data: $data, statusField: $this->typeConfig(type: $type)['statusField']);
		if ($notDecidable !== null) {
			return ['reason' => $notDecidable];
		}

		return $context + ['data' => $data];
	}//end loadDecidable()

	/**
	 * The register/schema and object service a decision on this type needs.
	 *
	 * @param string $type The moderated object type.
	 *
	 * @return array{reason?:string, objectService?:object, target?:array{register:int, schema:int}} The context, or the refusal reason.
	 */
	private function decisionContext(string $type): array {
		$target = $this->resolveTarget(type: $type);
		if ($target === null) {
			return ['reason' => 'register/schema not configured'];
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return ['reason' => 'ObjectService unavailable'];
		}

		return ['objectService' => $objectService, 'target' => $target];
	}//end decisionContext()

	/**
	 * The data of the moderated entry, or null when it does not exist.
	 *
	 * @param array{objectService:object, target:array{register:int, schema:int}} $context The decision context.
	 * @param string                                                             $uuid    The entry uuid.
	 *
	 * @return array<string,mixed>|null The entry data.
	 */
	private function findEntryData(array $context, string $uuid): ?array {
		$entity = $this->findEntry(context: $context, uuid: $uuid);
		if ($entity === null) {
			return null;
		}

		return $this->toDataBag(object: $entity);
	}//end findEntryData()

	/**
	 * Save a decided entry and log the outcome.
	 *
	 * @param array{objectService:object, target:array{register:int, schema:int}, data:array<string,mixed>} $entry   The entry with its mutated data.
	 * @param array{uuid:string, type:string, status:string, action:string}                                $context The decision being applied.
	 *
	 * @return array{ok:bool, reason:string, status:?string} Result.
	 */
	private function persistDecision(array $entry, array $context): array {
		if ($this->saveDecided(entry: $entry, context: $context) === false) {
			return self::refusal(reason: 'could not update entry');
		}

		$this->logger->info(
			'ModerationService: entry ' . $context['action'],
			['type' => $context['type'], 'uuid' => $context['uuid'], 'status' => $context['status']]
		);
		return ['ok' => true, 'reason' => $context['action'], 'status' => $context['status']];
	}//end persistDecision()

	/**
	 * Save a decided entry; log and report false when the save fails.
	 *
	 * @param array{objectService:object, target:array{register:int, schema:int}, data:array<string,mixed>} $entry   The entry with its mutated data.
	 * @param array{uuid:string, type:string, status:string, action:string}                                $context The decision being applied.
	 *
	 * @return bool True when the entry was saved.
	 */
	private function saveDecided(array $entry, array $context): bool {
		try {
			$target = new ObjectFindTarget(register: $entry['target']['register'], schema: $entry['target']['schema']);
			$entry['objectService']->saveObject(object: $entry['data'], options: new ObjectSaveOptions(target: $target, uuid: $context['uuid']));
		} catch (\Throwable $e) {
			$this->logger->error(
				'ModerationService: ' . $context['action'] . ' failed',
				['type' => $context['type'], 'uuid' => $context['uuid'], 'error' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end saveDecided()

	/**
	 * A decision that was not applied.
	 *
	 * @param string $reason Why not.
	 *
	 * @return array{ok:bool, reason:string, status:?string} The refusal.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 */
	private static function refusal(string $reason): array {
		return ['ok' => false, 'reason' => $reason, 'status' => null];
	}//end refusal()

	/**
	 * The moderated entry, read system-wide; null when it does not exist or cannot be read.
	 *
	 * @param array{objectService:object, target:array{register:int, schema:int}} $context The ObjectService and the moderated register/schema.
	 * @param string                                                             $uuid    The entry uuid.
	 *
	 * @return object|null The entry.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 */
	private function findEntry(array $context, string $uuid): ?object {
		$target  = $context['target'];
		$options = new ObjectFindOptions(register: (string)$target['register'], schema: (string)$target['schema']);
		try {
			return $context['objectService']->find(id: $uuid, options: $options, _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			return null;
		}
	}//end findEntry()

	/**
	 * Why an entry cannot be decided here, or null when it can: a
	 * peer-sourced (federated) mirror is never moderated locally, and only a
	 * pending entry is decided.
	 *
	 * @param array<string,mixed> $data        The entry data.
	 * @param string              $statusField The type's status field.
	 *
	 * @return string|null The reason, or null.
	 *
	 * @spec openspec/specs/open-data-publishing/spec.md
	 */
	private static function notDecidableReason(array $data, string $statusField): ?string {
		if (is_array($data['_source'] ?? null) === true && trim((string)($data['_source']['instance'] ?? '')) !== '') {
			return 'peer-sourced entries cannot be moderated locally';
		}

		if (($data[$statusField] ?? null) !== self::STATUS_PENDING) {
			return 'entry is not pending moderation';
		}

		return null;
	}//end notDecidableReason()

	/**
	 * Resolve the moderated register/schema for a given type.
	 *
	 * @param string $type The moderated object type.
	 *
	 * @return array{register:int, schema:int}|null The target, or null.
	 */
	private function resolveTarget(string $type): ?array {
		return (new ObjectTypeTarget(locator: $this->settingsService))->resolve(type: $type);
	}//end resolveTarget()

	/**
	 * Normalise an ObjectService result item to a data bag (with its uuid).
	 *
	 * @param mixed $object The result item (ObjectEntity or array).
	 *
	 * @return array<string,mixed> The data bag.
	 */
	private function toDataBag(mixed $object): array {
		return (new ObjectDataBag())->fromItem(object: $object);
	}//end toDataBag()

	/**
	 * Get the OpenRegister ObjectService from the DI container.
	 *
	 * @return object|null The object service, or null when OR is absent.
	 */
	private function getObjectService(): ?object {
		try {
			return $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
		} catch (\Throwable $e) {
			$this->logger->error('ModerationService: ObjectService unavailable', ['error' => $e->getMessage()]);
			return null;
		}
	}//end getObjectService()
}//end class
