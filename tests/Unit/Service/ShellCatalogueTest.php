<?php

/**
 * Unit tests for the catalogue register the page hands the app shell.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/fe-shell-navigation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\EntryType\EntryReferences;
use OCA\Stackiq\Service\ShellCatalogue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The Dashboard's tables count every schema of the `stackiq` register, so
 * the state must carry its id, title and each schema's id, slug and title.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 */
#[CoversClass(\OCA\Stackiq\Service\ShellCatalogue::class)]
class ShellCatalogueTest extends TestCase {

	/**
	 * An entity double answering the given getters.
	 *
	 * @param array<string, mixed> $values Getter name => value.
	 *
	 * @return object The double.
	 */
	private function entity(array $values): object {
		return new class($values) {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $values Getter name => value.
			 */
			public function __construct(private array $values) {
			}

			/**
			 * Answer a getter.
			 *
			 * @param string       $name      The getter.
			 * @param array<mixed> $arguments Unused.
			 *
			 * @return mixed
			 */
			public function __call(string $name, array $arguments): mixed {
				return $this->values[$name] ?? null;
			}
		};

	}//end entity()

	/**
	 * The service with OpenRegister's mappers as given.
	 *
	 * @param object|null $registers The register mapper, or null when OpenRegister is missing.
	 * @param object|null $schemas   The schema mapper.
	 *
	 * @return ShellCatalogue The service.
	 */
	private function service(?object $registers, ?object $schemas): ShellCatalogue {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($registers, $schemas): object {
				$found = [EntryReferences::REGISTER_MAPPER => $registers, EntryReferences::SCHEMA_MAPPER => $schemas][$id] ?? null;
				if ($found === null) {
					throw new \RuntimeException($id . ' not found');
				}

				return $found;
			}
		);

		return new ShellCatalogue(container: $container, logger: $this->createMock(originalClassName: LoggerInterface::class));

	}//end service()

	/**
	 * A register mapper that finds the given register by slug.
	 *
	 * @param object $register The register.
	 *
	 * @return object The mapper.
	 */
	private function registers(object $register): object {
		return new class($register) {
			/**
			 * Constructor.
			 *
			 * @param object $register The register.
			 */
			public function __construct(private object $register) {
			}

			/**
			 * Find by id or slug.
			 *
			 * @param string|int $id The id or slug.
			 *
			 * @return object
			 */
			public function find(string|int $id): object {
				if ($id !== 'stackiq') {
					throw new \RuntimeException('not found');
				}

				return $this->register;
			}
		};

	}//end registers()

	/**
	 * A schema mapper answering the given schemas and recording the ids asked.
	 *
	 * @param list<object> $found The schemas.
	 *
	 * @return object The mapper.
	 */
	private function schemas(array $found): object {
		return new class($found) {
			/**
			 * The ids asked for.
			 *
			 * @var array<int, int>
			 */
			public array $asked = [];

			/**
			 * Constructor.
			 *
			 * @param list<object> $found The schemas.
			 */
			public function __construct(private array $found) {
			}

			/**
			 * Find several by id.
			 *
			 * @param array<int, int> $ids The ids.
			 *
			 * @return list<object>
			 */
			public function findMultipleOptimized(array $ids): array {
				$this->asked = $ids;
				return $this->found;
			}
		};

	}//end schemas()

	/**
	 * The register with each schema's id, slug and title.
	 *
	 * @return void
	 */
	public function testDescribesTheRegisterAndItsSchemas(): void {
		$register = $this->entity(values: ['getId' => 27, 'getTitle' => 'Stackiq', 'getSchemas' => ['43', 58, 0]]);
		$schemas  = $this->schemas(
			found: [
				$this->entity(values: ['getId' => 43, 'getSlug' => 'organization', 'getTitle' => 'Organisation', 'getProperties' => ['naam' => []]]),
				$this->entity(values: ['getId' => 58, 'getSlug' => 'module', 'getTitle' => 'Module']),
			]
		);

		$result = $this->service(registers: $this->registers(register: $register), schemas: $schemas)->describe();

		$this->assertSame(expected: [43, 58], actual: $schemas->asked);
		$this->assertSame(
			expected: [
				'id'      => 27,
				'slug'    => 'stackiq',
				'title'   => 'Stackiq',
				'schemas' => [
					['id' => 43, 'slug' => 'organization', 'title' => 'Organisation'],
					['id' => 58, 'slug' => 'module', 'title' => 'Module'],
				],
			],
			actual: $result
		);

	}//end testDescribesTheRegisterAndItsSchemas()

	/**
	 * A register without schemas has nothing to count.
	 *
	 * @return void
	 */
	public function testARegisterWithoutSchemasIsNull(): void {
		$register = $this->entity(values: ['getId' => 27, 'getTitle' => 'Stackiq', 'getSchemas' => []]);

		$this->assertNull(actual: $this->service(registers: $this->registers(register: $register), schemas: $this->schemas(found: []))->describe());

	}//end testARegisterWithoutSchemasIsNull()

	/**
	 * Schema ids that resolve to nothing leave nothing to count.
	 *
	 * @return void
	 */
	public function testUnresolvedSchemasAreNull(): void {
		$register = $this->entity(values: ['getId' => 27, 'getTitle' => 'Stackiq', 'getSchemas' => [43]]);

		$this->assertNull(actual: $this->service(registers: $this->registers(register: $register), schemas: $this->schemas(found: []))->describe());

	}//end testUnresolvedSchemasAreNull()

	/**
	 * Without OpenRegister (or a register it withholds) the shell reads the settings as before.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterItIsNull(): void {
		$this->assertNull(actual: $this->service(registers: null, schemas: null)->describe());

	}//end testWithoutOpenRegisterItIsNull()
}//end class
