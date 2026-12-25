<?php

/**
 * Keeps enriched view answers for a few minutes, per view, user, organisation and enrichment flags.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-must-support-caching
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCP\ICache;
use OCP\ICacheFactory;

/**
 * A distributed cache of enriched view answers.
 *
 * The key holds the user as well as the organisation: views and gebruik are
 * read with OpenRegister's RBAC on, so two users of one organisation can see
 * different answers. Every change in the voorzieningen register clears the
 * whole cache (FacetCacheInvalidationListener), which covers a module mapping
 * added or removed for any organisation.
 *
 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-must-support-caching
 */
class ViewEnrichmentCache {

	/**
	 * The distributed cache prefix; the invalidation listener clears it.
	 *
	 * @var string
	 */
	public const CACHE_PREFIX = 'stackiq_view_enrichment';

	/**
	 * How long an answer is kept, in seconds.
	 *
	 * @var int
	 */
	public const CACHE_TTL = 300;

	/**
	 * The enrichment flags that are part of the key, in a fixed order.
	 *
	 * @var array<int, string>
	 */
	private const FLAGS = ['include_modules', 'include_gebruik', 'include_deelnames_gebruik', 'include_products'];

	/**
	 * The cache, created on first use.
	 *
	 * @var ICache|null
	 */
	private ?ICache $cache = null;

	/**
	 * Constructor.
	 *
	 * @param ICacheFactory          $cacheFactory The cache factory.
	 * @param ViewOpenRegisterAccess $access       The current user and organisation.
	 */
	public function __construct(
		private readonly ICacheFactory $cacheFactory,
		private readonly ViewOpenRegisterAccess $access,
	) {
	}//end __construct()

	/**
	 * The cached answer for this view and these options, or the computed one, kept when it is an enriched success.
	 *
	 * @param array{viewId: string, options: array<string, mixed>} $request The view identifier and its enrichment options.
	 * @param callable(): array                                    $compute Computes the answer on a miss.
	 *
	 * @return array The view answer.
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-must-support-caching
	 */
	public function remember(array $request, callable $compute): array {
		if (in_array(true, $request['options'], true) === false) {
			return $compute();
		}

		$key    = $this->key(viewId: $request['viewId'], options: $request['options']);
		$cached = $this->cache()->get($key);
		if (is_array($cached) === true) {
			return $cached;
		}

		$answer = $compute();
		if (($answer['success'] ?? false) === true) {
			$this->cache()->set($key, $answer, self::CACHE_TTL);
		}

		return $answer;
	}//end remember()

	/**
	 * The cache key: view, user, organisation and every enrichment flag.
	 *
	 * @param string               $viewId  The view identifier.
	 * @param array<string, mixed> $options The enrichment options.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-must-support-caching
	 */
	public function key(string $viewId, array $options): string {
		$parts = [$viewId, $this->access->userId(), (string) $this->access->currentOrganisation()];
		foreach (self::FLAGS as $flag) {
			$parts[] = (string) (int) (($options[$flag] ?? false) === true);
		}

		return hash('sha256', implode('|', $parts));
	}//end key()

	/**
	 * The distributed cache.
	 *
	 * @return ICache
	 */
	private function cache(): ICache {
		$this->cache ??= $this->cacheFactory->createDistributed(prefix: self::CACHE_PREFIX);
		return $this->cache;
	}//end cache()
}//end class
