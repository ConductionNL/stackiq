<?php

/**
 * Unit tests for EnvironmentEventWriter.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Environment\EnvironmentEventWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests that environment events land on the event schema and environments get their modules linked.
 */
#[CoversClass(\OCA\Stackiq\Service\Environment\EnvironmentEventWriter::class)]
#[CoversClass(\OCA\Stackiq\Service\Environment\EnvironmentModuleLinker::class)]
#[UsesClass(\OCA\Stackiq\Service\OptionalObjectService::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
class EnvironmentEventWriterTest extends TestCase {

	/**
	 * The container the writer resolves OpenRegister from.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface $container;

	/**
	 * The object service handed out by the container.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objectService;

	/**
	 * The schema mapper handed out by the container.
	 *
	 * @var object
	 */
	private object $schemaMapper;

	/**
	 * Builds the container with an object service and a schema mapper.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->schemaMapper  = new class {
			/**
			 * Number of lookups made.
			 *
			 * @var int
			 */
			public int $calls = 0;

			/**
			 * Finds a schema; 'boom' throws.
			 *
			 * @param mixed $id The schema id.
			 *
			 * @return object The schema.
			 */
			public function find(mixed $id, array $extend=[], bool $_rbac=true, bool $_multitenancy=true): object {
				$this->calls++;
				if ($id === 'boom') {
					throw new \RuntimeException('no schema');
				}

				$slug = ((string) $id === '7') ? 'clientEnvironment' : 'module';
				return new class ($slug) {
					/**
					 * @param string $slug The slug.
					 */
					public function __construct(private string $slug) {
					}

					/**
					 * @return string The slug.
					 */
					public function getSlug(): string {
						return $this->slug;
					}
				};
			}//end find()
		};
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			fn (string $id): object => $id === ObjectServiceInterface::class ? $this->objectService : $this->schemaMapper
		);
	}//end setUp()

	/**
	 * A writer over the test container.
	 *
	 * @return EnvironmentEventWriter The writer.
	 */
	private function writer(?ContainerInterface $container=null): EnvironmentEventWriter {
		return new EnvironmentEventWriter(container: ($container ?? $this->container), logger: $this->createMock(LoggerInterface::class));
	}//end writer()

	/**
	 * An entity double.
	 *
	 * @param array<string, mixed> $data   The object data.
	 * @param string|null          $schema The schema id.
	 * @param string|null          $uuid   The uuid.
	 *
	 * @return ObjectEntityInterface&MockObject The entity.
	 */
	private function entity(array $data, ?string $schema='7', ?string $uuid='env-1'): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn($data);
		$entity->method('getSchema')->willReturn($schema);
		$entity->method('getRegister')->willReturn('3');
		$entity->method('getUuid')->willReturn($uuid);
		return $entity;
	}//end entity()

	/**
	 * The environment schema is recognised by slug, once per schema id.
	 *
	 * @return void
	 */
	public function testIsEnvironmentBySlugAndCachesTheLookup(): void {
		$writer = $this->writer();
		$this->assertTrue($writer->isEnvironment($this->entity([], '7')));
		$this->assertTrue($writer->isEnvironment($this->entity([], '7')));
		$this->assertFalse($writer->isEnvironment($this->entity([], '8')));
		$this->assertSame(2, $this->schemaMapper->calls);
	}//end testIsEnvironmentBySlugAndCachesTheLookup()

	/**
	 * No schema, or an unreadable one, is not an environment.
	 *
	 * @return void
	 */
	public function testIsEnvironmentFalseWithoutAReadableSchema(): void {
		$writer = $this->writer();
		$this->assertFalse($writer->isEnvironment($this->entity([], null)));
		$this->assertFalse($writer->isEnvironment($this->entity([], '')));
		$this->assertFalse($writer->isEnvironment($this->entity([], 'boom')));
	}//end testIsEnvironmentFalseWithoutAReadableSchema()

	/**
	 * Every event is saved on the event schema with environment, source and client set; a uuid updates in place.
	 *
	 * @return void
	 */
	public function testWriteSavesEachEvent(): void {
		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved) {
				$saved[] = [$object, $options];
				return $this->entity([]);
			}
		);

		$count = $this->writer()->write(
			environment: 'env-1',
			client: 'client-9',
			events: [
				['type' => 'incident', 'uuid' => 'ev-1'],
				['type' => 'deploy', 'source' => 'ci', 'uuid' => ''],
			]
		);

		$this->assertSame(2, $count);
		$this->assertSame(['type' => 'incident', 'environment' => 'env-1', 'source' => 'stackiq', 'client' => 'client-9'], $saved[0][0]);
		$this->assertSame('ev-1', $saved[0][1]->uuid);
		$this->assertSame('stackiq', $saved[0][1]->target->register);
		$this->assertSame('environmentEvent', $saved[0][1]->target->schema);
		$this->assertSame('ci', $saved[1][0]['source']);
		$this->assertNull($saved[1][1]->uuid);
	}//end testWriteSavesEachEvent()

	/**
	 * Without a client the event carries none.
	 *
	 * @return void
	 */
	public function testWriteWithoutClient(): void {
		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved) {
				$saved[] = $object;
				return $this->entity([]);
			}
		);

		$this->assertSame(1, $this->writer()->write(environment: 'env-1', client: '', events: [['type' => 'x']]));
		$this->assertArrayNotHasKey('client', $saved[0]);
	}//end testWriteWithoutClient()

	/**
	 * Without OpenRegister nothing is written.
	 *
	 * @return void
	 */
	public function testWriteWithoutObjectService(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not installed'));
		$this->assertSame(0, $this->writer($container)->write(environment: 'e', client: null, events: [['type' => 'x']]));
		$this->assertFalse($this->writer($container)->linkModules($this->entity(['apps' => [['appId' => 'a']]])));
	}//end testWriteWithoutObjectService()

	/**
	 * A container entry that is not an object service counts as none.
	 *
	 * @return void
	 */
	public function testWriteWithWrongService(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new \stdClass());
		$this->assertSame(0, $this->writer($container)->write(environment: 'e', client: null, events: [['type' => 'x']]));
	}//end testWriteWithWrongService()

	/**
	 * Apps are linked to the catalogue module with the same Nextcloud app id, and the environment is saved.
	 *
	 * @return void
	 */
	public function testLinkModulesSavesTheLinkedApps(): void {
		$module = $this->entity(['nextcloudAppId' => 'deck'], '8', 'mod-deck');
		$noId   = $this->entity(['nextcloudAppId' => ''], '8', 'mod-x');
		$this->objectService->method('searchObjects')->willReturn([$module, $noId, 'not an entity']);
		$saved = null;
		$this->objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved) {
				$saved = [$object, $options];
				return $this->entity([]);
			}
		);

		$linked = $this->writer()->linkModules(
			$this->entity(['name' => 'prod', 'apps' => [['appId' => 'deck'], ['appId' => 'mail'], 'junk']])
		);

		$this->assertTrue($linked);
		$this->assertSame('mod-deck', $saved[0]['apps'][0]['module']);
		$this->assertArrayNotHasKey('module', $saved[0]['apps'][1]);
		$this->assertSame('prod', $saved[0]['name']);
		$this->assertSame('env-1', $saved[1]->uuid);
		$this->assertSame('3', $saved[1]->target->register);
		$this->assertSame('7', $saved[1]->target->schema);
	}//end testLinkModulesSavesTheLinkedApps()

	/**
	 * Nothing to link, or nothing changed, saves nothing.
	 *
	 * @return void
	 */
	public function testLinkModulesWithoutChange(): void {
		$this->objectService->method('searchObjects')->willReturn([$this->entity(['nextcloudAppId' => 'deck'], '8', 'mod-deck')]);
		$this->objectService->expects($this->never())->method('saveObject');
		$writer = $this->writer();

		$this->assertFalse($writer->linkModules($this->entity([])));
		$this->assertFalse($writer->linkModules($this->entity(['apps' => []])));
		$this->assertFalse($writer->linkModules($this->entity(['apps' => [['appId' => 'deck', 'module' => 'mod-deck']]])));
	}//end testLinkModulesWithoutChange()

	/**
	 * A failing or odd catalogue search links nothing.
	 *
	 * @return void
	 */
	public function testLinkModulesWhenTheCatalogueCannotBeRead(): void {
		$this->objectService->method('searchObjects')->willReturnOnConsecutiveCalls(
			$this->throwException(new \RuntimeException('down')),
			7
		);
		$this->objectService->expects($this->never())->method('saveObject');
		$writer = $this->writer();

		$this->assertFalse($writer->linkModules($this->entity(['apps' => [['appId' => 'deck']]])));
		$this->assertFalse($writer->linkModules($this->entity(['apps' => [['appId' => 'deck']]])));
	}//end testLinkModulesWhenTheCatalogueCannotBeRead()

	/**
	 * When OpenRegister's object service is gone by the time the links are
	 * saved, nothing is saved and nothing is reported as linked.
	 *
	 * @return void
	 */
	public function testLinkModulesWhenTheServiceIsGoneBeforeTheSave(): void {
		$this->objectService->method('searchObjects')->willReturn([$this->entity(['nextcloudAppId' => 'deck'], '8', 'mod-deck')]);
		$this->objectService->expects($this->never())->method('saveObject');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnOnConsecutiveCalls(
			$this->objectService,
			$this->throwException(new \RuntimeException('app disabled'))
		);

		$this->assertFalse($this->writer($container)->linkModules($this->entity(['apps' => [['appId' => 'deck']]])));
	}//end testLinkModulesWhenTheServiceIsGoneBeforeTheSave()
}//end class
