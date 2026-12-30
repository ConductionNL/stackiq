<?php

/**
 * Entry type service
 *
 * Changes a catalogue entry between application, service and system
 * software without recreating it. Application and service are separate
 * schemas, so that change is OpenRegister's move, which keeps the uuid and
 * everything keyed on it (history, files, notes, relations). Application and
 * system software share the module schema, so that change is its `type` field.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-001-an-entry-changes-type-and-keeps-its-identity
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\EntryType\EntryMove;
use OCA\Stackiq\Service\EntryType\EntryReferences;
use OCA\Stackiq\Service\EntryType\EntryShape;
use OCA\Stackiq\Service\EntryType\EntryTypeRefusal;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\App\IAppManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Previews and performs the type change of one entry.
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-001-an-entry-changes-type-and-keeps-its-identity
 */
class EntryTypeService {

	public const APPLICATION = 'application';

	public const SERVICE = 'service';

	public const SYSTEM_SOFTWARE = 'systemSoftware';

	/**
	 * The changes offered, from each type.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const TRANSITIONS = [
		self::APPLICATION => [self::SERVICE, self::SYSTEM_SOFTWARE],
		self::SERVICE => [self::APPLICATION],
		self::SYSTEM_SOFTWARE => [self::APPLICATION],
	];

	/**
	 * The schema each type lives in.
	 *
	 * @var array<string, string>
	 */
	public const SCHEMA_OF = [
		self::APPLICATION => 'module',
		self::SYSTEM_SOFTWARE => 'module',
		self::SERVICE => 'catalogService',
	];

	/**
	 * The `module.type` value of the two module types.
	 *
	 * @var array<string, string>
	 */
	public const MODULE_TYPE = [
		self::APPLICATION => 'Application',
		self::SYSTEM_SOFTWARE => 'System software',
	];

	/**
	 * Fields both schemas declare with a different meaning; never carried.
	 *
	 * `module.type` is Application or System software, `catalogService.type`
	 * is the list of service types.
	 *
	 * @var array<int, string>
	 */
	private const NOT_CARRIED = ['type'];

	/**
	 * OpenRegister's move.
	 *
	 * @var string
	 */
	public const MOVE = 'OCA\OpenRegister\Service\Object\MoveObjectInterface';

	/**
	 * OpenRegister's object service.
	 *
	 * @var string
	 */
	public const OBJECTS = 'OCA\OpenRegister\Service\ObjectService';

	/**
	 * OpenRegister's permission check.
	 *
	 * @var string
	 */
	public const PERMISSIONS = 'OCA\OpenRegister\Service\Object\PermissionHandlerInterface';

	/**
	 * Pure readings of an entry's type and fields.
	 *
	 * @var EntryShape
	 */
	private readonly EntryShape $shape;

	/**
	 * OpenRegister's move and the permission check it asks.
	 *
	 * @var EntryMove
	 */
	private readonly EntryMove $entryMove;

	/**
	 * Constructor.
	 *
	 * @param ObjectTypeLocatorInterface $catalogue The catalogue register and schema ids.
	 * @param IAppManager $appManager Whether OpenRegister is installed.
	 * @param EntryReferences $references The references that block a change.
	 * @param ContainerInterface $container Resolves OpenRegister's mappers, move and permission check.
	 * @param IUserSession $userSession The caller, who must be allowed on both sides.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ObjectTypeLocatorInterface $catalogue,
		private readonly IAppManager $appManager,
		private readonly EntryReferences $references,
		private readonly ContainerInterface $container,
		IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		$this->shape = new EntryShape();
		$this->entryMove = new EntryMove(container: $container, userSession: $userSession, logger: $logger);

	}//end __construct()

	/**
	 * What a change to the target type keeps, drops and is blocked by. Writes nothing.
	 *
	 * @param string $uuid The entry.
	 * @param string $targetType One of the type constants.
	 *
	 * @return array<string, mixed> uuid, currentType, targetType, carried (field names), dropped (field => value),
	 *                              blockers ({schema, field, count}) and serviceTypes (the values a service may take).
	 *
	 * @throws EntryTypeRefusal 404 when the entry is not found, 422 for a change that is not offered.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-002-the-user-sees-what-carries-over-before-confirming
	 */
	public function preview(string $uuid, string $targetType): array {
		return $this->context(uuid: $uuid, targetType: $targetType)['preview'];

	}//end preview()

	/**
	 * Change the entry's type, keeping its uuid and everything keyed on it.
	 *
	 * @param string $uuid The entry.
	 * @param string $targetType One of the type constants.
	 * @param array<int, string> $serviceTypes The service types, required when the target is a service.
	 *
	 * @return array{uuid: string, targetType: string, moved: bool, errors: array<int, string>}
	 *
	 * @throws EntryTypeRefusal 403, 404, 409 or 422.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-001-an-entry-changes-type-and-keeps-its-identity
	 */
	public function change(string $uuid, string $targetType, array $serviceTypes=[]): array {
		$context = $this->context(uuid: $uuid, targetType: $targetType);
		self::assertUnblocked(preview: $context['preview']);
		$this->authorise(context: $context);

		return $this->apply(context: $context, serviceTypes: $serviceTypes);

	}//end change()

	/**
	 * Refuse a change while other entries still point at the entry.
	 *
	 * @param array<string, mixed> $preview The preview.
	 *
	 * @return void
	 *
	 * @throws EntryTypeRefusal 409 with the blockers.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-001-an-entry-changes-type-and-keeps-its-identity
	 */
	private static function assertUnblocked(array $preview): void {
		if ($preview['blockers'] !== []) {
			throw new EntryTypeRefusal(
				message: 'Other entries still point at this one, so its type cannot change.',
				status: 409,
				blockers: $preview['blockers']
			);
		}

	}//end assertUnblocked()

	/**
	 * Retype the entry in its schema, or move it to the target's.
	 *
	 * @param array<string, mixed> $context The change.
	 * @param array<int, string> $serviceTypes The service types, required when the target is a service.
	 *
	 * @return array{uuid: string, targetType: string, moved: bool, errors: array<int, string>}
	 *
	 * @throws EntryTypeRefusal 422 when the change is refused.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-001-an-entry-changes-type-and-keeps-its-identity
	 */
	private function apply(array $context, array $serviceTypes): array {
		if ($context['sourceSchemaId'] === $context['targetSchemaId']) {
			return $this->retype(context: $context);
		}

		return $this->move(context: $context, overrides: $this->targetOverrides(context: $context, serviceTypes: $serviceTypes));

	}//end apply()

	/**
	 * The entry, its types and schemas, and the preview.
	 *
	 * @param string $uuid The entry.
	 * @param string $targetType The target type.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws EntryTypeRefusal 404 or 422.
	 */
	private function context(string $uuid, string $targetType): array {
		$objects = $this->objects();
		$found = $this->locate(objects: $objects, uuid: $uuid);

		if (in_array($targetType, (self::TRANSITIONS[$found['type']] ?? []), true) === false) {
			throw new EntryTypeRefusal(message: 'This entry cannot change into that type.', status: 422);
		}

		$targetSchemaId = $this->schemaId(type: $targetType);
		$fields = $this->fields(found: $found, targetSchemaId: $targetSchemaId);
		$change  = ['uuid' => $uuid, 'targetType' => $targetType, 'targetSchemaId' => $targetSchemaId, 'found' => $found, 'fields' => $fields];
		$context = self::contextOf(objects: $objects, change: $change);
		$context['preview']['blockers'] = $this->blockersFor(context: $context);

		return $context;

	}//end context()

	/**
	 * The change's context, before the blockers of its preview are known.
	 *
	 * @param object $objects OpenRegister's ObjectService.
	 * @param array<string, mixed> $change The entry's uuid, the target type and the target schema id, the entry as
	 *                                     {@see self::locate()} found it (`found`) and the carried and dropped fields and the service types (`fields`).
	 *
	 * @return array<string, mixed>
	 */
	private static function contextOf(object $objects, array $change): array {
		$found = $change['found'];
		return [
			'objects' => $objects,
			'entity' => $found['entity'],
			'registerId' => (int)$found['registerId'],
			'sourceSchemaId' => $found['schemaId'],
			'targetSchemaId' => $change['targetSchemaId'],
			'targetType' => $change['targetType'],
			'data' => (array)$found['entity']->getObject(),
			'preview' => self::previewOf(
				change: ['uuid' => $change['uuid'], 'currentType' => $found['type'], 'targetType' => $change['targetType']],
				fields: $change['fields']
			),
		];

	}//end contextOf()

	/**
	 * The preview of a type change, before its blockers are known.
	 *
	 * @param array<string, string> $change The entry's uuid, its type now and the target type.
	 * @param array<string, mixed> $fields The carried and dropped fields and the service types.
	 *
	 * @return array<string, mixed>
	 */
	private static function previewOf(array $change, array $fields): array {
		return [
			'uuid' => $change['uuid'],
			'currentType' => $change['currentType'],
			'targetType' => $change['targetType'],
			'carried' => $fields['carried'],
			'dropped' => $fields['dropped'],
			'blockers' => [],
			'serviceTypes' => $fields['serviceTypes'],
		];

	}//end previewOf()

	/**
	 * The references that block the change; none when the entry stays in its schema.
	 *
	 * @param array<string, mixed> $context The change, its preview without blockers.
	 *
	 * @return array<int, array{schema: string, field: string, count: int}>
	 */
	private function blockersFor(array $context): array {
		if ($context['sourceSchemaId'] === $context['targetSchemaId']) {
			return [];
		}

		return $this->references->blockers(
			objects: $context['objects'],
			registerId: $context['registerId'],
			schemaId: $context['sourceSchemaId'],
			uuid: $context['preview']['uuid']
		);

	}//end blockersFor()

	/**
	 * The entry, read with the caller's own rights, its schema and its type.
	 *
	 * @param object $objects OpenRegister's ObjectService.
	 * @param string $uuid The entry.
	 *
	 * @return array{entity: object, schemaId: int, type: string, registerId: int}
	 *
	 * @throws EntryTypeRefusal 404 when no application or service has the uuid.
	 */
	private function locate(object $objects, string $uuid): array {
		$registerId = $this->catalogue->getRegisterIdForObjectType(objectType: 'module');
		foreach (['module', 'catalogService'] as $objectType) {
			$schemaId = $this->catalogue->getSchemaIdForObjectType(objectType: $objectType);
			$entity   = $this->readEntity(objects: $objects, address: ['uuid' => $uuid, 'registerId' => $registerId, 'schemaId' => $schemaId]);
			if ($entity !== null) {
				$type = $this->shape->typeOf(objectType: $objectType, data: (array)$entity->getObject());
				return ['entity' => $entity, 'schemaId' => (int)$schemaId, 'type' => $type, 'registerId' => (int)$registerId];
			}
		}

		throw new EntryTypeRefusal(message: 'Entry not found.', status: 404);

	}//end locate()

	/**
	 * The entry in one register and schema, read with the caller's own rights; null when not there.
	 *
	 * @param object $objects OpenRegister's ObjectService.
	 * @param array<string, mixed> $address The entry's `uuid`, its `registerId` and its `schemaId` (each null when unknown).
	 *
	 * @return object|null
	 */
	private function readEntity(object $objects, array $address): ?object {
		if ($address['registerId'] === null || $address['schemaId'] === null) {
			return null;
		}

		try {
			$options = new ObjectFindOptions(register: $address['registerId'], schema: $address['schemaId']);
			return $objects->find(id: $address['uuid'], options: $options, _rbac: true);
		} catch (Throwable $e) {
			return null;
		}

	}//end readEntity()

	/**
	 * The schema id of a type.
	 *
	 * @param string $type The type.
	 *
	 * @return int
	 *
	 * @throws EntryTypeRefusal 422 when the catalogue does not configure it.
	 */
	private function schemaId(string $type): int {
		$schemaId = $this->catalogue->getSchemaIdForObjectType(objectType: self::SCHEMA_OF[$type]);
		if ($schemaId === null) {
			throw new EntryTypeRefusal(message: 'The catalogue has no schema for that type.', status: 422);
		}

		return (int)$schemaId;

	}//end schemaId()

	/**
	 * Which fields carry over, which filled ones are dropped with their values, and the service types on offer.
	 *
	 * @param array{entity: object, schemaId: int} $found The entry and its schema.
	 * @param int $targetSchemaId The target schema.
	 *
	 * @return array{carried: array<int, string>, dropped: array<string, mixed>, serviceTypes: array<int, string>}
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-002-the-user-sees-what-carries-over-before-confirming
	 */
	public function fields(array $found, int $targetSchemaId): array {
		$sourceSchemaId = $found['schemaId'];
		$mapper = $this->container->get(EntryReferences::SCHEMA_MAPPER);
		$source = (array)$mapper->find($sourceSchemaId)->getProperties();
		$target = (array)$mapper->find($targetSchemaId)->getProperties();

		if ($sourceSchemaId === $targetSchemaId) {
			return ['carried' => array_values(array_diff(array_keys($source), self::NOT_CARRIED)), 'dropped' => [], 'serviceTypes' => []];
		}

		$carried = array_values(array_diff(array_keys(array_intersect_key($source, $target)), self::NOT_CARRIED));
		$dropped = $this->dropped(data: (array)$found['entity']->getObject(), carried: $carried);

		return ['carried' => $carried, 'dropped' => $dropped, 'serviceTypes' => $this->shape->serviceTypesOf(properties: $target)];

	}//end fields()

	/**
	 * The filled own fields of an entry that the target type does not carry.
	 *
	 * @param array<string, mixed> $data    The entry data.
	 * @param array<int, string>   $carried The fields the target type carries.
	 *
	 * @return array<string, mixed> The dropped fields and their values.
	 */
	private function dropped(array $data, array $carried): array {
		$dropped = [];
		foreach ($data as $field => $value) {
			$isOwnField = in_array($field, $carried, true) === false && str_starts_with((string)$field, '@') === false;
			if ($isOwnField === true && $this->shape->isFilled(value: $value) === true) {
				$dropped[$field] = $value;
			}
		}

		return $dropped;
	}//end dropped()

	/**
	 * Refuse unless the caller may update the entry and create in the target schema,
	 * the rights OpenRegister's own move endpoint asks. Fails closed.
	 *
	 * @param array<string, mixed> $context The change.
	 *
	 * @return void
	 *
	 * @throws EntryTypeRefusal 403.
	 */
	private function authorise(array $context): void {
		if ($this->entryMove->isAllowed(context: $context) === false) {
			throw new EntryTypeRefusal(message: 'You may not change the type of this entry.', status: 403);
		}

	}//end authorise()

	/**
	 * Switch an application and system software by the module's type field.
	 *
	 * @param array<string, mixed> $context The change.
	 *
	 * @return array{uuid: string, targetType: string, moved: bool, errors: array<int, string>}
	 */
	private function retype(array $context): array {
		$data = $context['data'];
		$data['type'] = self::MODULE_TYPE[$context['targetType']];
		$this->entryMove->saveInPlace(context: $context, data: $data);

		return ['uuid' => $context['preview']['uuid'], 'targetType' => $context['targetType'], 'moved' => false, 'errors' => []];

	}//end retype()

	/**
	 * The fields the target sets that the source cannot carry.
	 *
	 * @param array<string, mixed> $context The change: its target type and the service types its schema allows.
	 * @param array<int, mixed> $serviceTypes The service types asked for.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws EntryTypeRefusal 422 when a service is asked without valid service types.
	 */
	private function targetOverrides(array $context, array $serviceTypes): array {
		$allowed = $context['preview']['serviceTypes'];
		if ($context['targetType'] !== self::SERVICE) {
			return ['type' => self::MODULE_TYPE[self::APPLICATION]];
		}

		$types = array_values(array_unique(array_filter(array_map('strval', $serviceTypes), static fn (string $type): bool => $type !== '')));
		if ($types === [] || array_diff($types, $allowed) !== []) {
			throw new EntryTypeRefusal(message: 'Name the service type of the new service.', status: 422);
		}

		return ['type' => $types];

	}//end targetOverrides()

	/**
	 * Clear what the target cannot hold, then move the object with OpenRegister.
	 *
	 * The entry is saved with only the carried fields first, without validation
	 * against its current schema, because it is about to have the target's
	 * shape. When the move fails the original data is written back.
	 *
	 * @param array<string, mixed> $context The change.
	 * @param array<string, mixed> $overrides The target's own fields.
	 *
	 * @return array{uuid: string, targetType: string, moved: bool, errors: array<int, string>}
	 *
	 * @throws EntryTypeRefusal 422 when OpenRegister refuses the move.
	 */
	private function move(array $context, array $overrides): array {
		$uuid = $context['preview']['uuid'];
		$prepared = array_merge(array_intersect_key($context['data'], array_flip($context['preview']['carried'])), $overrides);

		$this->write(context: $context, data: $prepared);
		$outcome = $this->attemptMove(context: $context);

		if (($outcome['moved'] ?? false) !== true) {
			$this->write(context: $context, data: $context['data']);
			throw new EntryTypeRefusal(message: implode(' ', (array)($outcome['errors'] ?? ['The entry was not moved.'])), status: 422);
		}

		return ['uuid' => $uuid, 'targetType' => $context['targetType'], 'moved' => true, 'errors' => array_values((array)($outcome['errors'] ?? []))];

	}//end move()

	/**
	 * Perform the move of the stored entry; a failure is logged and reported as a refused move.
	 *
	 * @param array<string, mixed> $context The move context.
	 *
	 * @return array<string, mixed> The outcome with moved and errors.
	 */
	private function attemptMove(array $context): array {
		$uuid = $context['preview']['uuid'];
		try {
			$options = new ObjectFindOptions(register: $context['registerId'], schema: $context['sourceSchemaId']);
			$stored = $context['objects']->find(id: $uuid, options: $options);
			return $this->entryMove->perform(context: $context, object: $stored);
		} catch (Throwable $e) {
			$this->logger->error('EntryTypeService: the move failed', ['uuid' => $uuid, 'exception' => $e->getMessage()]);
			return ['moved' => false, 'errors' => ['The move could not be performed.']];
		}
	}//end attemptMove()

	/**
	 * Write the entry's data at its current address, unvalidated.
	 *
	 * @param array<string, mixed> $context The change.
	 * @param array<string, mixed> $data The data.
	 *
	 * @return void
	 */
	private function write(array $context, array $data): void {
		$this->entryMove->saveInPlace(context: $context + ['checks' => ['validation' => false]], data: $data);

	}//end write()

	/**
	 * OpenRegister's ObjectService.
	 *
	 * @return object
	 *
	 * @throws EntryTypeRefusal 503 when OpenRegister is not available.
	 */
	private function objects(): object {
		try {
			$objects = null;
			if (in_array('openregister', $this->appManager->getInstalledApps(), true) === true) {
				$objects = $this->container->get(self::OBJECTS);
			}
		} catch (Throwable $e) {
			$objects = null;
		}

		if (is_object($objects) === false) {
			throw new EntryTypeRefusal(message: 'OpenRegister is not available.', status: 503);
		}

		return $objects;

	}//end objects()
}//end class
