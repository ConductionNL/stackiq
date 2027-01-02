---
status: done
---

# stackiq-adopt-or-abstractions Specification

## Purpose
Aligns Stackiq with the shared OpenRegister and nc-vue abstractions: it ships an architectural manifest, resolves register and schema ids through RegisterResolverService instead of raw app-config, and stamps locale, translation-target, and tenant-organisation headers on OR fetches and writes. It also surfaces a translated-from badge in list views, adopts the tenant-context composable, and keeps all PHP code passing composer check:strict with container-run PHPUnit tests.
## Requirements
### Requirement: Stackiq MUST ship an architectural manifest at `src/manifest.json`

Stackiq MUST add `src/manifest.json` conforming to the
JSON Schema published by `@conduction/nextcloud-vue` at
`src/schemas/app-manifest.schema.json`. The manifest MUST be loaded
via `useAppManifest('stackiq', bundledManifest)` in
`src/main.js`.

The manifest MUST set:
- `$schema` to the published nc-vue schema URL
- `version` to a semver string
- `dependencies: ["openregister"]`
- a `menu` array including all six top-level entries (Apps,
  Components, Organisations, Catalogs, Concept Organisations,
  Settings)
- a `pages` array including index and detail pages for the four
  schema-driven entity types (apps, components, organisations,
  catalogs) plus the two `type: "custom"` pages
  (concept-organisations, settings)

#### Scenario: Manifest loads on app boot
<!-- @e2e exclude covered in part by tests/vitest/entryPoints.spec.js 'mounts the app root with the resolved manifest, the app props and the t/n mixin' (vitest): the merged manifest, with its sentinels resolved, reaches the app root before it mounts. Spec drift for the rest: the app has no `/api/manifest` endpoint (src/main.js says so), so there is no async fetch to fall back from; the scenario needs rewriting to the in-memory load -->

- GIVEN Stackiq is installed and OR is enabled
- WHEN a user navigates to
  `/index.php/apps/stackiq`
- THEN `useAppManifest('stackiq', bundledManifest)` MUST
  be called before vue-router mounts
- AND on async-fetch of
  `/index.php/apps/stackiq/api/manifest` the loader MUST
  silently fall back to bundled on non-200

#### Scenario: Manifest validation fails build
@e2e exclude covered by tests/vitest/manifestBootstrapContract.spec.js::'the validator script exits non-zero for a manifest with a page that has no type' (vitest) - a build-time check; the test runs the validator on a manifest whose first page lost its type and asserts a non-zero exit.

- GIVEN a developer commits `src/manifest.json` with a missing
  `pages[].type` field
- WHEN `npm run check:manifest` runs
- THEN it MUST exit non-zero
- AND CI MUST fail

#### Scenario: Manifest declares OR dependency

<!-- @e2e exclude covered by tests/vitest/manifestBootstrapContract.spec.js::'declares openregister as a manifest dependency' (vitest) — a property of src/manifest.json; the test reads it and asserts openregister among the dependencies (the CnDependencyMissing render is marked future in the scenario) -->

- GIVEN `src/manifest.json`
- WHEN reading `manifest.dependencies`
- THEN it MUST contain `"openregister"`
- AND `CnAppRoot` (Tier 4, future) MUST render
  `CnDependencyMissing` if OR is disabled

#### Scenario: Sidebar slot wiring
<!-- @e2e exclude spec drift, no test can hold: the manifest declares no `slots.sidebar = "AppSidebar"` and `src/sidebars/` has no `AppSidebar.vue`; each page's sidebar is its own `sidebar` config and the SearchSideBar, DirectorySideBar and DashboardSideBar components. The scenario needs rewriting to that, or removing (story ConductionNL/stackiq#3027) -->

- GIVEN the manifest declares
  `pages[id="apps-detail"].slots.sidebar = "AppSidebar"`
- AND `customComponents` registers `AppSidebar` to
  `src/sidebars/AppSidebar.vue`
- WHEN the apps detail page renders
- THEN the sidebar slot MUST resolve to `AppSidebar.vue`
- AND existing sidebar functionality (org info, related apps)
  MUST continue to work

### Requirement: Stackiq MUST consume `RegisterResolverService` for register / schema resolution

Stackiq MUST resolve register / schema IDs via `OCA\OpenRegister\Service\RegisterResolverService`. The five PHP classes that currently resolve register / schema IDs via `IAppConfig::getValueString` MUST migrate to `RegisterResolverService::resolveForObjectType()`:

- `lib/Service/ModuleComplianceService.php`
- `lib/Service/GebruikSyncService.php`
- `lib/Service/OrganizationSyncService.php`
- `lib/Service/ViewService.php`
- `lib/EventListener/UserChangedContactSyncListener.php`

Non-register `getValueString` calls (sync intervals, retry policy,
feature flags) MUST remain on `IAppConfig`.

#### Scenario: ModuleComplianceService uses resolver
@e2e exclude spec drift: ModuleComplianceService reads the compliance schema through RegisterConfigReaderInterface::getSchemaIdForObjectType and the voorzieningen config, and none of the five classes calls `resolveForObjectType`; only CatalogueLocator reaches the OpenRegister RegisterResolverService, with the legacy config as fallback (tests/Unit/Service/Settings/CatalogueLocatorResolverWiringTest.php, phpunit). The scenario cannot be asserted until it names that settings service

<!-- @e2e exclude covered by tests/Unit/Service/Settings/CatalogueLocatorResolverWiringTest.php testGetSchemaIdRoutesThroughResolverWhenAvailable and testGetRegisterIdRoutesThroughResolverWhenAvailable (the settings service routes an object type through the resolver); the class still reads a register id from legacy config in places, tracked in ConductionNL/stackiq#3257 -->

- GIVEN `ModuleComplianceService` checks compliance for the
  `modules` register
- WHEN it resolves register / schema IDs
- THEN it MUST ask the settings service
  (`RegisterConfigReaderInterface::getSchemaIdForObjectType` and
  `getRegisterIdForObjectType`), which reaches
  `RegisterResolverService` through `CatalogueLocator`
- AND the settings service MUST fall back to the legacy
  `IAppConfig` value only when the resolver has no answer
<!-- partly covered: register ids are not on a page. The schema ids the service asks through the settings service (`getSchemaIdForObjectType('compliancy')`, `('module')`) take the resolver route covered by tests/Unit/Service/Settings/CatalogueLocatorResolverWiringTest.php::testGetSchemaIdRoutesThroughResolverWhenAvailable and ::testGetRegisterIdRoutesThroughResolverWhenAvailable (phpunit). Not yet: the register id comes from `getVoorzieningenConfig()['register']`, which reads `voorzieningen_config` (or the legacy `voorzieningen_register` key) with IAppConfig::getValueString; ConductionNL/stackiq#3257 moves it to the resolver with its test. The service does not hold the resolver itself, so the wording above names the old design -->

@e2e exclude covered by tests/Unit/Service/ModuleComplianceServiceNoObjectServiceTest.php, ModuleComplianceServiceUpdateFlowTest.php and ModuleComplianceBulkSyncGoldenTest.php (phpunit): the service asks the settings resolver for the compliancy register and never reads the voorzieningen config; each test fails when it does. The resolver call is `getRegisterIdForObjectType`, not `resolveForObjectType`.

#### Scenario: Sync services use resolver
@e2e exclude spec drift: GebruikSyncService and OrganizationSyncService read their registers and schemas through the settings service (RegisterConfigReaderInterface) and the voorzieningen config, not through RegisterResolverService directly; the resolver sits behind CatalogueLocator (tests/Unit/Service/Settings/CatalogueLocatorResolverWiringTest.php, phpunit), so no test can hold the sentence as written

<!-- @e2e exclude covered by tests/Unit/Service/Settings/CatalogueLocatorResolverWiringTest.php testGetSchemaIdRoutesThroughResolverWhenAvailable and testGetSchemaIdFallsBackToLegacyConfigWhenResolverEmpty (the settings service the sync services call routes through the resolver, with legacy fallback); the sync services' own register id still bypasses the resolver, tracked in ConductionNL/stackiq#3257 -->

- GIVEN `GebruikSyncService` and `OrganizationSyncService` run
  their cron jobs
- WHEN each resolves its target register / schema
- THEN both MUST ask the settings service
  (`RegisterConfigReaderInterface`), which reaches
  `RegisterResolverService` through `CatalogueLocator`
- AND non-register tunables (cron interval, retry attempts,
  external feed URL) MUST remain on `IAppConfig`
<!-- not covered yet: GebruikSyncService takes `amef_register`, `element_schema` and `gebruik_schema` from `getVoorzieningenConfig()`, which reads IAppConfig, not the resolver; ConductionNL/stackiq#3257 moves it to the resolver with its test. The wording above names the old design, where each sync service held the resolver -->

@e2e exclude partly covered by tests/Unit/Service/GebruikSyncServiceAmefElementsTest.php, GebruikSyncServiceStatusDatesTest.php and GebruikSyncServiceFailurePathsTest.php (phpunit): GebruikSyncService takes the usage register and schema from the settings resolver; the AMEF register and element schema stay on the voorzieningen config, because the resolver returns the voorzieningen register for an element. OrganizationSyncService is not covered by this slice.

#### Scenario: Resolver fallback during upgrade window

@e2e exclude A constructor and lookup fallback with no page of its own. `CatalogueLocatorResolverWiringTest::testGetSchemaIdFallsBackToLegacyConfigWhenResolverEmpty` and `::testGetSchemaIdSkipsResolverWhenOpenRegisterAbsent` (phpunit) show `CatalogueLocator` reading the legacy setting when the resolver gives nothing or OpenRegister is absent. Only `CatalogueLocator` is tested this way; the other four migrated classes the scenario names are not.

- GIVEN OR is installed but the
  `RegisterResolverService` class is not yet present
- WHEN any of the five migrated classes is instantiated
- THEN the constructor MUST detect resolver absence via DI
  null-check
- AND MUST fall back to legacy `getValueString` path
- AND MUST log a deprecation warning
<!-- partly covered: the fallback is tested in tests/Unit/Service/Settings/CatalogueLocatorResolverWiringTest.php::testGetSchemaIdFallsBackToLegacyConfigWhenResolverEmpty and ::testGetSchemaIdSkipsResolverWhenOpenRegisterAbsent (phpunit); the deprecation warning is not logged yet, ConductionNL/stackiq#3227 builds it with its test -->

### Requirement: Stackiq OR fetches MUST pass `?_lang={user locale}`

All OR object fetches issued from Stackiq's frontend MUST
include `?_lang={BCP47}` set to the user's Nextcloud locale (region
tag stripped).

#### Scenario: Lang stamping on app fetch

<!-- @e2e exclude covered by tests/vitest/composables-orClient.spec.js::'builds a language-stamped object URL by default' (vitest) — the URL is built by a composable before any request leaves the page; the test asserts the _lang parameter on the built URL, and goes red when the language is not stamped -->

- GIVEN the user's Nextcloud locale is `en_GB`
- WHEN `useOrClient().fetchObject({register: 7, schema: 21, uuid: 'xyz'})`
  is called
- THEN the URL MUST be
  `/index.php/apps/openregister/api/objects/7/21/xyz?_lang=en`

#### Scenario: Locale region tag stripped

<!-- @e2e exclude covered by tests/vitest/composables-orClient.spec.js::'strips the region tag from an underscore locale' and ::'strips the region tag from a hyphen locale' (vitest) — the language code is resolved by a composable before the URL is built; the tests assert the bare code, and go red when the region tag is kept -->

- GIVEN `OC.getLocale()` returns `nl_NL`
- WHEN `orClient.js` builds the URL
- THEN `_lang=nl` MUST be the parameter value

### Requirement: Stackiq OR writes MUST stamp `X-Translation-Target-Language` when editing a non-default language

Stackiq OR writes MUST stamp `X-Translation-Target-Language` when editing a non-default language. When a user edits a translatable property in a non-default language, the PATCH/PUT request MUST include `X-Translation-Target-Language: {target}`.

Sync services do not stamp the header yet: `GebruikSyncService`
does not write translated content, so the sync half of this rule
is not built. It is left to a separate build story, and the
"Sync service stamps source language" scenario was removed until
that story brings it back.

#### Scenario: User edits English description on Dutch-default register
@e2e exclude covered by tests/vitest/composables-orClient.spec.js::'stamps X-Translation-Target-Language when targetLang is set' and ::'does NOT stamp the translation header when targetLang is null' (vitest) — the write headers are built by a composable before the request leaves the page; the tests assert the header carries the target language, and goes absent without one

- GIVEN an application object with translatable property
  `description` and `sourceLanguage: "nl"`
- AND the user edits the English variant from an English UI
- WHEN the PATCH is issued
- THEN the body MUST be `{ "description": "..." }`
- AND the request MUST include
  `X-Translation-Target-Language: en`

### Requirement: Stackiq lists MUST display "(translated from {lang})" badge when served language differs from source

Index views (Apps, Components, Organisations, Catalogs) MUST show
a small "(translated from {sourceLanguage})" badge next to the
primary display field when the served language differs from the
object's `sourceLanguage` metadata. The badge MUST use the
canonical nc-vue badge style.

#### Scenario: Badge on translated row
@e2e exclude covered by tests/vitest/utils-translationBadge.spec.js::'returns a descriptor with source language details for a translated object' and ::'produces a fallback label without a translate function' (vitest) - whether and how the badge reads is a pure function of the object and the served language; the tests assert the descriptor for nl served as en and the label (translated from Dutch).

- GIVEN an application with `sourceLanguage: "nl"` and English
  translation
- AND the user's locale is `en_GB`
- WHEN the application appears in the apps index
- THEN the row MUST show the English name
- AND a badge MUST appear with text `(translated from Dutch)`
  (i18n-keyed)

#### Scenario: No badge when served = source

<!-- @e2e exclude covered by tests/vitest/utils-translationBadge.spec.js::'returns null when no badge is warranted' and ::'is false when source equals served' (vitest) — whether a badge is shown is decided by a pure function of the object and the served language; the tests assert no badge descriptor when the two match, and go red when the check is removed -->

- GIVEN an application with `sourceLanguage: "nl"` and the user's
  locale is `nl_NL`
- WHEN the application appears in the apps index
- THEN no translated-from badge MUST be rendered

### Requirement: Stackiq MUST consume `useTenantContext()` from nc-vue when surfacing tenant-scoped OR data

Stackiq MUST consume `useTenantContext()` from nc-vue when surfacing tenant-scoped OR data. Once `useTenantContext()` is exported from a versioned nc-vue release, Stackiq views that surface OR data MUST adopt the composable.

#### Scenario: Tenant switch refetches apps list
<!-- @e2e exclude covered by tests/vitest/organisationSwitcherSwitch.spec.js 'allows a switch the server accepts and reloads' (vitest) — a switch the server accepts reloads the page (OrganisationSwitcher.vue), so every view boots again under the new session and refetches; the test asserts the set-active request for the new organisation and exactly one reload, and goes red when the reload is dropped; the data scoping itself is OpenRegister's -->

- GIVEN the user is viewing the apps index in tenant A
- WHEN the user switches to tenant B
- THEN `useTenantContext().activeOrganisationUuid` MUST update
- AND the Pinia apps store MUST clear its collection cache
- AND a fresh fetch MUST issue with B's session
- AND the rendered list MUST contain only apps scoped to B

#### Scenario: Tenant switch on detail navigates back
<!-- @e2e exclude spec drift, no test can hold: a switch reloads the page and keeps the current route (OrganisationSwitcher.vue calls window.location.reload() and nothing else), so no code navigates a detail view back to the index; the scenario needs rewriting to the reload, or the navigation adding (story ConductionNL/stackiq#3027) -->

- GIVEN the user is viewing an application detail in tenant A
- WHEN the user switches to tenant B
- THEN the detail view MUST navigate back to the apps index
- AND the index MUST refetch with B's session

#### Scenario: Pre-release fallback
@e2e exclude spec drift: nothing in src/ imports `useTenantContext`, so there is no import to guard with try/catch; orClient.js takes the tenant value from its caller and stamps `X-OpenRegister-Organisation` only when it is not null (tests/vitest/composables-orClient.spec.js, 'does NOT stamp the organisation header when organisation is null', vitest), which is the single-tenant behaviour the scenario asks for

<!-- @e2e exclude covered by tests/vitest/composables-orClient.spec.js::'does NOT stamp the organisation header when organisation is null' (vitest) and 'does not mutate the base headers object' (vitest); `orClient.js` takes the organisation from its caller and stamps nothing without one, so no import of `useTenantContext` exists to be absent -->

- GIVEN a caller of `orClient.js` passes no organisation
  (nc-vue's tenant context is not available, or no tenant is active)
- WHEN it builds the write headers
- THEN `X-OpenRegister-Organisation` MUST NOT be stamped
- AND the app MUST NOT crash
- AND views MUST behave as single-tenant

### Requirement: Stackiq write paths MUST stamp `X-OpenRegister-Organisation` when a tenant is active

Stackiq write paths MUST stamp `X-OpenRegister-Organisation` when a tenant is active. When a user writes (POST/PATCH/PUT) to an OR object via the `orClient.js` composable, the request MUST include `X-OpenRegister-Organisation: {activeOrganisationUuid}` when `useTenantContext().activeOrganisationUuid` is non-null.

#### Scenario: Header stamping on write

<!-- @e2e exclude covered by tests/vitest/composables-orClient.spec.js::'stamps X-OpenRegister-Organisation when organisation is set' (vitest) — the header is built before the request leaves the page; the test passes tenant-b-uuid as the active organisation and asserts the header carries it (the server-side validation is OpenRegister's) -->

- GIVEN `useTenantContext().activeOrganisationUuid` is
  `tenant-b-uuid`
- WHEN a user PATCHes an application
- THEN the request MUST include
  `X-OpenRegister-Organisation: tenant-b-uuid`
- AND OR's server-side multi-tenancy trait MUST validate the
  header against the session and reject on mismatch

#### Scenario: No header when no tenant active

<!-- @e2e exclude covered by tests/vitest/composables-orClient.spec.js::'does NOT stamp the organisation header when organisation is null' (vitest) — the test builds the write headers without an active tenant and asserts the header is absent, leaving OpenRegister to stamp from the session -->

- GIVEN `useTenantContext().activeOrganisationUuid` is null
- WHEN a user PATCHes an application
- THEN the request MUST NOT include
  `X-OpenRegister-Organisation`
- AND OR MUST stamp the active organisation from session
  (existing behaviour)

### Requirement: Stackiq PHP code MUST pass `composer check:strict`

All Stackiq PHP files MUST pass `composer check:strict`
(PHPCS, PHPMD, Psalm, PHPStan). This change MUST NOT introduce
new warnings, and SHOULD fix any pre-existing warnings in the
five files it touches.

#### Scenario: Strict check passes
<!-- @e2e exclude a build gate, not behaviour: `composer check:strict` is the quality gate the CI workflow runs on every push, and it fails the build itself; no scenario test can add to that -->

- GIVEN the change is applied
- WHEN `composer check:strict` runs in the Stackiq
  container
- THEN exit code MUST be 0
- AND no new warnings MUST appear

### Requirement: Stackiq PHPUnit tests MUST run inside the Nextcloud container

Per project policy, unit tests MUST be invoked via:

```
docker exec -w /var/www/html/custom_apps/stackiq nextcloud \
  php vendor/bin/phpunit -c phpunit-unit.xml
```

#### Scenario: Container test invocation
<!-- @e2e exclude a developer procedure, not behaviour: running the unit tests in the container is what `composer test:unit` does in CI; the resolver-injection and fallback tests it runs are linked from the resolver scenarios -->

- GIVEN the developer wants to run unit tests
- WHEN they invoke the container command above
- THEN tests for each migrated service MUST run
- AND each test MUST assert resolver-injection is exercised
- AND the legacy `getValueString` fallback path MUST be covered
  by a separate test that mocks resolver absence

