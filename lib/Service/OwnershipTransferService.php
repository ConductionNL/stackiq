<?php

/**
 * Stackiq OwnershipTransferService
 *
 * Moves chosen entries from one organisation to another without recreating
 * them: `@self.organisation` and the type's owning field (from the shared
 * OwnershipMap) are re-pointed on a full save, so each entry keeps its uuid,
 * history, files and relations. `plan()` is the dry run: each chosen entry is
 * listed as moving or skipped with the reason, and linked entries of the
 * source organisation that stay behind are named. `execute()` moves exactly
 * what the plan moves.
 *
 * The controller checks that the caller may administer both organisations
 * before calling either method; this service never tombstones anything.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-move-between-organisations/specs/move-between-organisations/spec.md#requirement-req-mbo-001-an-administrator-moves-chosen-entries-to-another-organisation-and-they-keep-their-identity
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Kernel\Contracts\OwnershipTransferServiceInterface;
use OCA\Stackiq\Service\Organisation\OwnershipMap;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Plan and carry out a move of entries between organisations.
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-move-between-organisations/specs/move-between-organisations/spec.md#requirement-req-mbo-001-an-administrator-moves-chosen-entries-to-another-organisation-and-they-keep-their-identity
 */
class OwnershipTransferService implements OwnershipTransferServiceInterface {
	/**
	 * Linked entries that do not move with an entry: for a schema, the field
	 * that lists the linked ids and the schema they live in.
	 *
	 * @var array<string, array{field: string, schema: string}>
	 */
	private const LINKED = [
		'usage' => ['field' => 'koppelingen', 'schema' => 'connection'],
	];

	/**
	 * Constructor.
	 *
	 * @param RegisterConfigReaderInterface $registerConfig The register and the object service
	 * @param ObjectTypeLocatorInterface    $objectTypes    Schema ids by slug
	 * @param LoggerInterface               $logger         The logger
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterConfigReaderInterface $registerConfig,
		private readonly ObjectTypeLocatorInterface $objectTypes,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The dry run: what moves, what is skipped and why, and what stays behind.
	 *
	 * @param array<int, mixed> $objects The chosen entries, each `{schema, id}`
	 * @param string            $source  The organisation they are moved from
	 * @param string            $target  The organisation they are moved to
	 *
	 * @return array{source: string, target: string, items: list<array<string, mixed>>, staysBehind: list<array<string, mixed>>}
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-move-between-organisations/specs/move-between-organisations/spec.md#requirement-req-mbo-003-the-dry-run-shows-what-moves-and-what-stays-behind
	 */
	#[Override]
	public function plan(array $objects, string $source, string $target): array {
		$targetKnown = $source !== $target && $this->find(schema: 'organization', id: $target) !== null;

		$items = array_map(
			fn (mixed $object): array => $this->planItem(parts: ['object' => $object, 'source' => $source, 'targetKnown' => $targetKnown]),
			$objects
		);

		return [
			'source' => $source,
			'target' => $target,
			'items' => array_map(static fn (array $item): array => array_diff_key($item, ['entity' => true]), $items),
			'staysBehind' => $this->staysBehind(moving: $this->movingIndex(items: $items), source: $source),
		];
	}//end plan()

	/**
	 * The items that move, keyed by `schema:id`.
	 *
	 * @param array<int, array<string, mixed>> $items The planned items
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function movingIndex(array $items): array {
		$moving = [];
		foreach ($items as $item) {
			if ($item['action'] === 'move') {
				$moving[$item['schema'] . ':' . $item['id']] = $item;
			}
		}

		return $moving;
	}//end movingIndex()

	/**
	 * Move what the plan moves, and answer the plan with the number moved.
	 *
	 * @param array<int, mixed> $objects The chosen entries, each `{schema, id}`
	 * @param string            $source  The organisation they are moved from
	 * @param string            $target  The organisation they are moved to
	 *
	 * @return array<string, mixed> The plan plus `moved`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-move-between-organisations/specs/move-between-organisations/spec.md#requirement-req-mbo-001-an-administrator-moves-chosen-entries-to-another-organisation-and-they-keep-their-identity
	 */
	#[Override]
	public function execute(array $objects, string $source, string $target): array {
		$plan = $this->plan(objects: $objects, source: $source, target: $target);
		$moved = 0;
		foreach ($plan['items'] as $item) {
			if ($item['action'] === 'move' && $this->moveItem(item: $item, source: $source, target: $target) === true) {
				$moved++;
			}
		}

		$this->logger->info('Stackiq: entries moved between organisations', ['source' => $source, 'target' => $target, 'moved' => $moved]);

		return $plan + ['moved' => $moved];
	}//end execute()

	/**
	 * Save one planned entry as owned by the target.
	 *
	 * @param array<string, mixed> $item   The plan item, `{schema, id}`
	 * @param string               $source The organisation it is moved from
	 * @param string               $target The organisation it is moved to
	 *
	 * @return bool True only when a write happened: without OpenRegister or a schema nothing was saved.
	 */
	private function moveItem(array $item, string $source, string $target): bool {
		$entity = $this->find(schema: $item['schema'], id: $item['id']);
		if ($entity === null) {
			return false;
		}

		$data = self::movedTo(data: $entity->getObject(), schema: $item['schema'], source: $source, target: $target);
		return $this->save(schema: $item['schema'], id: $item['id'], data: $data) === true;
	}//end moveItem()

	/**
	 * The data of an entry owned by the target: `@self.organisation` and the
	 * owning field re-pointed, everything else as it was.
	 *
	 * @param array<string, mixed> $data   The entry
	 * @param string               $schema Its schema
	 * @param string               $source The organisation it leaves
	 * @param string               $target The organisation it joins
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-move-between-organisations/specs/move-between-organisations/spec.md#requirement-req-mbo-001-an-administrator-moves-chosen-entries-to-another-organisation-and-they-keep-their-identity
	 */
	public static function movedTo(array $data, string $schema, string $source, string $target): array {
		$self = $data['@self'] ?? [];
		if (is_array($self) === false) {
			$self = [];
		}

		$self['organisation'] = $target;
		$data['@self'] = $self;

		return self::reassignOwningField(data: $data, schema: $schema, source: $source, target: $target);
	}//end movedTo()

	/**
	 * Point the schema's owning field at the target when it names the source or no one.
	 *
	 * @param array  $data   The object data
	 * @param string $schema The schema slug
	 * @param string $source The organisation the object leaves
	 * @param string $target The organisation the object moves to
	 *
	 * @return array The data with its owning field reassigned where it belonged to the source
	 */
	private static function reassignOwningField(array $data, string $schema, string $source, string $target): array {
		// An owning field belongs to the source when it names the source or no one;
		// a field naming a third organisation is left as it is.
		$map   = new OwnershipMap();
		$field = $map->owningFieldOf(schema: $schema);
		if ($field !== null) {
			$owner = $map->referenceId(value: ($data[$field] ?? null));
			if ($owner === '' || $owner === $source) {
				$data[$field] = $target;
			}
		}

		return $data;
	}//end reassignOwningField()

	/**
	 * One chosen entry, planned.
	 *
	 * @param array $parts Keyed by object, source, targetKnown: The chosen entry; The source organisation; Whether the target
	 *                     organisation exists and differs from the source.
	 *
	 * @return array<string, mixed>
	 */
	private function planItem(array $parts): array {
		if (is_array($parts['object']) === false) {
			$parts['object'] = [];
		}

		$schema = trim((string) ($parts['object']['schema'] ?? ''));
		$id = trim((string) ($parts['object']['id'] ?? ''));
		$item = ['schema' => $schema, 'id' => $id, 'name' => '', 'action' => 'skip', 'reason' => null];

		if (in_array($schema, (new OwnershipMap())->movableSchemas(), true) === false || $id === '') {
			$item['reason'] = 'This kind of entry cannot move between organisations';
			return $item;
		}

		if ($parts['targetKnown'] === false) {
			$item['reason'] = 'The target organisation is unknown or the same as the source';
			return $item;
		}

		$entity = $this->find(schema: $schema, id: $id);
		if ($entity === null) {
			$item['reason'] = 'Not found';
			return $item;
		}

		$item['name'] = (new OwnershipMap())->entryName(data: $entity->getObject());
		if ($this->ownerOf(entity: $entity) !== $parts['source']) {
			$item['reason'] = 'Not owned by the source organisation';
			return $item;
		}

		$item['action'] = 'move';
		return $item;
	}//end planItem()

	/**
	 * Linked entries of the source organisation that do not move.
	 *
	 * @param array<string, array<string, mixed>> $moving The moving items by `schema:id`
	 * @param string                              $source The source organisation
	 *
	 * @return list<array<string, mixed>>
	 */
	private function staysBehind(array $moving, string $source): array {
		$stays = [];
		foreach ($moving as $item) {
			$links = $this->linksOf(item: $item);
			foreach ($links['ids'] as $linkedId) {
				$key = $links['schema'] . ':' . $linkedId;
				if (isset(($moving + $stays)[$key]) === true) {
					continue;
				}

				$linked = $this->find(schema: $links['schema'], id: $linkedId);
				if ($this->ownedBy(entity: $linked, source: $source) === true) {
					$stays[$key] = [
						'schema' => $links['schema'],
						'id' => $linkedId,
						'name' => (new OwnershipMap())->entryName(data: $linked->getObject()),
						'organisation' => $source,
						'linkedTo' => $item['id'],
					];
				}
			}
		}//end foreach

		return array_values($stays);
	}//end staysBehind()

	/**
	 * The schema and the non-empty ids an item links to, empty when its schema links nothing.
	 *
	 * @param array<string, mixed> $item A moving item with `schema` and `id`
	 *
	 * @return array{schema: string, ids: list<string>}
	 */
	private function linksOf(array $item): array {
		$link = self::LINKED[$item['schema']] ?? null;
		$entity = null;
		if ($link !== null) {
			$entity = $this->find(schema: $item['schema'], id: $item['id']);
		}

		if ($entity === null) {
			return ['schema' => '', 'ids' => []];
		}

		$ids = [];
		foreach ((array) ($entity->getObject()[$link['field']] ?? []) as $value) {
			$ids[] = (new OwnershipMap())->referenceId(value: $value);
		}

		return ['schema' => $link['schema'], 'ids' => array_values(array_filter($ids, static fn (string $id): bool => $id !== ''))];
	}//end linksOf()

	/**
	 * Whether an entity exists and the given organisation owns it.
	 *
	 * @param object|null $entity The object entity, or null when it was not found
	 * @param string      $source The organisation
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true object $entity
	 */
	private function ownedBy(?object $entity, string $source): bool {
		return $entity !== null && $this->ownerOf(entity: $entity) === $source;
	}//end ownedBy()

	/**
	 * The organisation that owns an entity, or null when it cannot be read.
	 *
	 * @param object $entity The object entity
	 *
	 * @return string|null
	 */
	private function ownerOf(object $entity): ?string {
		if ((new OwnershipMap())->hasOrganisationAccessor(entity: $entity) === false) {
			return null;
		}

		try {
			$owner = $entity->getOrganisation();
		} catch (\Throwable $e) {
			return null;
		}

		if (is_string($owner) === false) {
			return null;
		}

		return $owner;
	}//end ownerOf()

	/**
	 * The register an entry of a schema lives in.
	 *
	 * Catalogue entries live in the catalogue register. An organisation lives in
	 * the register its schema lives in: the catalogue register while
	 * organisations are local, the register serving OpenRegister's shared
	 * organisation once they resolve to it.
	 *
	 * @param string $schema The schema slug
	 *
	 * @return int|null The register id, or null when none is configured
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function registerOf(string $schema): ?int {
		if ($schema === 'organization') {
			return $this->objectTypes->getRegisterIdForObjectType(objectType: 'organization');
		}

		return $this->registerConfig->getVoorzieningenRegisterId();
	}//end registerOf()

	/**
	 * One object, or null when it does not exist or cannot be read.
	 *
	 * @param string $schema The schema slug
	 * @param string $id     The uuid
	 *
	 * @return object|null
	 */
	private function find(string $schema, string $id): ?object {
		$objectService = $this->registerConfig->getObjectService();
		$registerId = $this->registerOf(schema: $schema);
		$schemaId = $this->objectTypes->getSchemaIdForObjectType(objectType: $schema);
		if ($objectService === null || $registerId === null || $schemaId === null) {
			return null;
		}

		try {
			return $objectService->find(id: $id, options: new ObjectFindOptions(register: $registerId, schema: $schemaId));
		} catch (\Throwable $e) {
			return null;
		}
	}//end find()

	/**
	 * Save one object whole, under its own uuid.
	 *
	 * @param string               $schema The schema slug
	 * @param string               $id     The uuid
	 * @param array<string, mixed> $data   The full object
	 *
	 * @return bool Whether the object was written.
	 */
	private function save(string $schema, string $id, array $data): bool {
		$objectService = $this->registerConfig->getObjectService();
		$registerId = $this->registerConfig->getVoorzieningenRegisterId();
		$schemaId = $this->objectTypes->getSchemaIdForObjectType(objectType: $schema);
		if ($objectService === null || $registerId === null || $schemaId === null) {
			return false;
		}

		$objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $registerId, schema: $schemaId), uuid: $id)
		);

		return true;
	}//end save()
}//end class
