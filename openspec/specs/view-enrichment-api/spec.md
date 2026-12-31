---
status: done
---

# view-enrichment-api Specification

## Purpose
Provides the stackiq view enrichment API that augments base GEMMA architecture views with organisation-specific module and deelnames overlay nodes, computed server-side and returned in the standard viewNode format so the frontend rendering pipeline is unchanged. Frontend filter toggles map to enrichment query parameters, enrichment is scoped to an active or specified organisation, and the API supports caching, input validation, concurrent requests, synthetic relationships, and node-count metadata.
## Requirements
### Requirement: Frontend MUST call enrichment API for views
The frontend MUST use the stackiq enrichment API (`/stackiq/api/views/{viewId}`) instead of the OpenRegister direct API (`/openregister/api/objects/vng-gemma/view/{id}`) for all view rendering.

#### Scenario: Beheer view loads with enrichment
@e2e exclude spec drift: the app has no `/beheer/view/{id}` route; a view opens at `/views/:id` (src/manifest.d/architecture-views.json), which tests/vitest/architectureViewEditorUsageOverlay.spec.js drives (vitest): switching a toggle on asks `GET /apps/stackiq/api/views/{id}` with exactly that toggle's enrichment parameter. The scenario holds once it names the route the app has
- GIVEN a user navigates to `/beheer/view/{id}`
- WHEN the view component mounts
- THEN the frontend MUST request `GET /stackiq/api/views/{viewId}`
- AND the request MUST include enrichment parameters based on active filter toggles

#### Scenario: Public view loads with enrichment
@e2e exclude covered in part by tests/vitest/architectureViewEditorUsageOverlay.spec.js (vitest): on `/views/:id` the request goes to `GET /apps/stackiq/api/views/{id}` with the enrichment parameters of the active toggles; no test opens the page as a visitor who is not signed in
- GIVEN a visitor navigates to `/views/{id}`
- WHEN the public view component mounts
- THEN the frontend MUST request `GET /stackiq/api/views/{viewId}`
- AND the request MUST include enrichment parameters based on active filter toggles

#### Scenario: Direct OpenRegister calls are no longer used for views

<!-- @e2e exclude covered by tests/vitest/viewEndpoints.spec.js::'no source file reads a view from the OpenRegister object endpoint' (vitest) — the test scans every source file for the OpenRegister view object URL and the store test asserts the stackiq endpoint is the one called -->
- GIVEN the frontend codebase
- WHEN searching for view data fetch calls
- THEN no calls to `/openregister/api/objects/vng-gemma/view/{id}` MUST exist for rendering
- AND all view rendering MUST go through the enrichment API

#### Scenario: Enrichment API returns 404 for non-existent view

<!-- @e2e exclude covered by tests/Unit/Controller/ViewControllerEnrichmentApiTest.php::testAViewThatDoesNotExistAnswers404WithAnErrorMessage (phpunit) — the 404 and its message are the controller's answer to a service envelope with no view; the unit test asserts both and goes red when the status changes -->

- GIVEN a view ID that does not exist in the system
- WHEN `GET /stackiq/api/views/{invalidId}` is called
- THEN the response MUST have status 404
- AND the response body MUST contain an error message indicating the view was not found

#### Scenario: Invalid view ID format

<!-- @e2e exclude covered by tests/Unit/Controller/ViewControllerContractTest.php::testGetViewRejectsAMalformedIdWith400 (the 400 and its message, the service is never called) and testGetViewPassesUuidSlugAndArchimateIdsThrough (the valid forms still answer) (phpunit) -->

- GIVEN a view ID that cannot be one: it holds a space, a slash or another character outside letters, digits, `.`, `_`, `:` and `-`, starts with one of those punctuation marks, or is longer than 128 characters
- WHEN `GET /stackiq/api/views/{viewId}` is called
- THEN the response MUST have status 400
- AND the error message MUST say the view ID format is invalid
- AND a view addressed by a UUID, a slug or an ArchiMate id such as `view-lv01` MUST still answer as before

#### Scenario: Enrichment API handles server errors gracefully

<!-- @e2e exclude covered by tests/Unit/Controller/ViewControllerEnrichmentApiTest.php::testAFailingServiceAnswers500WithAMessageAndLogsTheError (phpunit) — an unavailable ObjectService cannot be induced from a browser session; the unit test throws from the service and asserts the 500, the message and the error log entry -->

- GIVEN the ObjectService is temporarily unavailable
- WHEN `GET /stackiq/api/views/{viewId}` is called
- THEN the response MUST have status 503 or 500
- AND the response body MUST contain a descriptive error message
- AND the error MUST be logged server-side

### Requirement: Frontend filter toggles MUST map to backend enrichment parameters
The frontend filter toggle state MUST be translated to the correct backend query parameters on each view fetch.

#### Scenario: Gebruik filter is enabled
@e2e exclude covered by tests/vitest/viewStoreToggles.spec.js::'the gebruik toggle alone sends include_gebruik' (vitest) - the store builds the request before it leaves the page; the test turns only the Gebruik toggle on and asserts the fetch carries include_gebruik and no other enrichment parameter.
- GIVEN the user enables the "Gebruik" filter toggle
- WHEN the view is fetched
- THEN the request MUST include `include_gebruik=true`
- AND the request MUST NOT include any other enrichment parameter

#### Scenario: Deelnames filter is enabled
@e2e exclude covered by tests/vitest/viewStoreToggles.spec.js::'the deelnames toggle alone sends include_deelnames_gebruik' (vitest) - the test turns only the Deelnames toggle on and asserts the fetch carries include_deelnames_gebruik and no other enrichment parameter.
- GIVEN the user enables the "Deelnames" filter toggle
- WHEN the view is fetched
- THEN the request MUST include `include_deelnames_gebruik=true`
- AND the request MUST NOT include any other enrichment parameter

#### Scenario: Product filter is enabled

<!-- @e2e exclude covered by tests/vitest/viewStoreToggles.spec.js::'the product toggle alone sends include_products' (vitest) — the store builds the request before it leaves the page; the test turns the Product toggle on and asserts include_products=true on the fetch, and goes red when the toggle no longer maps to the parameter -->

- GIVEN the user enables the "Product" filter toggle
- WHEN the view is fetched
- THEN the request MUST include `include_products=true`

#### Scenario: No filters are enabled
@e2e exclude covered by tests/vitest/viewStoreToggles.spec.js::'with every toggle off a fetch sends no enrichment parameter' (vitest) and tests/Unit/Service/ViewEnricherUsageFlagsTest.php::testWithNeitherFlagNoUsageIsQueriedAndTheBaseViewComesBack (phpunit) - the request half is the store's query, the response half is the enricher returning the base view; both go red when a default flips.
- GIVEN all filter toggles are disabled
- WHEN the view is fetched
- THEN the request MUST NOT include any enrichment parameters
- AND the response MUST contain only the base GEMMA view (viewNodes and viewRelationships from the ArchiMate import)

#### Scenario: Multiple filters enabled simultaneously
@e2e exclude covered by tests/vitest/viewStoreToggles.spec.js::'the gebruik and deelnames toggles together send both parameters' (vitest) - the test turns both toggles on and asserts the fetch carries both parameters and no others; the overlay nodes of the response are covered by ViewEnricherUsageFlagsTest::testOwnedAndSharedGebruikAreBothIncludedAndTheSharedAreMarkedDeelnames (phpunit).
- GIVEN the user enables both "Gebruik" and "Deelnames" toggles
- WHEN the view is fetched
- THEN the request MUST include `include_gebruik=true` and `include_deelnames_gebruik=true`
- AND the response MUST contain base GEMMA nodes plus both owned and deelnames module overlay nodes

### Requirement: Enrichment API MUST return standard viewNode format
The enrichment API MUST return module overlay nodes in the same format as base GEMMA viewNodes so the frontend rendering pipeline requires no structural changes.

#### Scenario: Enriched response contains module nodes

<!-- @e2e exclude covered by tests/Unit/Service/ViewModuleExpanderTest.php::testEveryModuleReferentiecomponentMatchAddsAModuleNodeInViewNodeFormat (phpunit) — the unit test expands a view with module mappings and asserts one node per match, every viewNode field, the parent viewNodeId and _isModuleExpansion -->
- GIVEN a view is requested with `include_modules=true`
- WHEN the active organization has modules linked to referentiecomponenten on this view
- THEN the response `viewNodes` array MUST contain additional entries for each module-referentiecomponent match
- AND each module node MUST have `viewNodeId`, `modelNodeId`, `name`, `type`, `x`, `y`, `width`, `height`, `parent`, `color`, `borderColor` fields
- AND each module node MUST have `parent` set to the matching referentiecomponent's `viewNodeId`
- AND each module node MUST have `_isModuleExpansion` set to `true`

#### Scenario: No matching modules exist

<!-- @e2e exclude covered by tests/Unit/Service/ViewModuleExpanderTest.php::testModulesThatMatchNoReferentiecomponentLeaveOnlyTheBaseNodes (phpunit) — modules that match no referentiecomponent on the view leave the view exactly as it was, without an error -->
- GIVEN a view is requested with `include_modules=true`
- WHEN the active organization has no modules matching referentiecomponenten on this view
- THEN the response MUST contain only the base viewNodes
- AND no error MUST be returned

#### Scenario: Module node positioning is calculated server-side
- GIVEN referentiecomponent R1 at position (100, 200) with size (300, 150)
- AND 3 modules are mapped to R1
- WHEN the enrichment API generates module overlay nodes
- THEN each module node MUST have `x`, `y`, `width`, `height` values that fit within R1's bounds
- AND the 3 modules MUST be stacked vertically without overlap
- AND module width MUST match R1's width minus padding
- not yet implemented: ViewModuleExpander places a module 150 by 50 to the right of its component, so modules do not stack inside it; ConductionNL/stackiq#3215 builds it with its test
@e2e exclude not built yet: the behaviour is missing from the code, so no test can pass; ConductionNL/stackiq#3215 builds it with its test, which replaces this marker

#### Scenario: Deelnames module nodes include type marker
<!-- @e2e exclude covered by tests/Unit/Service/ViewGebruikLoaderDeelnamesTest.php::testTheDeelnamesQueryBypassesRbacAndMultitenancyForTheActiveOrganisation (phpunit) — the loader builds every deelnames row and the test asserts _type deelnames, _sourceOrganization with the owner's name and _sourceOrganizationId with its id; ViewEnricherUsageFlagsTest::testOwnedAndSharedGebruikAreBothIncludedAndTheSharedAreMarkedDeelnames asserts the enricher keeps the marker on the view nodes -->
- GIVEN a view is requested with `include_deelnames_gebruik=true`
- WHEN deelnames gebruiksobjecten match referentiecomponenten on this view
- THEN each deelnames module node MUST have `_type: "deelnames"`
- AND each MUST have `_sourceOrganization` with the owning organization's name
- AND each MUST have `_sourceOrganizationId` with the owning organization's UUID

#### Scenario: Response includes metadata about enrichment
<!-- @e2e exclude covered by tests/Unit/Service/ViewResponseMetaTest.php::testTheEnrichmentBlockDescribesWhatWasAddedAndForWhom (phpunit) and tests/Unit/Service/ViewServiceReadGoldenTest.php::testGetViewResponses (phpunit) — the metadata is computed server-side from the enriched view; the first asserts modules_count, deelnames_count, organization and timestamp, the second that an enriched getView answer carries them for the active organisation. deelnames_count counts the shared gebruik entries put on the nodes, since deelnames ride on existing nodes rather than adding new ones -->
- GIVEN a view is requested with enrichment parameters
- WHEN the response is generated
- THEN the response MUST include a `_enrichment` metadata object containing:
  - `modules_count`: number of module overlay nodes added
  - `deelnames_count`: number of deelnames overlay nodes added
  - `organization`: the active organization's name and UUID
  - `timestamp`: ISO 8601 timestamp of when the enrichment was computed

### Requirement: Enrichment API MUST support organization context
The enrichment API MUST know which organization to enrich for, either from the active organization setting or from a query parameter.

#### Scenario: Active organization is used by default
- GIVEN the stackiq app has an active organization configured
- WHEN `GET /stackiq/api/views/{viewId}?include_modules=true` is called without an `organization` parameter
- THEN the enrichment MUST use the active organization's UUID
- AND module mappings MUST be fetched for that organization
- not yet implemented: the controller reads no organization parameter; ConductionNL/stackiq#3215 builds it with its test
@e2e exclude not built yet: the behaviour is missing from the code, so no test can pass; ConductionNL/stackiq#3215 builds it with its test, which replaces this marker

#### Scenario: Organization parameter overrides active organization
<!-- @e2e exclude covered by tests/Unit/Controller/ViewControllerEnrichmentApiTest.php::testTheOrganizationParameterOverridesTheActiveOrganisation (phpunit) and tests/Unit/Service/ViewOpenRegisterAccessTest.php::testUseOrganisationOverridesTheActiveOneOnlyWithAccess (phpunit) — the controller hands the parameter to ViewOpenRegisterAccess::useOrganisation, which every enrichment reads through currentOrganisation() for the rest of the request -->
- GIVEN `GET /stackiq/api/views/{viewId}?include_modules=true&organization={uuid}` is called
- WHEN the `organization` parameter is provided
- THEN the enrichment MUST use the specified organization UUID
- AND the active organization setting MUST be ignored for this request
- AND the organization MUST be one the current user has access to; any other answers 403 without the view

#### Scenario: No organization available returns base view only
<!-- @e2e exclude covered by tests/Unit/Controller/ViewControllerEnrichmentApiTest.php::testNoOrganisationAnswersTheBaseViewWithAWarningHeader (phpunit) — the enrichment options are dropped before the service is called and the header is set on the response -->
- GIVEN no active organization is configured AND no `organization` parameter is provided
- WHEN `GET /stackiq/api/views/{viewId}?include_modules=true` is called
- THEN the response MUST return the base GEMMA view without any module enrichment
- AND a warning header `X-Enrichment-Warning: no-organization` MUST be included

### Requirement: Endpoint constants MUST be updated
The frontend endpoint configuration MUST point to the stackiq enrichment API.

#### Scenario: GEMMA VIEW endpoint is configured

<!-- @e2e exclude covered by tests/vitest/viewEndpoints.spec.js::'one view is read from the stackiq views endpoint by its id' (vitest) — the app has no endpoint constants file; the store builds the two URLs, and the test asserts the list and one view resolve to /apps/stackiq/api/views and /apps/stackiq/api/views/{id} -->
- GIVEN the frontend endpoints constants file
- WHEN the GEMMA.VIEW endpoint is resolved
- THEN it MUST resolve to `/stackiq/api/views/{id}`
- AND the GEMMA.VIEWS endpoint MUST resolve to `/stackiq/api/views`

#### Scenario: Old OpenRegister view endpoint is removed

<!-- @e2e exclude covered by tests/vitest/viewEndpoints.spec.js::'no source file reads a view from the OpenRegister object endpoint' (vitest) — the test fails when any file under src/ names the OpenRegister view object URL -->
- GIVEN the frontend endpoint constants
- WHEN searching for view-related endpoint definitions
- THEN no endpoint MUST reference `/openregister/api/objects/vng-gemma/view/`
- AND all view-related fetches MUST use the stackiq enrichment API

#### Scenario: Endpoint supports query string parameters

<!-- @e2e exclude covered by tests/vitest/viewEndpoints.spec.js::'the filters ride along as query parameters, not in the path' (vitest) and tests/Unit/Controller/ViewControllerEnrichmentApiTest.php::testBooleanQueryParametersAcceptTrueOneAndYes (phpunit) — the first sends the filters as parameters, the second asserts the controller reads true, 1 and yes as on and anything else as off -->
- GIVEN the enrichment API endpoint
- WHEN the frontend appends filter parameters
- THEN the URL MUST support query parameters like `?include_modules=true&include_gebruik=true&include_deelnames_gebruik=true`
- AND the backend MUST parse all boolean query parameters correctly (accepting `true`, `1`, `yes`)

### Requirement: Enrichment API MUST support caching
The enrichment API MUST implement caching to avoid recomputing enrichment for unchanged data.

#### Scenario: Repeated request returns cached response
<!-- @e2e exclude covered by tests/Unit/Service/ViewEnrichmentCacheTest.php::testARepeatedEnrichedRequestIsServedFromTheCache (phpunit) — ViewEnrichmentCache keys enriched answers on view, user, organisation and the four flags, kept 300 s; the user is in the key because views and gebruik are read with OpenRegister RBAC on -->
- GIVEN a view was fetched with the same parameters 30 seconds ago
- AND no relevant data has changed
- WHEN the same request is made again
- THEN the response MUST be served from cache
- AND the response time MUST be significantly faster than the first request

#### Scenario: Cache is invalidated when module mappings change
<!-- @e2e exclude covered by tests/Unit/EventListener/FacetCacheInvalidationListenerTest.php::testAnUpdateInTheVoorzieningenRegisterClearsTheFacetCache (phpunit) — any change in the voorzieningen register (where gebruik and module mappings live) clears the whole enriched-view cache, a superset of organisation A's entries -->
- GIVEN a cached enriched view for organization A
- WHEN a module mapping is added or removed for organization A
- THEN the cache for all views of organization A MUST be invalidated
- AND the next request MUST recompute the enrichment

#### Scenario: Cache key includes all relevant parameters
<!-- @e2e exclude covered by tests/Unit/Service/ViewEnrichmentCacheTest.php::testTheKeyHoldsViewFlagsOrganisationAndUser (phpunit) — ViewEnrichmentCache keys enriched answers on view, user, organisation and the four flags, kept 300 s; the user is in the key because views and gebruik are read with OpenRegister RBAC on -->
- GIVEN enrichment requests with different parameter combinations
- WHEN caching responses
- THEN the cache key MUST include: viewId, organization UUID, include_modules, include_gebruik, include_deelnames_gebruik, include_products
- AND different parameter combinations MUST NOT share cache entries

#### Scenario: Cache respects TTL
<!-- @e2e exclude covered by tests/Unit/Service/ViewEnrichmentCacheTest.php::testARepeatedEnrichedRequestIsServedFromTheCache (phpunit) — ViewEnrichmentCache keys enriched answers on view, user, organisation and the four flags, kept 300 s; the user is in the key because views and gebruik are read with OpenRegister RBAC on -->
- GIVEN a cached enriched view
- WHEN the cache TTL (default 5 minutes) expires
- THEN the next request MUST recompute the enrichment
- AND the stale cache entry MUST be replaced

### Requirement: Enrichment API MUST return view relationships
The enrichment API MUST include both base GEMMA relationships and any enrichment-specific relationships (e.g., specialization relationships between modules and referentiecomponenten).

#### Scenario: Base relationships are included unchanged
@e2e exclude covered in part by tests/Unit/Service/ViewServiceTransformCoverageTest.php (phpunit): the view's relationships keep their fields and gain `identifier`, `properties` and `bendpoints`; so 'identical to the raw OpenRegister response' does not hold as written, and no test builds a view with 50 relationships and counts them
- GIVEN a view with 50 base GEMMA relationships
- WHEN the enrichment API returns the view
- THEN all 50 relationships MUST be present in the `viewRelationships` array
- AND their structure MUST be identical to the raw OpenRegister response

#### Scenario: Module enrichment adds specialization relationships
- GIVEN 5 modules mapped to referentiecomponenten on a view
- WHEN the enrichment API returns the view with `include_modules=true`
- THEN the `viewRelationships` array MUST contain 5 additional specialization relationships
- AND each relationship MUST link a module viewNode to its parent referentiecomponent viewNode
@e2e exclude not built yet: ViewModuleExpander adds module nodes only and no relationship; ConductionNL/stackiq#3365 builds it with its test, which replaces this marker

#### Scenario: No enrichment returns only base relationships
@e2e exclude covered by tests/Unit/Service/ViewEnricherUsageFlagsTest.php::testWithNeitherFlagNoUsageIsQueriedAndTheBaseViewComesBack (phpunit): with no enrichment option `enrichView` returns the view exactly as given, so nothing is added to it, relationships included
- GIVEN a view requested without enrichment parameters
- WHEN the enrichment API returns the view
- THEN the `viewRelationships` array MUST contain only base GEMMA relationships
- AND no synthetic relationships MUST be added

### Requirement: Enrichment API MUST handle concurrent requests
The enrichment API MUST handle multiple simultaneous requests without data corruption or excessive resource usage.

#### Scenario: Five users request the same view simultaneously
- GIVEN 5 users request the same view with the same enrichment parameters at the same time
- WHEN all requests are processed
- THEN all 5 responses MUST be identical
- AND the backend MUST NOT execute 5 separate enrichment computations (cache should serve 4 of 5)
- not yet implemented: the view services keep no response cache and send no `_meta` block; ConductionNL/stackiq#3213 builds it with its test
@e2e exclude not built yet: the behaviour is missing from the code, so no test can pass; ConductionNL/stackiq#3213 builds it with its test, which replaces this marker

#### Scenario: Different organizations request the same view
@e2e exclude covered in part by tests/Unit/Service/ViewServiceEnrichmentDataGoldenTest.php::testModulesQueryEachConfiguredSchemaAndFilterRows (phpunit): the module data of one active organisation holds its own rows and the unowned ones, and drops another organisation's; the two users requesting concurrently and the responses not mixing are not tested, and the `organization` parameter is not built yet (ConductionNL/stackiq#3215)
- GIVEN user A (organization Zeist) and user B (organization Utrecht) request the same view
- WHEN both requests are processed concurrently
- THEN user A's response MUST contain Zeist's module mappings
- AND user B's response MUST contain Utrecht's module mappings
- AND the responses MUST NOT be mixed

### Requirement: Enrichment API response MUST include pagination metadata for large views
For views with many nodes, the API MUST include metadata to help the frontend manage rendering.

#### Scenario: Large view includes node count metadata
<!-- @e2e exclude covered by tests/Unit/Service/ViewResponseMetaTest.php::testALargeViewCountsItsBaseAndOverlayNodes (phpunit) — a browser cannot seed 700 nodes cheaply; the unit test builds 500 stored and 200 module overlay nodes and asserts totalNodes 700, baseNodes 500 and overlayNodes 200 -->
- GIVEN a view with 500 base nodes and 200 module overlay nodes
- WHEN the enrichment API returns the view
- THEN the response MUST include `_meta.totalNodes` with value 700
- AND `_meta.baseNodes` with value 500
- AND `_meta.overlayNodes` with value 200

#### Scenario: View response includes timing metadata
<!-- @e2e exclude covered by tests/Unit/Service/ViewResponseMetaTest.php::testTheProcessingTimeIsReportedInMilliseconds (phpunit) and tests/Unit/Service/ViewServiceReadGoldenTest.php::testGetViewResponses (phpunit) — the time is measured around the transform and enrichment in ViewService; the tests assert _meta.processingTimeMs is an integer number of milliseconds and never negative -->
- GIVEN an enrichment request
- WHEN the response is generated
- THEN `_meta.processingTimeMs` MUST indicate the server-side processing time in milliseconds
- AND this value MUST help frontend developers identify slow enrichments

### Requirement: Enrichment API MUST validate input parameters
The API MUST validate all input parameters and return clear error messages for invalid input.

#### Scenario: A view id that names no imported view
<!-- @e2e exclude covered by tests/Unit/Controller/ViewControllerEnrichmentApiTest.php::testAViewThatDoesNotExistAnswers404WithAnErrorMessage (phpunit) — the id is not checked against a UUID pattern: GEMMA view identifiers come from the imported AMEF model (`id-...`), not all of them UUIDs -->
- GIVEN `GET /stackiq/api/views/not-a-view?include_modules=true`
- WHEN no imported view has that id
- THEN the response MUST have status 404
- AND the error message MUST say the view was not found
- AND the id MUST NOT be rejected for its format, because imported GEMMA view ids are AMEF identifiers and not all UUIDs

#### Scenario: Invalid organization UUID
<!-- @e2e exclude covered by tests/Unit/Controller/ViewControllerEnrichmentApiTest.php::testAnInvalidOrganizationUuidAnswers400 (phpunit) — validated in the controller before any view is read -->
- GIVEN `GET /stackiq/api/views/{viewId}?organization=invalid`
- WHEN the request is processed
- THEN the response MUST have status 400
- AND the error message MUST indicate the organization UUID is invalid

#### Scenario: Unknown query parameter is ignored

<!-- @e2e exclude covered by tests/Unit/Controller/ViewControllerEnrichmentApiTest.php::testAnUnknownQueryParameterIsIgnored (phpunit) — the controller reads only the four known enrichment parameters; the unit test sends an unknown one next to include_modules and asserts the service receives only the known option -->

- GIVEN `GET /stackiq/api/views/{viewId}?include_modules=true&unknown_param=true`
- WHEN the request is processed
- THEN the `unknown_param` MUST be silently ignored
- AND the response MUST be generated normally with module enrichment

### Requirement: Product filter enrichment MUST return real product data
When `include_products=true` is set on a view fetch, the response's per-node `products` field MUST reflect actual product entities linked to that node's ArchiMate model element — not an always-empty placeholder.
`ViewService::getProductsData()` MUST query the organisation-scoped product data via OpenRegister's `ObjectService` (ADR-022), and `ViewService::getNodeProducts()` MUST match that data against the node's linkage field before returning it.

#### Scenario: Product filter is enabled and linked products exist

<!-- @e2e exclude covered by tests/Unit/Service/ViewServiceTest.php::testGetNodeProductsMatchesLinkedProductAndExcludesOthers (phpunit) and ::testGetProductsDataReturnsOrganisationScopedProducts: the organisation-scoped products are read and only the ones linked to the node come back; linked entities need a seeded product register that a browser session cannot set up -->

- GIVEN a view whose model contains a node with one or more linked product
  entities
- AND the user enables the "Product" filter toggle
- WHEN `GET /stackiq/api/views/{viewId}?include_products=true` is
  called
- THEN the response MUST include `products` on that node
- AND `products` MUST contain the actual linked product entities (not an
  empty array)

#### Scenario: Product filter is enabled and no products are linked

<!-- @e2e exclude covered by tests/Unit/Service/ViewServiceTest.php::testGetNodeProductsReturnsEmptyWhenNoProductLinkedToNode (phpunit): a node with no linked product gets an empty array -->

- GIVEN a view whose model contains a node with no linked product entities
- AND the user enables the "Product" filter toggle
- WHEN the view is fetched with `include_products=true`
- THEN the response MUST include `products` on that node as an empty array

#### Scenario: Product filter is enabled but no product schema is configured

<!-- @e2e exclude covered by tests/Unit/Controller/ViewControllerProductsEnrichmentTest.php::testUnconfiguredDienstSchemaAnswersEmptyProducts (phpunit) — an unconfigured dienst schema cannot be set up from a browser session on a seeded install; the test runs the real controller and view service with the schema unset and asserts the 200, empty products on every node and the logged warning -->

- GIVEN the instance has no product-equivalent register/schema configured
- WHEN the view is fetched with `include_products=true`
- THEN the response MUST still succeed (200)
- AND every node's `products` MUST be an empty array
- AND the condition MUST be logged, not thrown, as a graceful degradation

### Requirement: The views API lists the imported GEMMA views and returns each as imported (REQ-CLR-021)

`GET /api/views` SHALL list the imported GEMMA views with their id and name to any signed-in user. `GET /api/views/{viewId}` without enrichment parameters SHALL return that view's nodes and relationships as imported.

#### Scenario: A client reads the GEMMA architecture through the API
@e2e exclude JSON API without a page; covered by tests/Unit/Controller/ViewControllerTest.php

- **GIVEN** the GEMMA model is imported
- **WHEN** a signed-in client requests `GET /api/views`
- **THEN** the response lists the imported views with their id and name
- **AND** `GET /api/views/{viewId}` returns that view's nodes and relationships as imported
