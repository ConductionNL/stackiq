<?php

/**
 * Unit tests for SchemaSlugCache.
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

use OCA\Stackiq\Service\Environment\SchemaSlugCache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests that a schema slug is read once, and that an unreadable schema yields null with one log line.
 */
#[CoversClass(\OCA\Stackiq\Service\Environment\SchemaSlugCache::class)]
class SchemaSlugCacheTest extends TestCase {

	/**
	 * An empty schema id yields null without touching the container.
	 *
	 * @return void
	 */
	public function testEmptySchemaIdYieldsNull(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$cache = new SchemaSlugCache(container: $container);

		$this->assertNull($cache->slugOf(schemaId: null, owner: 'Owner'));
		$this->assertNull($cache->slugOf(schemaId: '', owner: 'Owner'));
	}//end testEmptySchemaIdYieldsNull()

	/**
	 * The slug is read once per schema id.
	 *
	 * @return void
	 */
	public function testSlugIsReadOnce(): void {
		$schema = new class() {
			public function getSlug(): string {
				return 'environmentCheck';
			}
		};
		$mapper = new class($schema) {
			public int $calls = 0;

			public function __construct(private readonly object $schema) {
			}

			public function find(mixed $id, array $extend, bool $_rbac, bool $_multitenancy): object {
				$this->calls++;
				return $this->schema;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Db\SchemaMapper')->willReturn($mapper);

		$cache = new SchemaSlugCache(container: $container);

		$this->assertSame('environmentCheck', $cache->slugOf(schemaId: 7, owner: 'Owner'));
		$this->assertSame('environmentCheck', $cache->slugOf(schemaId: 7, owner: 'Owner'));
		$this->assertSame(1, $mapper->calls);
	}//end testSlugIsReadOnce()

	/**
	 * An unreadable schema yields null, is logged once with its owner, and is not read again.
	 *
	 * @return void
	 */
	public function testUnreadableSchemaIsLoggedOnce(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'Owner: schema not readable',
			['schema' => '9', 'exception' => 'gone']
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($logger): object {
				if ($id === LoggerInterface::class) {
					return $logger;
				}

				throw new \RuntimeException('gone');
			}
		);

		$cache = new SchemaSlugCache(container: $container);

		$this->assertNull($cache->slugOf(schemaId: 9, owner: 'Owner'));
		$this->assertNull($cache->slugOf(schemaId: 9, owner: 'Owner'));
	}//end testUnreadableSchemaIsLoggedOnce()
}//end class
