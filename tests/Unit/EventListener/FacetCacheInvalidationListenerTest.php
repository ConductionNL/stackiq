<?php

/**
 * FacetCacheInvalidationListener: a change in the voorzieningen register clears the facet cache.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-results-are-cached
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Stackiq\EventListener\FacetCacheInvalidationListener;
use OCA\Stackiq\Service\FacetService;
use OCA\Stackiq\Service\ViewEnrichmentCache;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\EventDispatcher\Event;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The cache and the locator are doubles; the events are OpenRegister's shape.
 */
#[CoversClass(\OCA\Stackiq\EventListener\FacetCacheInvalidationListener::class)]
final class FacetCacheInvalidationListenerTest extends TestCase {

	/**
	 * How often the facet cache was cleared.
	 *
	 * @var integer
	 */
	private int $cleared = 0;

	/**
	 * The prefixes caches were asked for.
	 *
	 * @var string[]
	 */
	private array $prefixes = [];

	/**
	 * The listener over a voorzieningen register with id 7.
	 *
	 * @param int|null $registerId The configured voorzieningen register id.
	 *
	 * @return FacetCacheInvalidationListener
	 */
	private function listener(?int $registerId = 7): FacetCacheInvalidationListener {
		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getVoorzieningenRegisterId')->willReturn($registerId);

		$cache = $this->createMock(ICache::class);
		$cache->method('clear')->willReturnCallback(
			function (): bool {
				$this->cleared++;
				return true;
			}
		);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturnCallback(
			function (string $prefix = '') use ($cache): ICache {
				$this->prefixes[] = $prefix;
				return $cache;
			}
		);

		return new FacetCacheInvalidationListener($catalogue, $factory, $this->createMock(LoggerInterface::class));
	}//end listener()

	/**
	 * An object in a register.
	 *
	 * @param string $register The register id.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $register): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getRegister')->willReturn($register);
		return $entity;
	}//end entity()

	/**
	 * Updating a module's GEMMA links clears the facet and enriched-view caches, so the next request recomputes.
	 *
	 * @return void
	 */
	public function testAnUpdateInTheVoorzieningenRegisterClearsTheFacetCache(): void {
		$this->listener()->handle(new ObjectUpdatedEvent($this->entity('7'), $this->entity('7')));

		self::assertSame(2, $this->cleared);
		self::assertSame([FacetService::CACHE_PREFIX, ViewEnrichmentCache::CACHE_PREFIX], $this->prefixes);
	}//end testAnUpdateInTheVoorzieningenRegisterClearsTheFacetCache()

	/**
	 * Creating or deleting a module clears it too.
	 *
	 * @return void
	 */
	public function testACreateAndADeleteClearTheFacetCache(): void {
		$listener = $this->listener();
		$listener->handle(new ObjectCreatedEvent($this->entity('7')));
		$listener->handle(new ObjectDeletedEvent($this->entity('7')));

		self::assertSame(4, $this->cleared);
	}//end testACreateAndADeleteClearTheFacetCache()

	/**
	 * Another app's object leaves the cache alone.
	 *
	 * @return void
	 */
	public function testAnObjectInAnotherRegisterKeepsTheCache(): void {
		$this->listener()->handle(new ObjectUpdatedEvent($this->entity('8'), $this->entity('8')));

		self::assertSame(0, $this->cleared);
	}//end testAnObjectInAnotherRegisterKeepsTheCache()

	/**
	 * Without a configured register nothing is cleared, and other events are ignored.
	 *
	 * @return void
	 */
	public function testNoRegisterOrAnotherEventKeepsTheCache(): void {
		$this->listener(null)->handle(new ObjectCreatedEvent($this->entity('7')));
		$this->listener()->handle(new Event());

		self::assertSame(0, $this->cleared);
	}//end testNoRegisterOrAnotherEventKeepsTheCache()

	/**
	 * A failing cache never breaks the save.
	 *
	 * @return void
	 */
	public function testAFailingCacheIsLoggedNotThrown(): void {
		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getVoorzieningenRegisterId')->willThrowException(new RuntimeException('config down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');

		(new FacetCacheInvalidationListener($catalogue, $this->createMock(ICacheFactory::class), $logger))
			->handle(new ObjectCreatedEvent($this->entity('7')));
	}//end testAFailingCacheIsLoggedNotThrown()
}//end class
