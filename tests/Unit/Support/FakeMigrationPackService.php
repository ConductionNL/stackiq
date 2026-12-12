<?php

/**
 * An in-memory stand-in for OpenRegister's MigrationPackService.
 *
 * It has the four methods CmdbImportPackStore calls, with OpenRegister's
 * parameter names (the store calls them by name), and answers as
 * OpenRegister's MigrationPackService does (openregister#4602): an unknown
 * slug or id with DoesNotExistException, a taken slug on create with
 * PackSlugExistsException, an update read at another time than the pack's
 * `updatedAt` with PackChangedException, and a changed slug of a built-in
 * pack with BuiltinPackSlugLockedException. Definitions are stored as JSON,
 * as OpenRegister stores them; every write moves `updatedAt` on.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Support;

use DateTime;
use OCA\OpenRegister\Exception\BuiltinPackSlugLockedException;
use OCA\OpenRegister\Exception\PackChangedException;
use OCA\OpenRegister\Exception\PackSlugExistsException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * Migration packs in memory.
 */
final class FakeMigrationPackService {
	/**
	 * Stored rows by id: slug, definition JSON, builtin flag and the Unix time of the last write.
	 *
	 * @var array<int, array{slug: string, definition: string, builtin: bool, updatedAt: int}>
	 */
	public array $rows = [];

	/**
	 * Every write, as "create <slug>" or "update <id>".
	 *
	 * @var array<int, string>
	 */
	public array $writes = [];

	/**
	 * When set, every lookup throws it.
	 *
	 * @var Throwable|null
	 */
	public ?Throwable $failure = null;

	/**
	 * A failure find() by id throws, while the other calls answer normally.
	 *
	 * @var Throwable|null
	 */
	public ?Throwable $findFailure = null;

	/**
	 * When set, called at the start of every create, as a concurrent request would act.
	 *
	 * @var \Closure|null
	 */
	public ?\Closure $beforeCreate = null;

	/**
	 * When set, called at the start of every update, as an administrator saving in between would act.
	 *
	 * @var \Closure|null
	 */
	public ?\Closure $beforeUpdate = null;

	/**
	 * Row ids whose entity answers no `updatedAt`, as a row written by something else would.
	 *
	 * @var array<int, int>
	 */
	public array $withoutUpdatedAt = [];

	/**
	 * The clock: the Unix time the next write records.
	 *
	 * @var int
	 */
	private int $clock = 1760000000;

	/**
	 * The next row id.
	 *
	 * @var int
	 */
	private int $nextId = 40;

	/**
	 * A fake store stands for the hardened one, so its marker class exists.
	 */
	public function __construct() {
		self::loadHardenedOpenRegister();
	}//end __construct()

	/**
	 * Store a row directly, as an administrator's edit or an older seed would have.
	 *
	 * @param array<string, mixed> $definition The definition.
	 * @param int|null $id The row id; null takes the next one.
	 *
	 * @return int The row id.
	 */
	public function put(array $definition, ?int $id = null): int {
		$id = ($id ?? $this->nextId++);
		$this->rows[$id] = ['slug' => (string)$definition['id'], 'definition' => (string)json_encode($definition), 'builtin' => false, 'updatedAt' => $this->clock++];
		return $id;
	}//end put()

	/**
	 * Save a row's definition as an administrator would in OpenRegister's editor: a new `updatedAt`, not logged as a store write.
	 *
	 * @param int $id The row id.
	 * @param array<string, mixed> $definition The definition.
	 *
	 * @return void
	 */
	public function edit(int $id, array $definition): void {
		$this->rows[$id]['definition'] = (string)json_encode($definition);
		$this->rows[$id]['updatedAt'] = $this->clock++;
	}//end edit()

	/**
	 * The stored definition of a row.
	 *
	 * @param int $id The row id.
	 *
	 * @return array<string, mixed>
	 */
	public function definition(int $id): array {
		return json_decode($this->rows[$id]['definition'], true);
	}//end definition()

	/**
	 * Find a pack by slug.
	 *
	 * @param string $packSlug The slug.
	 *
	 * @return object
	 *
	 * @throws DoesNotExistException When no row has the slug.
	 */
	public function findByPackSlug(string $packSlug): object {
		$this->failIfAsked();
		foreach ($this->rows as $id => $row) {
			if ($row['slug'] === $packSlug) {
				return $this->entity(id: $id);
			}
		}

		throw new DoesNotExistException('No migration pack ' . $packSlug);
	}//end findByPackSlug()

	/**
	 * Find a pack by id.
	 *
	 * @param int $id The row id.
	 *
	 * @return object
	 *
	 * @throws DoesNotExistException When no row has the id.
	 */
	public function find(int $id): object {
		$this->failIfAsked();
		if ($this->findFailure !== null) {
			throw $this->findFailure;
		}

		if (isset($this->rows[$id]) === false) {
			throw new DoesNotExistException('No migration pack ' . $id);
		}

		return $this->entity(id: $id);
	}//end find()

	/**
	 * Create a pack.
	 *
	 * @param array<string, mixed> $definition The definition.
	 * @param string|null $ownerUid The owner.
	 * @param bool $builtin Whether it is built in.
	 *
	 * @return object
	 *
	 * @throws PackSlugExistsException When the slug exists.
	 */
	public function create(array $definition, ?string $ownerUid = null, bool $builtin = false): object {
		if ($this->beforeCreate !== null) {
			($this->beforeCreate)($definition);
		}

		foreach ($this->rows as $row) {
			if ($row['slug'] === $definition['id']) {
				throw new PackSlugExistsException($definition['id']);
			}
		}

		$id = $this->put(definition: $definition);
		$this->rows[$id]['builtin'] = $builtin;
		$this->writes[] = 'create ' . $definition['id'];
		return $this->entity(id: $id);
	}//end create()

	/**
	 * Replace a pack's definition.
	 *
	 * @param int $id The row id.
	 * @param array<string, mixed> $definition The definition.
	 * @param int|null $expectedUpdatedAt The `updatedAt` the caller read, as a Unix time, or null for no check.
	 *
	 * @return object
	 *
	 * @throws DoesNotExistException When no row has the id.
	 * @throws PackChangedException When the pack was saved at another time than `$expectedUpdatedAt`.
	 * @throws BuiltinPackSlugLockedException When the slug of a built-in pack changes.
	 */
	public function update(int $id, array $definition, ?int $expectedUpdatedAt = null): object {
		if ($this->beforeUpdate !== null) {
			($this->beforeUpdate)($id, $definition);
		}

		if (isset($this->rows[$id]) === false) {
			throw new DoesNotExistException('No migration pack ' . $id);
		}

		if ($expectedUpdatedAt !== null && $this->rows[$id]['updatedAt'] !== $expectedUpdatedAt) {
			throw new PackChangedException('Migration pack ' . $id . ' was saved after it was read');
		}

		if ($this->rows[$id]['builtin'] === true && $this->rows[$id]['slug'] !== (string)$definition['id']) {
			throw new BuiltinPackSlugLockedException('The slug of built-in pack ' . $id . ' cannot change');
		}

		$this->rows[$id]['slug'] = (string)$definition['id'];
		$this->rows[$id]['definition'] = (string)json_encode($definition);
		$this->rows[$id]['updatedAt'] = $this->clock++;
		$this->writes[] = 'update ' . $id;
		return $this->entity(id: $id);
	}//end update()

	/**
	 * A container that hands out this service and, when given, an app config.
	 *
	 * @param TestCase $test The test, to build the mock with.
	 * @param IAppConfig|null $appConfig The app config, or null for none.
	 * @param object|null $service The service to hand out instead of this one (a wrapper with another API).
	 *
	 * @return ContainerInterface
	 */
	public function container(TestCase $test, ?IAppConfig $appConfig = null, ?object $service = null): ContainerInterface {
		$builder = new \ReflectionMethod(TestCase::class, 'createMock');
		$container = $builder->invoke($test, ContainerInterface::class);
		$known = ['OCA\OpenRegister\Service\MigrationPackService' => ($service ?? $this), \OCP\L10N\IFactory::class => CmdbTestSupport::translationFactory(test: $test)];
		if ($appConfig !== null) {
			$known[IAppConfig::class] = $appConfig;
		}

		$container->method('has')->willReturnCallback(fn (string $id): bool => isset($known[$id]));
		$container->method('get')->willReturnCallback(
			function (string $id) use ($known) {
				if (isset($known[$id]) === true) {
					return $known[$id];
				}

				throw new RuntimeException('not in this container: ' . $id);
			}
		);

		return $container;
	}//end container()

	/**
	 * Make the classes of OpenRegister's hardened pack store exist, as on such an OpenRegister.
	 *
	 * A stand-in is loaded only for a class that does not exist yet: where
	 * OpenRegister is installed (the PHPUnit job runs inside a Nextcloud with
	 * OpenRegister's development branch), its own classes autoload, and a
	 * second declaration of the same name is a fatal error.
	 *
	 * @return void
	 */
	public static function loadHardenedOpenRegister(): void {
		$classes = [
			'MigrationPackRefusedException' => 'OCA\\OpenRegister\\Exception\\MigrationPackRefusedException',
			'InvalidPackDefinitionException' => 'OCA\\OpenRegister\\Exception\\InvalidPackDefinitionException',
			'BuiltinPackSlugLockedException' => 'OCA\\OpenRegister\\Exception\\BuiltinPackSlugLockedException',
			'PackSlugExistsException' => 'OCA\\OpenRegister\\Exception\\PackSlugExistsException',
			'PackChangedException' => 'OCA\\OpenRegister\\Exception\\PackChangedException',
			'MigrationPacksController' => 'OCA\\OpenRegister\\Controller\\MigrationPacksController',
		];
		foreach ($classes as $file => $class) {
			if (class_exists($class) === false) {
				require_once __DIR__ . '/OpenRegister/' . $file . '.php';
			}
		}
	}//end loadHardenedOpenRegister()

	/**
	 * An app config backed by an array, for the store's row ids.
	 *
	 * @param TestCase $test The test, to build the mock with.
	 * @param array<string, string> $values Initial values by key.
	 *
	 * @return IAppConfig
	 */
	public static function appConfig(TestCase $test, array &$values): IAppConfig {
		$builder = new \ReflectionMethod(TestCase::class, 'createMock');
		$config = $builder->invoke($test, IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = '') use (&$values): string {
				return ($values[$key] ?? $default);
			}
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value) use (&$values): bool {
				$values[$key] = $value;
				return true;
			}
		);

		return $config;
	}//end appConfig()

	/**
	 * Throw the configured failure.
	 *
	 * @return void
	 *
	 * @throws Throwable The configured failure.
	 */
	private function failIfAsked(): void {
		if ($this->failure !== null) {
			throw $this->failure;
		}
	}//end failIfAsked()

	/**
	 * The entity of a row, with the getters the store calls.
	 *
	 * @param int $id The row id.
	 *
	 * @return object
	 */
	private function entity(int $id): object {
		$row = $this->rows[$id];
		return new class($id, $row['slug'], $row['definition'], $row['builtin'], (in_array($id, $this->withoutUpdatedAt, true) === true) ? null : $row['updatedAt']) {
			/**
			 * Constructor.
			 *
			 * @param int $id The row id.
			 * @param string $slug The slug.
			 * @param string $definition The definition JSON.
			 * @param bool $builtin Whether the pack is built in.
			 * @param int|null $updatedAt The Unix time of the last write; null when the row has none.
			 */
			public function __construct(
				private int $id,
				private string $slug,
				private string $definition,
				private bool $builtin,
				private ?int $updatedAt,
			) {
			}

			/**
			 * Whether the pack is built in.
			 *
			 * @return bool
			 */
			public function getBuiltin(): bool {
				return $this->builtin;
			}

			/**
			 * When the pack was last written.
			 *
			 * @return DateTime|null
			 */
			public function getUpdatedAt(): ?DateTime {
				if ($this->updatedAt === null) {
					return null;
				}

				return (new DateTime())->setTimestamp($this->updatedAt);
			}

			/**
			 * The row id.
			 *
			 * @return int
			 */
			public function getId(): int {
				return $this->id;
			}

			/**
			 * The slug.
			 *
			 * @return string
			 */
			public function getPackSlug(): string {
				return $this->slug;
			}

			/**
			 * The decoded definition.
			 *
			 * @return array<string, mixed>
			 */
			public function getDefinitionArray(): array {
				return json_decode($this->definition, true);
			}
		};
	}//end entity()
}//end class
