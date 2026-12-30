<?php

/**
 * Facet Service for Stackiq
 *
 * Aggregates GEMMA-dimension facet counts (referenceComponent, standard,
 * applicationService, domain) across the `module` and `dienst` listings,
 * scoped to the caller's RBAC/tenant context and combinable with the
 * existing free-text search.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-endpoint-returns-gemma-dimension-counts
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Stackiq\Kernel\Contracts\FacetServiceInterface;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Facet Service for GEMMA-dimension aggregation.
 *
 * Architecture (see design.md): resolves a bounded, RBAC-scoped candidate
 * object set for the requested schema (`module` or `dienst`), builds a
 * per-object map of GEMMA dimension values (resolving `domain` and
 * `applicationService` via linked `element` lookups through the existing
 * `ArchiMateService`), then computes disjunctive ("self-count not narrowed
 * by its own selection") facet counts over that map.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-endpoint-returns-gemma-dimension-counts
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) 1095 lines (threshold 1000). This is a real
 * smell, not a defensible shape: the class currently holds three separable concerns — candidate
 * resolution + RBAC scoping, GEMMA dimension mapping via ArchiMate element lookups, and the
 * disjunctive count aggregation. It SHOULD be split along those seams (the aggregation half in
 * particular has no dependency on the OpenRegister/ArchiMate plumbing). Recorded here as a
 * deliberate follow-up; splitting it is a behaviour-affecting refactor and is out of scope for a
 * quality-gate-only change.
 */
class FacetService implements FacetServiceInterface {

	/**
	 * Distributed cache for facet responses.
	 *
	 * @var ICache
	 */
	private ICache $facetsCache;

	/**
	 * Cache TTL in seconds (30 minutes) — matches ViewService::CACHE_TTL.
	 */
	private const CACHE_TTL = 1800;

	/**
	 * Objects fetched per bounded page when resolving the base module/dienst set.
	 */
	private const BASE_OBJECT_LIMIT = 1000;

	/**
	 * Documented paging ceiling for the base object set (bound-unbounded-searchobjects-scans
	 * pattern): at most this many pages of BASE_OBJECT_LIMIT are read, i.e. at most
	 * BASE_OBJECT_LIMIT * MAX_BASE_PAGES objects are ever aggregated over. A register
	 * larger than that is paged (never scanned unbounded) and a warning is logged.
	 */
	private const MAX_BASE_PAGES = 5;

	/**
	 * Bounded limit for element/relation lookup queries (domain/applicationService resolution).
	 */
	private const ELEMENT_LOOKUP_LIMIT = 1000;

	/**
	 * Prefix of the distributed cache holding facet responses; FacetCacheInvalidationListener clears it.
	 *
	 * @var string
	 */
	public const CACHE_PREFIX = 'stackiq_facets';

	/**
	 * Facet schemas this service supports.
	 *
	 * @var string[]
	 */
	private const SUPPORTED_SCHEMAS = ['module', 'catalogService'];

	/**
	 * The element property the domain dimension reads: the register's
	 * `element` schema declares it as `domein`, and the GEMMA import stores
	 * the "Domein" property under that lower-cased name.
	 *
	 * @var string
	 */
	public const ELEMENT_DOMAIN_PROPERTY = 'domein';

	/**
	 * Constructor for FacetService.
	 *
	 * @param ContainerInterface $container PSR-11 container interface (for lazy ObjectService lookup).
	 * @param CatalogueLocator $catalogue The voorzieningen register/schema configuration.
	 * @param ArchiMateService $archiMateService Reused for bounded `element`/`relationship` lookups
	 *                                           (domain/applicationService resolution) instead of
	 *                                           duplicating AMEF register/schema resolution logic.
	 * @param ViewQueryBuilder $queryBuilder Reused for the `_search` query-param convention.
	 * @param IUserSession $userSession User session service for current user/RBAC cache-key context.
	 * @param LoggerInterface $logger Logger service.
	 * @param ICacheFactory $cacheFactory Cache factory for distributed caching.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly CatalogueLocator $catalogue,
		private readonly ArchiMateService $archiMateService,
		private readonly ViewQueryBuilder $queryBuilder,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		ICacheFactory $cacheFactory,
	) {
		$this->facetsCache = $cacheFactory->createDistributed(prefix: self::CACHE_PREFIX);

	}//end __construct()

	/**
	 * Get GEMMA-dimension facet counts for a schema.
	 *
	 * @param string $schema `module` or `dienst`.
	 * @param array $filters Currently-selected facet values keyed by dimension,
	 *                       e.g. `['referenceComponent' => ['Zaakregistratiecomponent']]`.
	 * @param string|null $search Free-text query narrowing the candidate set.
	 * @param string|null $organization Optional organisation override (mirrors
	 *                                  view-enrichment-api's `organization` parameter).
	 *
	 * @throws InvalidArgumentException When `$schema` is not supported.
	 * @throws RuntimeException When OpenRegister's ObjectService is unavailable.
	 *
	 * @return array{referenceComponent: array, standard: array, applicationService: array,
	 *     domain: array, _meta: array{totalMatched: int, processingTimeMs: float, cached: bool,
	 *     matchedObjectIds: string[]}}
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-endpoint-returns-gemma-dimension-counts
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-counts-reflect-the-currently-filtered-set-not-the-unfiltered-universe
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facets-combine-with-free-text-search
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-queries-must-be-bounded
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-counts-must-respect-the-callers-rbactenant-context
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-results-are-cached
	 */
	#[Override]
	public function getFacets(string $schema, array $filters = [], ?string $search = null, ?string $organization = null): array {
		$this->assertSupportedSchema(schema: $schema);

		$normalizedFilters = $this->normalizeFilters(filters: $filters);

		$normalizedSearch = null;
		if ($search !== null && trim($search) !== '') {
			$normalizedSearch = trim($search);
		}

		$cacheKey = $this->buildCacheKey(schema: $schema, filters: $normalizedFilters, search: $normalizedSearch, organization: $organization);

		$cached = $this->facetsCache->get(key: $cacheKey);
		if (is_array($cached) === true) {
			$cached['_meta']['cached'] = true;
			return $cached;
		}

		$objectService = $this->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister ObjectService not available');
		}

		$result = $this->computeFacetsForRequest(
			objectService: $objectService,
			request: [
				'schema' => $schema,
				'filters' => $normalizedFilters,
				'search' => $normalizedSearch,
				'organization' => $organization,
			]
		);

		$this->facetsCache->set(key: $cacheKey, value: $result, ttl: self::CACHE_TTL);

		return $result;
	}//end getFacets()

	/**
	 * Validate the `$schema` path segment against the supported set.
	 *
	 * @param string $schema The requested facet schema.
	 *
	 * @throws InvalidArgumentException When `$schema` is not supported.
	 *
	 * @return void
	 */
	private function assertSupportedSchema(string $schema): void {
		if (in_array($schema, self::SUPPORTED_SCHEMAS, true) === false) {
			throw new InvalidArgumentException(
				sprintf(
					'Unsupported facet schema "%s". Supported schemas: %s.',
					$schema,
					implode(', ', self::SUPPORTED_SCHEMAS)
				)
			);
		}

	}//end assertSupportedSchema()

	/**
	 * Compute the full facet response for a cache-miss request: fetch the
	 * bounded RBAC/search-scoped base object set, resolve GEMMA dimension
	 * values, compute disjunctive counts, and assemble the response
	 * (including `_meta.matchedObjectIds` for the frontend's list narrowing).
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service.
	 * @param array $request The request: `schema` (`module` or `dienst`), `filters` (the normalized
	 *                       selected filters), `search` (the normalized free-text query or null) and
	 *                       `organization` (the optional organisation override).
	 *
	 * @return array{referenceComponent: array, standard: array, applicationService: array,
	 *     domain: array, _meta: array{totalMatched: int, processingTimeMs: float, cached: bool,
	 *     matchedObjectIds: string[]}}
	 */
	private function computeFacetsForRequest(ObjectServiceInterface $objectService, array $request): array {
		$startTime = microtime(true);
		$schema    = $request['schema'];

		$fetched     = $this->fetchBaseObjects(objectService: $objectService, request: $request);
		$baseObjects = $fetched['objects'];

		$modulesByObjectId = $this->resolveModulesPerObject(
			parts: ['objectService' => $objectService, 'schema' => $schema, 'baseObjects' => $baseObjects]
		);

		[$dimValsByObjId, $definitions] = $this->dimensionValuesAndDefinitions(modulesByObjectId: $modulesByObjectId);

		$supplierIds = $this->addSupplierDimension(baseObjects: $baseObjects, dimValsByObjId: $dimValsByObjId);

		$facets = $this->definedFacets(
			objectService: $objectService,
			dimensions: ['values' => $dimValsByObjId, 'supplierIds' => $supplierIds, 'definitions' => $definitions, 'filters' => $request['filters']]
		);

		$matchedObjectIds = $this->filterObjectIds(dimValsByObjId: $dimValsByObjId, selectedFilters: $request['filters'], excludeDimension: null);

		$processingTimeMs = round((microtime(true) - $startTime) * 1000.0, 2);

		$result          = $facets;
		$result['_meta'] = $this->facetMeta(
			matchedObjectIds: $matchedObjectIds,
			processingTimeMs: $processingTimeMs,
			truncated: $fetched['truncated']
		);

		$this->logComputed(schema: $schema, computed: ['candidateObjects' => count($baseObjects), 'meta' => $result['_meta']]);

		return $result;
	}//end computeFacetsForRequest()

	/**
	 * The disjunctive facet counts, with the reference component buckets carrying their definitions.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service.
	 * @param array                  $dimensions    `values` (dimension values by object id), `supplierIds`, `definitions` and
	 *                                              `filters` (the selected filters of the normalized request).
	 *
	 * @return array The facets by dimension.
	 */
	private function definedFacets(ObjectServiceInterface $objectService, array $dimensions): array {
		$facets = $this->computeFacets(
			dimValsByObjId: $dimensions['values'],
			selectedFilters: $dimensions['filters'],
			labels: ['supplier' => $this->organisationNames(objectService: $objectService, identifiers: $dimensions['supplierIds'])]
		);
		$facets['referenceComponent'] = self::withDefinitions(buckets: $facets['referenceComponent'], definitions: $dimensions['definitions']);

		return $facets;
	}//end definedFacets()

	/**
	 * Log a computed facet response.
	 *
	 * @param string $schema   The requested schema.
	 * @param array  $computed `candidateObjects` (the size of the base object set) and `meta` (the response's `_meta` block).
	 *
	 * @return void
	 */
	private function logComputed(string $schema, array $computed): void {
		$this->logger->debug(
			message: 'FacetService: computed facets',
			context: [
				'schema' => $schema,
				'candidateObjects' => $computed['candidateObjects'],
				'totalMatched' => $computed['meta']['totalMatched'],
				'processingTimeMs' => $computed['meta']['processingTimeMs'],
			]
		);
	}//end logComputed()

	/**
	 * The `_meta` block of a computed facet response.
	 *
	 * `matchedObjectIds` — the RBAC/filter/search-scoped object id set the
	 * response's counts describe (proposal.md's Approach: "the RBAC-filtered
	 * object IDs needed to drive the index page's existing list query").
	 * Several dimensions (`domain`, `applicationService`, and
	 * `referenceComponent`/`standard` by display NAME) are not directly
	 * filterable on the `module`/`dienst` schema itself, so the frontend
	 * narrows its own object list via `{ id: matchedObjectIds }` rather than
	 * re-deriving an equivalent filter from the facet selection. Already
	 * bounded — this id list can never exceed BASE_OBJECT_LIMIT * MAX_BASE_PAGES
	 * entries. `truncated`: the base set stopped at the paging ceiling, so the
	 * ids may be incomplete (insight-exports-and-custom-reports: an export
	 * says so in its last row).
	 *
	 * @param array $matchedObjectIds The matched object ids.
	 * @param float $processingTimeMs The computation time.
	 * @param mixed $truncated        Whether the base set hit the paging ceiling.
	 *
	 * @return array{totalMatched: int, processingTimeMs: float, cached: bool, matchedObjectIds: array, truncated: mixed}
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-endpoint-returns-gemma-dimension-counts
	 */
	private function facetMeta(array $matchedObjectIds, float $processingTimeMs, $truncated): array {
		return [
			'totalMatched' => count($matchedObjectIds),
			'processingTimeMs' => $processingTimeMs,
			'cached' => false,
			'matchedObjectIds' => array_values($matchedObjectIds),
			'truncated' => $truncated,
		];
	}//end facetMeta()

	/**
	 * Supplier (insight-supplier-facet D3): each base object's OWN provider,
	 * for a service too, keyed by organisation id (labelled by name, D2).
	 *
	 * @param array $baseObjects    The base object set.
	 * @param array $dimValsByObjId Dimension values per object id, the supplier added in place.
	 *
	 * @return string[] The distinct supplier organisation ids, to label.
	 *
	 * @spec openspec/specs/supplier-facet/spec.md
	 */
	private function addSupplierDimension(array $baseObjects, array &$dimValsByObjId): array {
		$supplierIds = [];
		foreach ($baseObjects as $object) {
			$objectId = $this->objectIdentifier(object: $object);
			$ids = self::relatedIdentifier(value: ($object['provider'] ?? null));
			$dimValsByObjId[$objectId]['supplier'] = $ids;
			$supplierIds = array_merge($supplierIds, $ids);
		}

		return array_values(array_unique($supplierIds));
	}//end addSupplierDimension()

	/**
	 * Normalize the incoming filters array to `dimension => string[]`, dropping
	 * unknown dimensions and empty/blank values.
	 *
	 * @param array $filters Raw filters keyed by dimension.
	 *
	 * @return array<string,string[]> Normalized filters (only known dimensions, non-empty values).
	 */
	private function normalizeFilters(array $filters): array {
		$normalized = [];

		foreach (self::DIMENSIONS as $dimension) {
			$values = $filters[$dimension] ?? null;
			if ($values === null) {
				continue;
			}

			if (is_array($values) === false) {
				$values = [$values];
			}

			$cleanValues = [];
			foreach ($values as $value) {
				if (is_string($value) === true && trim($value) !== '') {
					$cleanValues[] = trim($value);
				}
			}

			if (empty($cleanValues) === false) {
				$normalized[$dimension] = array_values(array_unique($cleanValues));
			}
		}//end foreach

		return $normalized;
	}//end normalizeFilters()

	/**
	 * Build a cache key covering every query-affecting parameter, including the
	 * caller's RBAC/tenant context — two users MUST NOT collide on the same key.
	 *
	 * @param string $schema Facet schema.
	 * @param array<string,string[]> $filters Normalized filters.
	 * @param string|null $search Free-text query.
	 * @param string|null $organization Organisation override.
	 * @param array $dimensions The facet dimension set the answer covers.
	 *
	 * @return string Cache key.
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-results-are-cached
	 */
	private function buildCacheKey(
		string $schema,
		array $filters,
		?string $search,
		?string $organization,
		array $dimensions = self::DIMENSIONS,
	): string {
		$user = $this->userSession->getUser();

		$userId = 'anonymous';
		if ($user !== null) {
			$userId = $user->getUID();
		}

		ksort($filters);
		foreach (array_keys($filters) as $dimension) {
			sort($filters[$dimension]);
		}

		$keyData = [
			'schema' => $schema,
			'filters' => $filters,
			'search' => $search,
			'organization' => $organization ?? $this->getCurrentOrganisation(),
			'user' => $userId,
			// The dimension set: an answer cached before a dimension was added
			// (insight-supplier-facet) is not served after it.
			'dimensions' => $dimensions,
		];

		return 'facets_' . md5(json_encode($keyData));
	}//end buildCacheKey()

	/**
	 * Fetch the bounded, RBAC/tenant-scoped, search-filtered candidate object set
	 * for the requested schema. Pages via `searchObjectsPaginated()` up to the
	 * documented `MAX_BASE_PAGES` ceiling instead of ever issuing a single
	 * unbounded `searchObjects()` call.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service.
	 * @param array $request The request: `schema` (`module` or `dienst`), `search` (the free-text
	 *                       query or null) and `organization` (the organisation override or null).
	 *
	 * @return array{objects: array<int,array>, truncated: bool} The candidate objects, and whether the paging ceiling cut them.
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-queries-must-be-bounded
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-counts-must-respect-the-callers-rbactenant-context
	 * @spec openspec/changes/archive/2026-11-25-insight-exports-and-custom-reports/specs/catalogue-exports-and-reports/spec.md#requirement-req-cer-002-the-applications-and-services-pages-shall-export-the-rows-the-facets-the-quick-filter-and-the-search-leave
	 */
	private function fetchBaseObjects(ObjectServiceInterface $objectService, array $request): array {
		$baseQuery = $this->baseObjectQuery(request: $request);
		if ($baseQuery === null) {
			return ['objects' => [], 'truncated' => false];
		}

		$fetched   = $this->fetchBasePages(objectService: $objectService, baseQuery: $baseQuery);
		$truncated = ($fetched['page'] > self::MAX_BASE_PAGES);
		if ($truncated === true) {
			$this->logPagingCeiling(schema: $request['schema']);
		}

		return ['objects' => self::withoutMerged(objects: $fetched['objects']), 'truncated' => $truncated];
	}//end fetchBaseObjects()

	/**
	 * The objects without those OpenRegister merged into another record, so
	 * the lists and their facet counts leave them out. A merged record keeps
	 * its own detail page.
	 *
	 * @param array<int, array<string, mixed>> $objects The normalised objects.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/record-reconciliation/spec.md#requirement-req-rrc-004-merged-applications-and-services-shall-leave-the-lists-and-point-readers-to-the-survivor
	 */
	public static function withoutMerged(array $objects): array {
		return array_values(
			array_filter(
				$objects,
				static fn (array $object): bool => ($object['recordStatus'] ?? null) !== 'Merged'
			)
		);
	}//end withoutMerged()

	/**
	 * The base query of a facet request: the configured register and schema,
	 * the organisation scope and the search filter; null (logged) when the
	 * register or schema is not configured.
	 *
	 * @param array $request The request: `schema`, `search` and `organization`.
	 *
	 * @return array|null
	 */
	private function baseObjectQuery(array $request): ?array {
		$ids = $this->configuredRegisterSchema(schema: $request['schema']);
		if ($ids === null) {
			return null;
		}

		$baseQuery = ['@self' => ['register' => (int)$ids['register'], 'schema' => (int)$ids['schema']]];

		// RBAC/tenant scoping: identical convention to ViewService — an explicit
		// organisation filter, `_rbac`/`_multitenancy` left at their `true`
		// defaults (no separate unscoped counting path).
		$orgToApply = $request['organization'] ?? $this->getCurrentOrganisation();
		if ($orgToApply !== null) {
			$baseQuery['@self']['organisation'] = $orgToApply;
		}

		return $this->queryBuilder->applySearchFilter(baseQuery: $baseQuery, search: $request['search']);
	}//end baseObjectQuery()

	/**
	 * The voorzieningen register and the schema's id, or null (logged) when either is not configured.
	 *
	 * @param string $schema The facet schema.
	 *
	 * @return array{register: mixed, schema: mixed}|null
	 */
	private function configuredRegisterSchema(string $schema): ?array {
		$voorzieningenConfig = $this->catalogue->getVoorzieningenConfig();
		$registerId = $voorzieningenConfig['register'] ?? null;
		// NOT `$schema . '_schema'`: the slugs are English now and the stored
		// config keys are still Dutch, so the derived key would miss and this
		// method would log "not configured" and return an empty facet set —
		// which renders as a page with no filters rather than as an error.
		//
		// Read as a CONSTANT rather than through CatalogueLocator: this class
		// takes that service as a collaborator and every test mocks it, so a
		// method call here returns the mock's default and the lookup misses in
		// exactly the tests meant to catch that.
		$schemaKey = (CatalogueLocator::LEGACY_SCHEMA_KEY[$schema] ?? $schema . '_schema');
		$schemaId = ($voorzieningenConfig[$schemaKey] ?? null);

		if (empty($registerId) === true || empty($schemaId) === true) {
			$this->logger->warning(message: 'FacetService: voorzieningen register/schema not configured', context: ['schema' => $schema]);
			return null;
		}

		return ['register' => $registerId, 'schema' => $schemaId];
	}//end configuredRegisterSchema()

	/**
	 * Read the base query page by page until a short or the last page, or the paging ceiling.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service.
	 * @param array $baseQuery The base query.
	 *
	 * @return array{objects: array<int, array>, page: int} The objects, and the page paging stopped at.
	 */
	private function fetchBasePages(ObjectServiceInterface $objectService, array $baseQuery): array {
		$allObjects = [];
		$page = 1;

		while ($page <= self::MAX_BASE_PAGES) {
			$paginated = $objectService->searchObjectsPaginated($this->pagedQuery(baseQuery: $baseQuery, page: $page));
			$results = array_map(fn (mixed $entry): array => $this->normalizeObject(object: $entry), ($paginated['results'] ?? []));
			$allObjects = array_merge($allObjects, $results);

			if (count($results) < self::BASE_OBJECT_LIMIT || $page >= (int)($paginated['pages'] ?? 1)) {
				break;
			}

			$page++;
		}

		return ['objects' => $allObjects, 'page' => $page];
	}//end fetchBasePages()

	/**
	 * One page of the base query.
	 *
	 * @param array $baseQuery The base query.
	 * @param int $page The page.
	 *
	 * @return array
	 */
	private function pagedQuery(array $baseQuery, int $page): array {
		$pagedQuery = $baseQuery;
		$pagedQuery['_limit'] = self::BASE_OBJECT_LIMIT;
		$pagedQuery['_page'] = $page;

		return $pagedQuery;
	}//end pagedQuery()

	/**
	 * Warn that the base object set was cut at the paging ceiling.
	 *
	 * @param string $schema The facet schema.
	 *
	 * @return void
	 */
	private function logPagingCeiling(string $schema): void {
		$this->logger->warning(
			message: 'FacetService: base object set exceeded the documented paging ceiling — '
				. 'facet counts are computed over a bounded subset, not the full register',
			context: [
				'schema' => $schema,
				'maxPages' => self::MAX_BASE_PAGES,
				'limitPerPage' => self::BASE_OBJECT_LIMIT,
			]
		);
	}//end logPagingCeiling()

	/**
	 * Normalize a single OpenRegister search result into a plain data-bag
	 * array, tolerant of the several shapes OpenRegister can hand back.
	 *
	 * `ObjectService::searchObjectsPaginated()`/`searchObjects()` return
	 * `OCA\OpenRegister\Db\ObjectEntity` instances in production (confirmed
	 * live: `ObjectEntity` given where an `array` was assumed), NOT plain
	 * arrays — only the unit-test stub returned arrays, which is how this
	 * shipped green and dead. This is the single boundary every OR search
	 * result MUST pass through before any other FacetService method (all of
	 * which are `array`-typed) touches it.
	 *
	 * Preference order: already an array → returned as-is. An `ObjectEntity`
	 * (or any object exposing `jsonSerialize()`) → `jsonSerialize()`, which
	 * merges the payload properties with `@self` metadata AND mirrors the id
	 * at the top level (see `ObjectEntity::jsonSerialize()`), so both the
	 * payload fields `extractRelatedIdentifiers()`/`extractRelatedNames()`
	 * read AND the `id`/`@self.id` shapes `objectIdentifier()` reads survive.
	 * An object exposing only `getObject()` → that (payload only, `id`
	 * still present at top level per `ObjectEntity::getObject()`). Anything
	 * else → cast to array as a last-resort fallback.
	 *
	 * @param mixed $object A single OpenRegister search result entry.
	 *
	 * @return array The normalized data-bag array.
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-endpoint-returns-gemma-dimension-counts
	 */
	private function normalizeObject(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return (array)$object->jsonSerialize();
		}

		if (is_object($object) === true && method_exists($object, 'getObject') === true) {
			return (array)$object->getObject();
		}

		return (array)$object;
	}//end normalizeObject()

	/**
	 * Resolve the module object(s) backing each base object's GEMMA dimensions.
	 *
	 * For `module`, the object IS the module (identity map). For `dienst`, GEMMA
	 * links are only transitive via `dienst.modules` — the linked module objects
	 * are resolved with a single bounded batch lookup.
	 *
	 * @param array $parts Keyed by objectService, schema, baseObjects: OpenRegister object service; `module` or `dienst`; The candidate
	 *                     objects from `fetchBaseObjects()`.
	 *
	 * @return array<string,array<int,array>> Object id => list of module objects.
	 */
	private function resolveModulesPerObject(array $parts): array {
		$modulesByObjectId = [];

		if ($parts['schema'] === 'module') {
			foreach ($parts['baseObjects'] as $module) {
				$objectId = $this->objectIdentifier(object: $module);
				$modulesByObjectId[$objectId] = [$module];
			}

			return $modulesByObjectId;
		}

		// $parts['schema'] === 'catalogService': collect every referenced module identifier across
		// the bounded candidate set, then resolve them with one batch lookup.
		$moduleIdsByDienstId = [];
		$allModuleIds = [];

		foreach ($parts['baseObjects'] as $service) {
			$dienstId = $this->objectIdentifier(object: $service);
			$moduleIds = $this->extractRelatedIdentifiers(object: $service, field: 'modules');

			$moduleIdsByDienstId[$dienstId] = $moduleIds;
			$allModuleIds = array_merge($allModuleIds, $moduleIds);
		}

		$modulesById = $this->fetchModulesByIdentifiers(
			objectService: $parts['objectService'],
			identifiers: array_values(array_unique($allModuleIds))
		);

		foreach ($moduleIdsByDienstId as $dienstId => $moduleIds) {
			$modules = [];
			foreach ($moduleIds as $moduleId) {
				if (isset($modulesById[$moduleId]) === true) {
					$modules[] = $modulesById[$moduleId];
				}
			}

			$modulesByObjectId[$dienstId] = $modules;
		}

		return $modulesByObjectId;
	}//end resolveModulesPerObject()

	/**
	 * Batch-fetch module objects by their OpenRegister object id, bounded by an
	 * explicit `_limit`.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister object service.
	 * @param array $identifiers Distinct module object identifiers to resolve.
	 *
	 * @return array<string,array> Module id => module object.
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-queries-must-be-bounded
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchSelection is a stateless adapter between OpenRegister search signatures.
	 */
	private function fetchModulesByIdentifiers(ObjectServiceInterface $objectService, array $identifiers): array {
		if (empty($identifiers) === true) {
			return [];
		}

		$voorzieningenConfig = $this->catalogue->getVoorzieningenConfig();
		$registerId = $voorzieningenConfig['register'] ?? null;
		$schemaId = $voorzieningenConfig['module_schema'] ?? null;

		if (empty($registerId) === true || empty($schemaId) === true) {
			return [];
		}

		$query = [
			'@self' => [
				'register' => (int)$registerId,
				'schema' => (int)$schemaId,
			],
			'id' => $identifiers,
			'_limit' => self::ELEMENT_LOOKUP_LIMIT,
		];

		try {
			$results = $objectService->searchObjects(...(new SearchSelection())->fromQuery(service: $objectService, method: 'searchObjects', query: $query));
		} catch (\Exception $e) {
			$this->logger->warning(message: 'FacetService: failed to batch-resolve linked modules', context: ['error' => $e->getMessage()]);
			return [];
		}

		if (is_array($results) === false) {
			// Defensive: `searchObjects()`'s declared return type is
			// `array|int` (a `count`-mode caller could pass a shape that
			// resolves to an int); this call site is never in count mode,
			// but stay defensive rather than fatal on an unexpected shape.
			return [];
		}

		return $this->indexByIdentifier(results: $results);
	}//end fetchModulesByIdentifiers()

	/**
	 * Normalise search results and key them by their object identifier.
	 *
	 * @param array $results The search results, arrays or serialisable objects.
	 *
	 * @return array<string,array> Identifier => normalised object.
	 */
	private function indexByIdentifier(array $results): array {
		$byId = [];
		foreach (array_map(fn (mixed $entry): array => $this->normalizeObject(object: $entry), $results) as $object) {
			$byId[$this->objectIdentifier(object: $object)] = $object;
		}

		return $byId;
	}//end indexByIdentifier()

	/**
	 * Build the per-object GEMMA dimension value map: for every base object,
	 * the set of referenceComponent/standard names it carries directly, and
	 * the set of domain/applicationService names resolved transitively via its
	 * linked `element` objects. From the same element lookup, the GEMMA
	 * definition of each referenceComponent value by its display name.
	 *
	 * @param array<string,array<int,array>> $modulesByObjectId Object id => module objects.
	 *
	 * @return array{0: array<string,array<string,string[]>>, 1: array<string,array{documentation: string, gemmaUrl: string}>}
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-endpoint-returns-gemma-dimension-counts
	 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-gemma-terms-show-their-definition-where-they-appear-req-gpl-003
	 */
	private function dimensionValuesAndDefinitions(array $modulesByObjectId): array {
		// Pass 1: direct fields (referenceComponent identifiers + standard identifiers).
		$direct = array_map(fn (array $modules): array => $this->directDimensions(modules: $modules), $modulesByObjectId);
		$allRefCompIds = array_values(array_unique(array_merge([], ...array_values(array_column($direct, 'refCompIds')))));

		// Pass 2: resolve referenceComponent elements themselves (for the
		// referenceComponent facet's display value + the `domain` field).
		$elementsById = $this->resolveElementsByIdentifier(identifiers: $allRefCompIds);

		// Pass 3: resolve applicationService elements reachable via a `relation`
		// touching one of the referenceComponent elements.
		$resolution = new DimensionResolution(
			elementsById: $elementsById,
			applicationServices: $this->resolveApplicatieservicesForReferentiecomponenten(refCompIds: $allRefCompIds)
		);

		// Assemble the final per-object dimension map.
		return [
			array_map(fn (array $values): array => $this->objectDimensions(resolution: $resolution, direct: $values), $direct),
			$this->definitionsByName(elementsById: $elementsById, refCompIds: $allRefCompIds),
		];
	}//end dimensionValuesAndDefinitions()

	/**
	 * The GEMMA definition and GEMMA Online link of each referenceComponent,
	 * by the display name its facet value carries. The first element with a
	 * name keeps it.
	 *
	 * @param array<string,array> $elementsById Element identifier => element object.
	 * @param array<int,string> $refCompIds The referenceComponent identifiers.
	 *
	 * @return array<string,array{documentation: string, gemmaUrl: string}>
	 *
	 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-gemma-terms-show-their-definition-where-they-appear-req-gpl-003
	 */
	private function definitionsByName(array $elementsById, array $refCompIds): array {
		$definitions = [];
		foreach ($refCompIds as $refCompId) {
			$element = ($elementsById[$refCompId] ?? []);
			$name = $this->elementDisplayName(element: $element, fallbackIdentifier: $refCompId);
			if (isset($definitions[$name]) === true) {
				continue;
			}

			$definitions[$name] = [
				'documentation' => self::trimmedString(value: ($element['documentation'] ?? null)),
				'gemmaUrl' => self::trimmedString(value: ($element['gemmaUrl'] ?? null)),
			];
		}

		return $definitions;
	}//end definitionsByName()

	/**
	 * A value as a trimmed string, '' when it is not a string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The string.
	 */
	private static function trimmedString(mixed $value): string {
		if (is_string($value) === true) {
			return trim($value);
		}

		return '';
	}//end trimmedString()

	/**
	 * The referenceComponent buckets, each with its GEMMA definition and
	 * GEMMA Online link ('' when the element has none).
	 *
	 * @param array<int,array{value:string,label:string,count:int}> $buckets The buckets.
	 * @param array<string,array{documentation: string, gemmaUrl: string}> $definitions By display name.
	 *
	 * @return array<int,array{value:string,label:string,count:int,documentation:string,gemmaUrl:string}>
	 *
	 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-gemma-terms-show-their-definition-where-they-appear-req-gpl-003
	 */
	private static function withDefinitions(array $buckets, array $definitions): array {
		return array_map(
			static fn (array $bucket): array => array_merge(
				$bucket,
				($definitions[$bucket['value']] ?? ['documentation' => '', 'gemmaUrl' => ''])
			),
			$buckets
		);
	}//end withDefinitions()

	/**
	 * The referenceComponent identifiers and the standard names an object's modules carry, each distinct.
	 *
	 * @param array<int, array> $modules The object's modules.
	 *
	 * @return array{refCompIds: array<int, string>, standards: array<int, string>}
	 */
	private function directDimensions(array $modules): array {
		$refCompIds = [];
		$standards = [];

		foreach ($modules as $module) {
			$refCompIds = array_merge($refCompIds, $this->extractRelatedIdentifiers(object: $module, field: 'referenceComponents'));
			$standards = array_merge($standards, $this->extractRelatedNames(object: $module, field: 'standardVersions'));
		}

		return [
			'refCompIds' => array_values(array_unique($refCompIds)),
			'standards' => array_values(array_unique(array_filter($standards))),
		];
	}//end directDimensions()

	/**
	 * The four dimension values of one object.
	 *
	 * @param DimensionResolution $resolution The resolved elements and application services.
	 * @param array{refCompIds: array<int, string>, standards: array<int, string>} $direct The object's direct values.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function objectDimensions(DimensionResolution $resolution, array $direct): array {
		// `elementDisplayName()` itself falls back to the identifier when the
		// element carries no usable `name` — pass an empty element array when
		// unresolved so the same call covers both cases.
		$refCompNames = array_map(
			fn ($refCompId): string => $this->elementDisplayName(element: ($resolution->elementsById[$refCompId] ?? []), fallbackIdentifier: $refCompId),
			$direct['refCompIds']
		);

		$reached = $this->domainsAndServices(resolution: $resolution, refCompIds: $direct['refCompIds']);

		return [
			'referenceComponent' => array_values(array_unique($refCompNames)),
			'standard' => $direct['standards'],
			'domain' => array_values(array_unique($reached['domain'])),
			'applicationService' => array_values(array_unique($reached['applicationService'])),
		];
	}//end objectDimensions()

	/**
	 * The domains and application services the given reference components reach.
	 *
	 * @param DimensionResolution $resolution The resolved elements and application services.
	 * @param array<int, string>  $refCompIds The reference component identifiers.
	 *
	 * @return array{domain: array<int, string>, applicationService: array<int, string>}
	 */
	private function domainsAndServices(DimensionResolution $resolution, array $refCompIds): array {
		$domeinValues = [];
		$appSvcValues = [];
		foreach ($refCompIds as $refCompId) {
			$domeinValues = array_merge($domeinValues, self::elementDomain(element: ($resolution->elementsById[$refCompId] ?? null)));
			$appSvcValues = array_merge($appSvcValues, array_values($resolution->applicationServices[$refCompId] ?? []));
		}

		return ['domain' => $domeinValues, 'applicationService' => $appSvcValues];
	}//end domainsAndServices()

	/**
	 * An object as the array its properties make. ArchiMateService answers
	 * with OpenRegister ObjectEntity instances, which cannot be indexed like
	 * an array: reading `$relation['source']` on one threw, so the facet
	 * endpoint failed with HTTP 500 as soon as any module linked a real
	 * reference component.
	 *
	 * @param mixed $object An object entity or an array.
	 *
	 * @return array<string,mixed> The object's properties.
	 */
	private static function asArray(mixed $object): array {
		if (is_array($object) === true) {
			return $object;
		}

		if ($object instanceof \JsonSerializable) {
			$data = $object->jsonSerialize();
			if (is_array($data) === true) {
				return $data;
			}
		}

		return [];
	}//end asArray()

	/**
	 * The trimmed domain of an element, as a list of none or one.
	 *
	 * @param array|null $element The element, or null when unresolved.
	 *
	 * @return array<int, string>
	 */
	private static function elementDomain(?array $element): array {
		$domain = $element[self::ELEMENT_DOMAIN_PROPERTY] ?? null;
		if (is_string($domain) === true && trim($domain) !== '') {
			return [trim($domain)];
		}

		return [];
	}//end elementDomain()

	/**
	 * Resolve `element` objects by identifier, bounded by an explicit `_limit`.
	 * Reuses `ArchiMateService::getElementObjects()` — the same AMEF register +
	 * schema resolution `ViewService`'s relationship-resolution helpers already
	 * use — rather than re-deriving the AMEF register/schema ids here.
	 *
	 * @param array $identifiers Distinct element identifiers to resolve.
	 *
	 * @return array<string,array> Element identifier => element object.
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-endpoint-returns-gemma-dimension-counts
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-queries-must-be-bounded
	 */
	private function resolveElementsByIdentifier(array $identifiers): array {
		if (empty($identifiers) === true) {
			return [];
		}

		// A module's referenceComponents is a relation field, so it holds the
		// element objects' uuids; an inline or imported link may carry the
		// ArchiMate `identifier` instead. Look each kind up by its own key.
		$uuidPattern = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
		$uuids = array_values(array_filter($identifiers, static fn ($id): bool => preg_match($uuidPattern, (string)$id) === 1));
		$archiMateIds = array_values(array_diff($identifiers, $uuids));

		$elements = [];
		try {
			if (empty($archiMateIds) === false) {
				$elements = $this->archiMateService->getElementObjects(
					[
						'identifier' => $archiMateIds,
						'limit' => self::ELEMENT_LOOKUP_LIMIT,
					]
				);
			}

			if (empty($uuids) === false) {
				$elements = array_merge(
					$elements,
					$this->archiMateService->getElementObjects(
						[
							'_ids' => $uuids,
							'limit' => self::ELEMENT_LOOKUP_LIMIT,
						]
					)
				);
			}
		} catch (\Exception $e) {
			$this->logger->warning(message: 'FacetService: failed to resolve linked elements', context: ['error' => $e->getMessage()]);
			return [];
		}

		return $this->elementsByIdentifier(elements: $elements);
	}//end resolveElementsByIdentifier()

	/**
	 * Keys each element by its uuid (when it has one) and by its ArchiMate identifier.
	 *
	 * @param array $elements The element objects.
	 *
	 * @return array<string,array> Element uuid or identifier => element object.
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-endpoint-returns-gemma-dimension-counts
	 */
	private function elementsByIdentifier(array $elements): array {
		$byIdentifier = [];
		foreach ($elements as $element) {
			$element = self::asArray(object: $element);
			$uuid    = $element['@self']['id'] ?? $element['id'] ?? null;
			if (is_string($uuid) === true && $uuid !== '') {
				$byIdentifier[$uuid] = $element;
			}

			$identifier = $element['identifier'] ?? $this->objectIdentifier(object: $element);
			$byIdentifier[$identifier] = $element;
		}

		return $byIdentifier;
	}//end elementsByIdentifier()

	/**
	 * Resolve, for each referenceComponent identifier, the distinct display
	 * names of `Applicatieservice`-typed `element` objects reachable via a
	 * `relation` object touching it (either endpoint) — the module schema has
	 * no direct applicationService link, so this two-hop lookup mirrors the
	 * relationship-resolution pattern `ViewService`/`ArchiMateService` already
	 * perform for referenceComponent overlays (design.md trade-offs).
	 *
	 * @param array $refCompIds Distinct referenceComponent element identifiers.
	 *
	 * @return array<string,string[]> Referentiecomponent identifier => applicationService names.
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-endpoint-returns-gemma-dimension-counts
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-queries-must-be-bounded
	 */
	private function resolveApplicatieservicesForReferentiecomponenten(array $refCompIds): array {
		if (empty($refCompIds) === true) {
			return [];
		}

		try {
			$relations = $this->archiMateService->getRelationshipObjects(
				[
					'limit' => self::ELEMENT_LOOKUP_LIMIT,
				]
			);
		} catch (\Exception $e) {
			$this->logger->warning(
				message: 'FacetService: failed to resolve relationships for applicationService facet',
				context: ['error' => $e->getMessage()]
			);
			return [];
		}

		$otherEpsByRefComp = $this->collectRelationEndpoints(relations: $relations, refCompIds: $refCompIds);

		if (empty($otherEpsByRefComp) === true) {
			return [];
		}

		$allOtherIds = array_values(array_unique(array_merge(...array_values($otherEpsByRefComp))));
		$elementsById = $this->resolveElementsByIdentifier(identifiers: $allOtherIds);

		return $this->mapEndpointsToApplicatieserviceNames(otherEpsByRefComp: $otherEpsByRefComp, elementsById: $elementsById);

	}//end resolveApplicatieservicesForReferentiecomponenten()

	/**
	 * For every `relation` object, record the OTHER endpoint (source or
	 * target) whenever one side matches a referenceComponent identifier —
	 * relations are undirected for this lookup's purposes (either endpoint
	 * order counts).
	 *
	 * @param array $relations Bounded relation objects.
	 * @param array $refCompIds Distinct referenceComponent element identifiers.
	 *
	 * @return array<string,string[]> Referentiecomponent identifier => other-endpoint identifiers.
	 */
	private function collectRelationEndpoints(array $relations, array $refCompIds): array {
		$refCompLookup = array_flip($refCompIds);
		$otherEpsByRefComp = [];

		foreach ($relations as $relation) {
			$relation = self::asArray(object: $relation);
			$source   = $relation['source'] ?? null;
			$target = $relation['target'] ?? null;
			if (is_string($source) === false || is_string($target) === false) {
				continue;
			}

			if (isset($refCompLookup[$source]) === true) {
				$otherEpsByRefComp[$source][] = $target;
			}

			if (isset($refCompLookup[$target]) === true) {
				$otherEpsByRefComp[$target][] = $source;
			}
		}

		return $otherEpsByRefComp;
	}//end collectRelationEndpoints()

	/**
	 * Filter each referenceComponent's other-endpoint identifiers down to
	 * `Applicatieservice`-typed elements and resolve their display names.
	 *
	 * @param array $otherEpsByRefComp Referentiecomponent identifier => other-endpoint identifiers.
	 * @param array $elementsById Resolved element identifier => element object.
	 *
	 * @return array<string,string[]> Referentiecomponent identifier => applicationService names.
	 */
	private function mapEndpointsToApplicatieserviceNames(array $otherEpsByRefComp, array $elementsById): array {
		$result = [];

		foreach ($otherEpsByRefComp as $refCompId => $otherIds) {
			$names = $this->applicatieserviceNames(otherIds: $otherIds, elementsById: $elementsById);
			if (empty($names) === false) {
				$result[$refCompId] = $names;
			}
		}

		return $result;
	}//end mapEndpointsToApplicatieserviceNames()

	/**
	 * The distinct display names of the `Applicatieservice` elements among some identifiers.
	 *
	 * @param array $otherIds     Identifiers of the elements at the other end.
	 * @param array $elementsById Resolved element identifier => element object.
	 *
	 * @return string[] The names, in the order they were found.
	 */
	private function applicatieserviceNames(array $otherIds, array $elementsById): array {
		$names = [];
		foreach (array_unique($otherIds) as $otherId) {
			$element = $elementsById[$otherId] ?? null;
			if ($element === null || ($element['gemmaType'] ?? null) !== 'Applicatieservice') {
				continue;
			}

			$names[] = $this->elementDisplayName(element: $element, fallbackIdentifier: $otherId);
		}

		return array_values(array_unique($names));
	}//end applicatieserviceNames()

	/**
	 * Compute disjunctive facet buckets for every dimension: a dimension's own
	 * counts are computed over the set narrowed by every OTHER selected
	 * dimension (not its own selection) — "self-count is not narrowed by its
	 * own selection" per the spec scenario.
	 *
	 * @param array $dimValsByObjId Object id => dimension => values.
	 * @param array $selectedFilters Normalized selected filters.
	 * @param array<string, array<string, string>> $labels Per dimension, the label of a value (the supplier's name
	 *                                                     by its id); a value without one is its own label.
	 *
	 * @return array<string,array<int,array{value:string,label:string,count:int}>>
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-counts-reflect-the-currently-filtered-set-not-the-unfiltered-universe
	 */
	private function computeFacets(array $dimValsByObjId, array $selectedFilters, array $labels = []): array {
		$facets = [];

		foreach (self::DIMENSIONS as $dimension) {
			$narrowedObjectIds = $this->filterObjectIds(
				dimValsByObjId: $dimValsByObjId,
				selectedFilters: $selectedFilters,
				excludeDimension: $dimension
			);

			$counts = [];
			foreach ($narrowedObjectIds as $objectId) {
				$values = $dimValsByObjId[$objectId][$dimension] ?? [];
				foreach ($values as $value) {
					$counts[$value] = ($counts[$value] ?? 0) + 1;
				}
			}

			arsort($counts);

			$bucket = [];
			foreach ($counts as $value => $count) {
				$value = (string)$value;
				$bucket[] = [
					'value' => $value,
					'label' => ($labels[$dimension][$value] ?? $value),
					'count' => $count,
				];
			}

			// Present as an empty array, never omitted.
			$facets[$dimension] = $bucket;
		}//end foreach

		return $facets;
	}//end computeFacets()

	/**
	 * Filter the candidate object ids by the currently selected facet filters:
	 * OR within a dimension, AND across dimensions. `$excludeDimension` skips
	 * applying that one dimension's own filter (used when computing that
	 * dimension's own disjunctive counts).
	 *
	 * @param array $dimValsByObjId Object id => dimension => values.
	 * @param array $selectedFilters Normalized selected filters.
	 * @param string|null $excludeDimension Dimension to skip filtering on, or null.
	 *
	 * @return string[] Matching object ids.
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-counts-reflect-the-currently-filtered-set-not-the-unfiltered-universe
	 */
	private function filterObjectIds(array $dimValsByObjId, array $selectedFilters, ?string $excludeDimension): array {
		$matched = [];

		foreach ($dimValsByObjId as $objectId => $dimensionValues) {
			$isMatch = true;

			foreach ($selectedFilters as $dimension => $selectedValues) {
				if ($dimension === $excludeDimension) {
					continue;
				}

				$objectValues = $dimensionValues[$dimension] ?? [];
				// OR within a dimension: at least one selected value must be present.
				if (count(array_intersect($selectedValues, $objectValues)) === 0) {
					$isMatch = false;
					break;
				}
			}

			if ($isMatch === true) {
				$matched[] = $objectId;
			}
		}

		return $matched;
	}//end filterObjectIds()

	/**
	 * The identifier of a single related object: a uuid string, or an object
	 * carrying `id` (or `@self.id`). An empty relation (`{}` or null) gives
	 * none. Unlike {@see self::extractRelatedIdentifiers()} this never reads
	 * the fields of a related object as a list of identifiers.
	 *
	 * @param mixed $value The relation value.
	 *
	 * @return list<string> Zero or one identifier.
	 *
	 * @spec openspec/specs/supplier-facet/spec.md#requirement-req-sfc-001-the-facet-endpoint-shall-return-a-supplier-facet-with-a-count-per-organisation
	 */
	private static function relatedIdentifier(mixed $value): array {
		if (is_string($value) === true && trim($value) !== '') {
			return [trim($value)];
		}

		if (is_array($value) === false) {
			return [];
		}

		$id = ($value['id'] ?? $value['@self']['id'] ?? null);
		if ((is_string($id) === true && $id !== '') || is_int($id) === true) {
			return [(string)$id];
		}

		return [];
	}//end relatedIdentifier()

	/**
	 * The names of the organisations, by id, from one bounded read on the
	 * configured organisation schema (insight-supplier-facet D2). An
	 * organisation without a name, or one the read did not return, is
	 * labelled by its id.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister's object service.
	 * @param list<string>           $identifiers   The organisation ids.
	 *
	 * @return array<string, string> Name by id.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchSelection is a stateless adapter between OpenRegister search signatures.
	 *
	 * @spec openspec/specs/supplier-facet/spec.md#requirement-req-sfc-001-the-facet-endpoint-shall-return-a-supplier-facet-with-a-count-per-organisation
	 */
	private function organisationNames(ObjectServiceInterface $objectService, array $identifiers): array {
		$names = array_combine($identifiers, $identifiers);
		$config = $this->catalogue->getVoorzieningenConfig();
		$registerId = ($config['register'] ?? null);
		$schemaId = ($config['organisatie_schema'] ?? null);
		if ($identifiers === [] || empty($registerId) === true || empty($schemaId) === true) {
			return $names;
		}

		try {
			// OpenRegister main takes the id selection as a SearchOptions
			// argument and ignores an `id` list in the query, which then
			// matched nothing and left every supplier labelled by its id.
			$results = $objectService->searchObjects(
				...array_merge(
					[
						'query' => [
							'@self' => ['register' => (int)$registerId, 'schema' => (int)$schemaId],
							'_limit' => self::ELEMENT_LOOKUP_LIMIT,
						],
					],
					(new SearchSelection())->ids(service: $objectService, method: 'searchObjects', ids: $identifiers)
				)
			);
		} catch (\Exception $e) {
			$this->logger->warning(message: 'FacetService: failed to read supplier names', context: ['error' => $e->getMessage()]);
			return $names;
		}

		if (is_array($results) === false) {
			return $names;
		}

		return $this->namesFromResults(names: $names, results: $results);
	}//end organisationNames()

	/**
	 * Replace the identifier fallback of each requested supplier with its organisation's display name.
	 *
	 * @param array<string, string> $names   The names by identifier, each starting as the identifier itself.
	 * @param array                 $results The organisation objects the lookup returned.
	 *
	 * @return array<string, string> The names; an identifier nobody returned keeps its fallback.
	 */
	private function namesFromResults(array $names, array $results): array {
		foreach ($results as $entry) {
			$organisation = $this->normalizeObject(object: $entry);
			$id = $this->objectIdentifier(object: $organisation);
			if (isset($names[$id]) === true) {
				$names[$id] = $this->elementDisplayName(element: $organisation, fallbackIdentifier: $id);
			}
		}

		return $names;
	}//end namesFromResults()

	/**
	 * Extract related-object identifiers from an array/relation field, tolerant
	 * of the several shapes OpenRegister relation fields can carry (mirrors
	 * `ViewService::extractReferentieComponenten()`'s shape-tolerant parsing —
	 * that helper is `private` on ViewService so is re-implemented narrowly
	 * here rather than duplicating ViewService's whole relationship-resolution
	 * surface).
	 *
	 * @param array $object The object carrying the relation field.
	 * @param string $field The relation field name.
	 *
	 * @return string[] Related object identifiers.
	 */
	private function extractRelatedIdentifiers(array $object, string $field): array {
		$value = $object[$field] ?? null;
		if (is_string($value) === true) {
			return [$value];
		}

		if (is_array($value) === false) {
			return [];
		}

		$identifiers = array_map(fn (mixed $entry): ?string => $this->relationEntryIdentifier(entry: $entry), $value);
		return array_values(array_filter($identifiers, static fn (?string $identifier): bool => $identifier !== null));
	}//end extractRelatedIdentifiers()

	/**
	 * The identifier of one relation entry: the string itself, or an object's id, identifier
	 * or @self id when that is a string or an integer.
	 *
	 * @param mixed $entry The relation entry.
	 *
	 * @return string|null The identifier, or null when the entry has none.
	 */
	private function relationEntryIdentifier(mixed $entry): string|null {
		if (is_string($entry) === true) {
			return $entry;
		}

		$id = null;
		if (is_array($entry) === true) {
			$id = $entry['id'] ?? $entry['identifier'] ?? $entry['@self']['id'] ?? null;
		}

		if (is_string($id) === true || is_int($id) === true) {
			return (string)$id;
		}

		return null;
	}//end relationEntryIdentifier()

	/**
	 * Extract related-object display names (falling back to the identifier)
	 * from an array/relation field carrying inline related-object data.
	 *
	 * @param array $object The object carrying the relation field.
	 * @param string $field The relation field name.
	 *
	 * @return string[] Related object display names.
	 */
	private function extractRelatedNames(array $object, string $field): array {
		$value = $object[$field] ?? null;
		if (is_array($value) === false) {
			return [];
		}

		$names = [];
		foreach ($value as $entry) {
			if (is_string($entry) === true) {
				$names[] = $entry;
			} elseif (is_array($entry) === true) {
				$name = $entry['name'] ?? $entry['title'] ?? $entry['id'] ?? $entry['identifier'] ?? null;
				if (is_string($name) === true) {
					$names[] = $name;
				}
			}
		}

		return $names;
	}//end extractRelatedNames()

	/**
	 * Resolve an element's display name, falling back to its identifier.
	 *
	 * @param array $element The element object.
	 * @param string $fallbackIdentifier Fallback when `name` is missing/blank.
	 *
	 * @return string The display name.
	 */
	private function elementDisplayName(array $element, string $fallbackIdentifier): string {
		$name = $element['name'] ?? null;
		if (is_string($name) === true && trim($name) !== '') {
			return trim($name);
		}

		return $fallbackIdentifier;
	}//end elementDisplayName()

	/**
	 * Resolve a stable identifier for an OpenRegister object (id, falling back
	 * to identifier/uuid shapes).
	 *
	 * @param array $object The object.
	 *
	 * @return string The identifier.
	 */
	private function objectIdentifier(array $object): string {
		$id = $object['id'] ?? $object['@self']['id'] ?? $object['identifier'] ?? $object['uuid'] ?? null;
		if ($id === null) {
			// Extremely defensive fallback — should not happen for real OR objects.
			$id = md5(json_encode($object));
		}

		return (string)$id;
	}//end objectIdentifier()

	/**
	 * Get the current user's active organisation UUID, mirroring
	 * `ViewService::getCurrentOrganisation()`'s OpenRegister OrganisationService lookup.
	 *
	 * @return string|null Current organisation UUID or null if not available.
	 */
	private function getCurrentOrganisation(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		try {
			$organisationService = $this->container->get('OCA\OpenRegister\Service\OrganisationService');
			$activeOrg = $organisationService->getActiveOrganisation();
			if ($activeOrg !== null) {
				return $activeOrg->getUuid();
			}

			return null;
		} catch (\Exception $e) {
			$this->logger->warning(
				message: 'FacetService: failed to get current organisation from OpenRegister',
				context: ['error' => $e->getMessage()]
			);
			return null;
		}

	}//end getCurrentOrganisation()

	/**
	 * Get ObjectService from the container.
	 *
	 * @return ObjectServiceInterface|null ObjectService instance or null if not available.
	 */
	private function getObjectService(): ?ObjectServiceInterface {
		try {
			return $this->container->get(ObjectService::class);
		} catch (\Exception $e) {
			$this->logger->error(message: 'FacetService: failed to get ObjectService', context: ['error' => $e->getMessage()]);
			return null;
		}

	}//end getObjectService()
}//end class
