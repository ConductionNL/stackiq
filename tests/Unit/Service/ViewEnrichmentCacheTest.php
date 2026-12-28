<?php

/**
 * The enriched-view answer cache: what it keeps, under which key, and what it never keeps.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-must-support-caching
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ViewEnrichmentCache;
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers ViewEnrichmentCache.
 */
#[CoversClass(\OCA\Stackiq\Service\ViewEnrichmentCache::class)]
final class ViewEnrichmentCacheTest extends TestCase {

	/**
	 * The values the in-memory cache holds, by key.
	 *
	 * @var array<string, mixed>
	 */
	private array $stored = [];

	/**
	 * The TTLs the values were stored with, by key.
	 *
	 * @var array<string, int>
	 */
	private array $ttls = [];

	/**
	 * A cache for a user and organisation, backed by an in-memory store.
	 *
	 * @param string      $user The user id.
	 * @param string|null $org  The organisation uuid.
	 *
	 * @return ViewEnrichmentCache
	 */
	private function cache(string $user='alice', ?string $org='org-a'): ViewEnrichmentCache {
		$store = $this->createMock(ICache::class);
		$store->method('get')->willReturnCallback(fn (string $key) => $this->stored[$key] ?? null);
		$store->method('set')->willReturnCallback(
			function (string $key, $value, int $ttl=0): bool {
				$this->stored[$key] = $value;
				$this->ttls[$key]   = $ttl;
				return true;
			}
		);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->with(ViewEnrichmentCache::CACHE_PREFIX)->willReturn($store);
		$access = $this->createMock(ViewOpenRegisterAccess::class);
		$access->method('userId')->willReturn($user);
		$access->method('currentOrganisation')->willReturn($org);

		return new ViewEnrichmentCache(cacheFactory: $factory, access: $access);
	}//end cache()

	/**
	 * A repeated enriched request is answered from the cache, kept for five minutes.
	 *
	 * @return void
	 */
	public function testARepeatedEnrichedRequestIsServedFromTheCache(): void {
		$cache = $this->cache();
		$calls = 0;
		$compute = function () use (&$calls): array {
			$calls++;
			return ['success' => true, 'view' => ['id' => 'v1', 'n' => $calls]];
		};

		$first  = $cache->remember(['viewId' => 'v1', 'options' => ['include_modules' => true]], $compute);
		$second = $cache->remember(['viewId' => 'v1', 'options' => ['include_modules' => true]], $compute);

		$this->assertSame(1, $calls);
		$this->assertSame($first, $second);
		$this->assertSame([300], array_values($this->ttls));
	}

	/**
	 * The key differs per view, flag combination, organisation and user.
	 *
	 * @return void
	 */
	public function testTheKeyHoldsViewFlagsOrganisationAndUser(): void {
		$base = $this->cache()->key('v1', ['include_modules' => true]);

		$this->assertNotSame($base, $this->cache()->key('v2', ['include_modules' => true]));
		$this->assertNotSame($base, $this->cache()->key('v1', ['include_modules' => true, 'include_gebruik' => true]));
		$this->assertNotSame($base, $this->cache()->key('v1', ['include_products' => true]));
		$this->assertNotSame($base, $this->cache()->key('v1', ['include_deelnames_gebruik' => true]));
		$this->assertNotSame($base, $this->cache(org: 'org-b')->key('v1', ['include_modules' => true]));
		$this->assertNotSame($base, $this->cache(user: 'bob')->key('v1', ['include_modules' => true]));
		$this->assertSame($base, $this->cache()->key('v1', ['include_modules' => true, 'unknown' => true]));
	}

	/**
	 * A failed answer and a request without enrichment are never kept.
	 *
	 * @return void
	 */
	public function testFailuresAndPlainRequestsAreNotKept(): void {
		$cache = $this->cache();
		$cache->remember(['viewId' => 'v1', 'options' => ['include_modules' => true]], fn (): array => ['success' => false, 'view' => null]);
		$cache->remember(['viewId' => 'v1', 'options' => []], fn (): array => ['success' => true, 'view' => []]);
		$cache->remember(['viewId' => 'v1', 'options' => ['include_modules' => false]], fn (): array => ['success' => true, 'view' => []]);

		$this->assertSame([], $this->stored);
	}
}
