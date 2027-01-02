<?php

/**
 * Entry type service tests
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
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

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\EntryType\EntryMove;
use OCA\Stackiq\Service\EntryType\EntryReferences;
use OCA\Stackiq\Service\EntryType\EntryTypeRefusal;
use OCA\Stackiq\Service\EntryTypeService;
use OCA\Stackiq\Service\ObjectSaver;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCA\Stackiq\Tests\Unit\Support\OpenRegisterEntityDouble;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

require_once __DIR__ . '/../Support/OpenRegisterEntityDouble.php';

/**
 * A stored object, shaped like OpenRegister's ObjectEntity.
 */
class EntryTypeFakeEntity {

	public function __construct(private array $data, private string $owner = 'supplier') {
	}//end __construct()

	public function getObject(): array {
		return $this->data;
	}//end getObject()

	public function getOwner(): ?string {
		return $this->owner;
	}//end getOwner()
}//end class

if (is_subclass_of('OCA\\OpenRegister\\Db\\ObjectEntity', 'OCP\\AppFramework\\Db\\Entity') === true) {
	/**
	 * The real ObjectEntity (OpenRegister loaded, as in CI), answering getObject()
	 * with the stored data as EntryTypeFakeEntity does: the real getter also adds
	 * the uuid as `id`, which would change what the tests see saved.
	 */
	class EntryTypeRealEntity extends \OCA\OpenRegister\Db\ObjectEntity {

		/**
		 * The stored data.
		 *
		 * @return array<string, mixed>
		 */
		public function getObject(): array {
			return ($this->object ?? []);
		}//end getObject()
	}//end class
} else if (class_exists('OCA\\OpenRegister\\Db\\ObjectEntity') === true) {
	/**
	 * The tests/Stubs ObjectEntity, which tests/bootstrap.php loads before OpenRegister in the booted run.
	 * OpenRegister's real PermissionAsk then types its object against that stub, so the double must be one.
	 */
	class EntryTypeRealEntity extends \OCA\OpenRegister\Db\ObjectEntity {

		/**
		 * The stored data.
		 *
		 * @var array<string, mixed>
		 */
		protected array $object = [];

		/**
		 * The id.
		 *
		 * @return null
		 */
		public function getId() {
			return null;
		}//end getId()

		/**
		 * The uuid.
		 *
		 * @return string|null
		 */
		public function getUuid(): ?string {
			return null;
		}//end getUuid()

		/**
		 * The stored data.
		 *
		 * @return array<string, mixed>
		 */
		public function getObject(): array {
			return $this->object;
		}//end getObject()

		/**
		 * The register.
		 *
		 * @return string|null
		 */
		public function getRegister(): ?string {
			return null;
		}//end getRegister()

		/**
		 * The schema.
		 *
		 * @return string|null
		 */
		public function getSchema(): ?string {
			return null;
		}//end getSchema()

		/**
		 * Set the stored data.
		 *
		 * @param mixed $object The data.
		 *
		 * @return static
		 */
		public function setObject($object = null) {
			$this->object = (array) $object;
			return $this;
		}//end setObject()

		/**
		 * The stored data.
		 *
		 * @return array<string, mixed>
		 */
		public function jsonSerialize(): array {
			return $this->object;
		}//end jsonSerialize()
	}//end class
}//end if

/**
 * OpenRegister's ObjectService: find, save, search.
 */
class EntryTypeFakeObjects {

	/** @var array<int, array<string, array<string, mixed>>> Data by schema id and uuid. */
	public array $stored = [];

	/** @var array<string, int> Reference counts by "schemaId.field". */
	public array $referenceCounts = [];

	/** @var list<array<string, mixed>> */
	public array $saves = [];

	/** @var list<array<string, mixed>> */
	public array $searches = [];

	/**
	 * The schema of every lookup, in order.
	 *
	 * @var list<int|string|null>
	 */
	public array $finds = [];

	public function find(int|string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?object {
		$schema = $options?->schema;
		$this->finds[] = $schema;
		if (isset($this->stored[(int)$schema][(string)$id]) === false) {
			throw new RuntimeException('Object not found');
		}

		$data = $this->stored[(int)$schema][(string)$id];

		// A real ObjectEntity where OpenRegister is loaded: its PermissionAsk types the object.
		if (class_exists(EntryTypeRealEntity::class) === false) {
			return new EntryTypeFakeEntity(data: $data);
		}

		$entity = new EntryTypeRealEntity();
		$entity->setObject($data);
		$entity->setOwner('supplier');
		return $entity;
	}//end find()

	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
		$register = $options->target->register;
		$schema = $options->target->schema;
		$uuid = $options->uuid;
		$this->saves[] = ['object' => $object, 'register' => $register, 'schema' => $schema, 'uuid' => $uuid, 'rbac' => $_rbac, 'validation' => $options->policy->validation];
		$this->stored[(int)$schema][(string)$uuid] = $object;
		return $object;
	}//end saveObject()

	public function searchObjectsPaginated(array $query = [], bool $_rbac = true, bool $_multitenancy = true): array {
		$this->searches[] = ['query' => $query, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
		$field = array_values(array_diff(array_keys($query), ['@self', '_limit']))[0];
		return ['total' => ($this->referenceCounts[$query['@self']['schema'] . '.' . $field] ?? 0), 'results' => []];
	}//end searchObjectsPaginated()
}//end class

/**
 * OpenRegister's Schema.
 */
class EntryTypeFakeSchema {

	public function __construct(public int $id, public string $slug, public array $properties) {
	}//end __construct()

	public function getId(): int {
		return $this->id;
	}//end getId()

	public function getSlug(): string {
		return $this->slug;
	}//end getSlug()

	public function getUuid(): string {
		return 'uuid-of-' . $this->slug;
	}//end getUuid()

	public function getProperties(): array {
		return $this->properties;
	}//end getProperties()
}//end class

/**
 * OpenRegister's SchemaMapper and RegisterMapper in one.
 */
class EntryTypeFakeMapper {

	public bool $broken = false;

	/** @param array<int, object> $rows */
	public function __construct(public array $rows) {
	}//end __construct()

	public function find(int|string $id): object {
		if ($this->broken === true || isset($this->rows[(int)$id]) === false) {
			throw new RuntimeException('not found: ' . $id);
		}

		return $this->rows[(int)$id];
	}//end find()
}//end class

/**
 * OpenRegister's Register.
 */
class EntryTypeFakeRegister {

	public function __construct(public array $schemas) {
	}//end __construct()

	public function getSchemas(): array {
		return $this->schemas;
	}//end getSchemas()
}//end class

if (class_exists('OCA\\OpenRegister\\Db\\Register') === true
	&& is_subclass_of('OCA\\OpenRegister\\Db\\Register', 'OCP\\AppFramework\\Db\\Entity') === false
) {
	/**
	 * The tests/Stubs Register, which tests/bootstrap.php loads before OpenRegister in the booted run.
	 * OpenRegister's real MoveAddress then types its register against that stub, so the double must be one.
	 */
	class EntryTypeStubRegister extends \OCA\OpenRegister\Db\Register {

		/**
		 * Constructor.
		 *
		 * @param int             $id      The id.
		 * @param array<int, int> $schemas The schema ids.
		 */
		public function __construct(private int $id, private array $schemas) {
			parent::__construct(data: ['id' => $id, 'schemas' => $schemas]);
		}//end __construct()

		/**
		 * The id.
		 *
		 * @return integer
		 */
		public function getId(): int {
			return $this->id;
		}//end getId()

		/**
		 * The schema ids.
		 *
		 * @return array<int, int>
		 */
		public function getSchemas(): array {
			return $this->schemas;
		}//end getSchemas()
	}//end class
}//end if

/**
 * OpenRegister's PermissionHandlerInterface.
 */
class EntryTypeFakePermissions {

	/** @var array<string, bool> Allowed by "slug.action". */
	public array $allowed = ['module.update' => true, 'module.create' => true, 'catalogService.update' => true, 'catalogService.create' => true];

	/** @var list<string> */
	public array $asked = [];

	/**
	 * Record the question and answer it from the allowed map.
	 *
	 * @param \OCA\OpenRegister\Service\Object\PermissionAsk $ask   The question.
	 * @param bool                                          $_rbac Unused.
	 *
	 * @return bool
	 */
	public function hasPermission(\OCA\OpenRegister\Service\Object\PermissionAsk $ask, bool $_rbac = true): bool {
		$key   = $ask->schema->getSlug() . '.' . $ask->action;
		$asked = $key;
		if ($ask->objectOwner !== null) {
			$asked .= '@' . $ask->objectOwner;
		}

		$this->asked[] = $asked;
		return $this->allowed[$key] ?? false;
	}//end hasPermission()
}//end class

/**
 * OpenRegister's MoveObjectInterface.
 */
class EntryTypeFakeMove {

	/** @var list<array<string, mixed>> */
	public array $moves = [];

	public array $answer = ['moved' => true, 'errors' => []];

	/**
	 * Whether the move throws instead of answering.
	 *
	 * @var boolean
	 */
	public bool $throws = false;

	/**
	 * Record the move and answer with the canned outcome.
	 *
	 * @param \OCA\OpenRegister\Service\Object\ObjectMove $move The move.
	 *
	 * @return array<string, mixed>
	 */
	public function perform(\OCA\OpenRegister\Service\Object\ObjectMove $move): array {
		if ($this->throws === true) {
			throw new RuntimeException('schema mapper offline');
		}

		$this->moves[] = [
			'data' => $move->object->getObject(),
			'from' => $move->source->schema->getSlug(),
			'to' => $move->target->schema->getSlug(),
			'sameRegister' => $move->source->register === $move->target->register,
			'actor' => $move->actor,
		];
		return $this->answer;
	}//end perform()
}//end class

/**
 * Tests for EntryTypeService.
 */
#[UsesClass(\OCA\Stackiq\Service\SaveTarget::class)]
#[CoversClass(\OCA\Stackiq\Service\EntryTypeService::class)]
#[CoversClass(\OCA\Stackiq\Service\EntryType\EntryReferences::class)]
#[CoversClass(\OCA\Stackiq\Service\EntryType\EntryTypeRefusal::class)]
#[CoversClass(\OCA\Stackiq\Service\EntryType\EntryShape::class)]
#[UsesClass(\OCA\Stackiq\Service\SaveTarget::class)]
#[UsesClass(EntryMove::class)]
#[UsesClass(ObjectSaver::class)]
#[UsesClass(\OCA\Stackiq\Service\SaveTarget::class)]
class EntryTypeServiceTest extends TestCase {

	private const APP = 'aaaaaaaa-0000-0000-0000-000000000001';

	private const SERVICE = 'bbbbbbbb-0000-0000-0000-000000000002';

	private EntryTypeFakeObjects $objects;

	private EntryTypeFakeMapper $schemas;

	private EntryTypeFakePermissions $permissions;

	private EntryTypeFakeMove $mover;

	private bool $permissionsResolvable = true;

	/**
	 * The schema ids the catalogue configures.
	 *
	 * @var array<string, int>
	 */
	private array $schemaIds = ['module' => 1, 'catalogService' => 2];

	/**
	 * The installed apps.
	 *
	 * @var list<string>
	 */
	private array $installed = ['openregister'];

	/**
	 * A schema: the real OpenRegister Schema where it loads (its PermissionAsk types the schema), else the fake.
	 *
	 * @param int                  $id         The id.
	 * @param string               $slug       The slug.
	 * @param array<string, mixed> $properties The properties.
	 *
	 * @return object The schema.
	 */
	private static function schema(int $id, string $slug, array $properties): object {
		return OpenRegisterEntityDouble::real(
			class: 'OCA\\OpenRegister\\Db\\Schema',
			values: ['id' => $id, 'slug' => $slug, 'uuid' => 'uuid-of-' . $slug, 'properties' => $properties],
			fallback: new EntryTypeFakeSchema(id: $id, slug: $slug, properties: $properties)
		);
	}//end schema()

	/**
	 * Whether the container resolves OpenRegister's ObjectService.
	 *
	 * @var boolean
	 */
	private bool $objectsResolvable = true;

	/**
	 * The register double where OpenRegister's real Register is not a Nextcloud entity:
	 * a subclass of the tests/Stubs Register when that stub is the loaded class, else a plain fake.
	 *
	 * @param int             $id      The id.
	 * @param array<int, int> $schemas The schema ids.
	 *
	 * @return object The register.
	 */
	private function fallbackRegister(int $id, array $schemas): object {
		if (class_exists(EntryTypeStubRegister::class) === true) {
			return new EntryTypeStubRegister(id: $id, schemas: $schemas);
		}

		return new EntryTypeFakeRegister(schemas: $schemas);
	}//end fallbackRegister()

	protected function setUp(): void {
		$moduleRef = ['type' => 'object', '$ref' => '#/components/schemas/module'];
		$this->schemas = new EntryTypeFakeMapper(
			[
				1 => self::schema(
					id: 1,
					slug: 'module',
					properties: ['name' => [], 'shortDescription' => [], 'provider' => [], 'licence' => [], 'type' => ['type' => 'string'], 'diensten' => []]
				),
				2 => self::schema(
					id: 2,
					slug: 'catalogService',
					properties: ['name' => [], 'shortDescription' => [], 'provider' => [], 'modules' => [], 'type' => ['type' => 'array', 'items' => ['enum' => ['Training', 'Licence reseller']]]]
				),
				3 => self::schema(
					id: 3,
					slug: 'usage',
					properties: ['module' => $moduleRef, 'applications' => ['type' => 'array', 'items' => $moduleRef], 'diensten' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/catalogService']]]
				),
				4 => self::schema(id: 4, slug: 'connection', properties: ['moduleA' => $moduleRef, 'moduleB' => $moduleRef]),
				5 => self::schema(
					id: 5,
					slug: 'catalogContract',
					properties: ['service' => ['type' => 'object', '$ref' => '#/components/schemas/catalogService']]
				),
			]
		);
		$this->objects = new EntryTypeFakeObjects();
		$this->objects->stored[1][self::APP] = ['name' => 'Hosting en beheer', 'shortDescription' => 'Beheer', 'provider' => 'org-1', 'licence' => 'EUPL', 'type' => 'Application', 'diensten' => []];
		$this->objects->stored[2][self::SERVICE] = ['name' => 'Training', 'provider' => 'org-1', 'modules' => ['m-1'], 'type' => ['Training']];
		$this->permissions = new EntryTypeFakePermissions();
		$this->mover = new EntryTypeFakeMove();

	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return EntryTypeService
	 */
	private function service(): EntryTypeService {
		$catalogue = $this->createMock(ObjectTypeLocatorInterface::class);
		$catalogue->method('getRegisterIdForObjectType')->willReturn(10);
		$catalogue->method('getSchemaIdForObjectType')->willReturnCallback(
			fn (string $objectType): ?int => $this->schemaIds[$objectType] ?? null
		);

		$registers = new EntryTypeFakeMapper(
			rows: [
				10 => OpenRegisterEntityDouble::real(
					class: 'OCA\\OpenRegister\\Db\\Register',
					values: ['id' => 10, 'schemas' => [1, 2, 3, 4, 5]],
					fallback: $this->fallbackRegister(id: 10, schemas: [1, 2, 3, 4, 5])
				),
			]
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				EntryTypeService::OBJECTS => $this->objectsResolvable ? $this->objects : throw new RuntimeException('no object service'),
				EntryReferences::SCHEMA_MAPPER => $this->schemas,
				EntryReferences::REGISTER_MAPPER => $registers,
				EntryTypeService::MOVE => $this->mover,
				EntryTypeService::PERMISSIONS => $this->permissionsResolvable ? $this->permissions : throw new RuntimeException('no permission handler'),
				default => throw new RuntimeException('not registered: ' . $id),
			}
		);

		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturnCallback(fn (): array => $this->installed);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('supplier');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new EntryTypeService($catalogue, $apps, new EntryReferences($container, new NullLogger()), $container, $session, new NullLogger());
	}//end service()

	/**
	 * The refusal a call throws.
	 *
	 * @param callable $call The call.
	 *
	 * @return EntryTypeRefusal
	 */
	private function refusalOf(callable $call): EntryTypeRefusal {
		try {
			$call();
		} catch (EntryTypeRefusal $refusal) {
			return $refusal;
		}

		$this->fail('the change was not refused');
	}//end refusalOf()

	public function testAnApplicationWithoutReferencesBecomesAServiceWithTheSameUuid(): void {
		$result = $this->service()->change(uuid: self::APP, targetType: 'service', serviceTypes: ['Training']);

		$this->assertSame(['uuid' => self::APP, 'targetType' => 'service', 'moved' => true, 'errors' => []], $result);
		$this->assertCount(1, $this->objects->saves, 'one write before the move, none after');
		$this->assertSame(
			['name' => 'Hosting en beheer', 'shortDescription' => 'Beheer', 'provider' => 'org-1', 'type' => ['Training']],
			$this->objects->saves[0]['object']
		);
		$this->assertSame([10, 1, self::APP, true, false], [$this->objects->saves[0]['register'], $this->objects->saves[0]['schema'], $this->objects->saves[0]['uuid'], $this->objects->saves[0]['rbac'], $this->objects->saves[0]['validation']]);
		$this->assertCount(1, $this->mover->moves);
		$this->assertSame(['module', 'catalogService', true, 'supplier'], [$this->mover->moves[0]['from'], $this->mover->moves[0]['to'], $this->mover->moves[0]['sameRegister'], $this->mover->moves[0]['actor']]);
		$this->assertSame(['type' => ['Training']], array_intersect_key($this->mover->moves[0]['data'], ['type' => true]), 'the move gets the object as it is stored after the write');
		$this->assertSame(['module.update@supplier', 'catalogService.create'], $this->permissions->asked);
	}//end testAnApplicationWithoutReferencesBecomesAServiceWithTheSameUuid()

	public function testAnApplicationWithAUsageIsRefusedAndNothingMoves(): void {
		$this->objects->referenceCounts['3.module'] = 1;

		$preview = $this->service()->preview(uuid: self::APP, targetType: 'service');
		$this->assertSame([['schema' => 'usage', 'field' => 'module', 'count' => 1]], $preview['blockers']);

		$refusal = $this->refusalOf(fn () => $this->service()->change(uuid: self::APP, targetType: 'service', serviceTypes: ['Training']));
		$this->assertSame(409, $refusal->status);
		$this->assertSame([['schema' => 'usage', 'field' => 'module', 'count' => 1]], $refusal->blockers);
		$this->assertSame([], $this->objects->saves);
		$this->assertSame([], $this->mover->moves);
	}//end testAnApplicationWithAUsageIsRefusedAndNothingMoves()

	public function testReferencesAreCountedAsTheSystemOnEverySingleReferenceField(): void {
		$this->service()->preview(uuid: self::APP, targetType: 'service');

		$fields = array_map(
			static fn (array $search): string => $search['query']['@self']['schema'] . '.' . array_values(array_diff(array_keys($search['query']), ['@self', '_limit']))[0],
			$this->objects->searches
		);
		$this->assertSame(['3.module', '4.moduleA', '4.moduleB'], $fields, 'array references and references to other schemas are not counted');
		$this->assertFalse($this->objects->searches[0]['rbac']);
		$this->assertFalse($this->objects->searches[0]['multitenancy']);
		$this->assertSame(self::APP, $this->objects->searches[0]['query']['module']);
	}//end testReferencesAreCountedAsTheSystemOnEverySingleReferenceField()

	public function testThePreviewNamesTheDroppedLicenceWithItsValue(): void {
		$preview = $this->service()->preview(uuid: self::APP, targetType: 'service');

		$this->assertSame('application', $preview['currentType']);
		$this->assertSame(['name', 'shortDescription', 'provider'], $preview['carried']);
		$this->assertSame(['licence' => 'EUPL', 'type' => 'Application'], $preview['dropped']);
		$this->assertSame(['Training', 'Licence reseller'], $preview['serviceTypes']);
		$this->assertSame([], $this->objects->saves, 'a preview writes nothing');
	}//end testThePreviewNamesTheDroppedLicenceWithItsValue()

	public function testThePreviewNeverCountsRegisterMetadataAsADroppedField(): void {
		$this->objects->stored[1][self::APP]['@self'] = ['id' => 'row-1'];

		$preview = $this->service()->preview(uuid: self::APP, targetType: 'service');

		$this->assertSame(['licence' => 'EUPL', 'type' => 'Application'], $preview['dropped']);
	}//end testThePreviewNeverCountsRegisterMetadataAsADroppedField()

	public function testAServiceNeedsAValidServiceType(): void {
		$this->assertSame(422, $this->refusalOf(fn () => $this->service()->change(uuid: self::APP, targetType: 'service'))->status);
		$this->assertSame(422, $this->refusalOf(fn () => $this->service()->change(uuid: self::APP, targetType: 'service', serviceTypes: ['Hosting']))->status);
		$this->assertSame([], $this->objects->saves);
		$this->assertSame([], $this->mover->moves);
	}//end testAServiceNeedsAValidServiceType()

	public function testACallerWhoMayNotCreateAServiceIsRefused(): void {
		$this->permissions->allowed['catalogService.create'] = false;

		$this->assertSame(403, $this->refusalOf(fn () => $this->service()->change(uuid: self::APP, targetType: 'service', serviceTypes: ['Training']))->status);
		$this->assertSame([], $this->objects->saves);
		$this->assertSame([], $this->mover->moves);
	}//end testACallerWhoMayNotCreateAServiceIsRefused()

	public function testAPermissionCheckThatCannotRunRefuses(): void {
		$this->permissionsResolvable = false;

		$this->assertSame(403, $this->refusalOf(fn () => $this->service()->change(uuid: self::APP, targetType: 'systemSoftware'))->status);
		$this->assertSame([], $this->objects->saves);
	}//end testAPermissionCheckThatCannotRunRefuses()

	public function testAMoveOpenRegisterRefusesRestoresTheOriginalData(): void {
		$original = $this->objects->stored[1][self::APP];
		$this->mover->answer = ['moved' => false, 'errors' => ['The object does not fit the target schema.']];

		$refusal = $this->refusalOf(fn () => $this->service()->change(uuid: self::APP, targetType: 'service', serviceTypes: ['Training']));

		$this->assertSame(422, $refusal->status);
		$this->assertSame('The object does not fit the target schema.', $refusal->getMessage());
		$this->assertCount(2, $this->objects->saves);
		$this->assertSame($original, $this->objects->saves[1]['object']);
		$this->assertSame($original, $this->objects->stored[1][self::APP]);
	}//end testAMoveOpenRegisterRefusesRestoresTheOriginalData()

	public function testAnApplicationBecomesSystemSoftwareByItsTypeField(): void {
		$preview = $this->service()->preview(uuid: self::APP, targetType: 'systemSoftware');
		$this->assertSame([], $preview['dropped']);
		$this->assertSame([], $preview['blockers']);

		$result = $this->service()->change(uuid: self::APP, targetType: 'systemSoftware');

		$this->assertFalse($result['moved']);
		$this->assertSame([], $this->mover->moves);
		$this->assertSame([], $this->objects->searches, 'staying in the module schema breaks no reference');
		$this->assertSame('System software', $this->objects->saves[0]['object']['type']);
		$this->assertSame('EUPL', $this->objects->saves[0]['object']['licence']);
		$this->assertTrue($this->objects->saves[0]['validation']);
		$this->assertSame(['module.update@supplier', 'module.create'], $this->permissions->asked);
	}//end testAnApplicationBecomesSystemSoftwareByItsTypeField()

	public function testSystemSoftwareGoesBackToApplication(): void {
		$this->objects->stored[1][self::APP]['type'] = 'System software';

		$this->assertSame('systemSoftware', $this->service()->preview(uuid: self::APP, targetType: 'application')['currentType']);
		$this->service()->change(uuid: self::APP, targetType: 'application');

		$this->assertSame('Application', $this->objects->saves[0]['object']['type']);
	}//end testSystemSoftwareGoesBackToApplication()

	public function testAServiceBecomesAnApplicationAndDropsItsServiceFields(): void {
		$preview = $this->service()->preview(uuid: self::SERVICE, targetType: 'application');
		$this->assertSame(['modules' => ['m-1'], 'type' => ['Training']], $preview['dropped']);

		$this->service()->change(uuid: self::SERVICE, targetType: 'application');

		$this->assertSame(['name' => 'Training', 'provider' => 'org-1', 'type' => 'Application'], $this->objects->saves[0]['object']);
		$this->assertSame(['catalogService', 'module'], [$this->mover->moves[0]['from'], $this->mover->moves[0]['to']]);
		$this->assertSame([5], array_values(array_unique(array_map(static fn (array $s): int => $s['query']['@self']['schema'], $this->objects->searches))), 'only the contract reference names a service');
		$this->assertSame(self::SERVICE, $this->objects->searches[0]['query']['service']);
	}//end testAServiceBecomesAnApplicationAndDropsItsServiceFields()

	public function testAChangeThatIsNotOfferedIsRefused(): void {
		$this->assertSame(422, $this->refusalOf(fn () => $this->service()->preview(uuid: self::SERVICE, targetType: 'systemSoftware'))->status);
		$this->assertSame(422, $this->refusalOf(fn () => $this->service()->preview(uuid: self::APP, targetType: 'application'))->status);
	}//end testAChangeThatIsNotOfferedIsRefused()

	public function testAnUnknownEntryIsNotFound(): void {
		$this->assertSame(404, $this->refusalOf(fn () => $this->service()->preview(uuid: 'missing', targetType: 'service'))->status);
	}//end testAnUnknownEntryIsNotFound()

	public function testReferencesThatCannotBeScannedBlockTheChange(): void {
		unset($this->schemas->rows[3]);
		$refusal = $this->refusalOf(fn () => $this->service()->change(uuid: self::APP, targetType: 'service', serviceTypes: ['Training']));

		$this->assertSame(409, $refusal->status);
		$this->assertSame([['schema' => '', 'field' => '', 'count' => -1]], $refusal->blockers);
		$this->assertSame([], $this->mover->moves);
	}//end testReferencesThatCannotBeScannedBlockTheChange()

	/**
	 * Without a service schema a service cannot be found, and nothing can become one.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredServiceSchemaFindsNoServiceAndOffersNone(): void {
		unset($this->schemaIds['catalogService']);

		$this->assertSame(404, $this->refusalOf(fn () => $this->service()->preview(uuid: self::SERVICE, targetType: 'application'))->status);
		$this->assertSame([1], $this->objects->finds, 'no lookup without a schema, which would search every schema');

		$refusal = $this->refusalOf(fn () => $this->service()->change(uuid: self::APP, targetType: 'service', serviceTypes: ['Training']));
		$this->assertSame(422, $refusal->status);
		$this->assertSame('The catalogue has no schema for that type.', $refusal->getMessage());
		$this->assertSame([], $this->objects->saves);
	}//end testAnUnconfiguredServiceSchemaFindsNoServiceAndOffersNone()

	/**
	 * A move that throws is refused with a plain reason and the original data is written back.
	 *
	 * @return void
	 */
	public function testAMoveThatThrowsRestoresTheOriginalData(): void {
		$original = $this->objects->stored[1][self::APP];
		$this->mover->throws = true;

		$refusal = $this->refusalOf(fn () => $this->service()->change(uuid: self::APP, targetType: 'service', serviceTypes: ['Training']));

		$this->assertSame(422, $refusal->status);
		$this->assertSame('The move could not be performed.', $refusal->getMessage());
		$this->assertSame($original, $this->objects->stored[1][self::APP]);
	}//end testAMoveThatThrowsRestoresTheOriginalData()

	/**
	 * Without OpenRegister installed, or without its ObjectService, the change is 503 and writes nothing.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheChangeIsUnavailable(): void {
		$this->installed = [];
		$refusal = $this->refusalOf(fn () => $this->service()->preview(uuid: self::APP, targetType: 'systemSoftware'));
		$this->assertSame(503, $refusal->status);
		$this->assertSame('OpenRegister is not available.', $refusal->getMessage());

		$this->installed = ['openregister'];
		$this->objectsResolvable = false;
		$this->assertSame(503, $this->refusalOf(fn () => $this->service()->change(uuid: self::APP, targetType: 'systemSoftware'))->status);
		$this->assertSame([], $this->objects->saves);
	}//end testWithoutOpenRegisterTheChangeIsUnavailable()
}//end class
