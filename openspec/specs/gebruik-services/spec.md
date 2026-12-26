---
status: done
---

# gebruik-services Specification

## Purpose
Provides the backend service that returns usage (gebruik) records for the active voorzieningen register and gebruik schema, resolving configuration through SettingsService and querying OpenRegister with pagination. It normalises the extend options, strips internal annotations from results, and exposes a helper that returns the application UUIDs scoped to the active register.

@e2e exclude covered by tests/Unit/Service/GebruikServiceGetGebruikenTest.php::testSearchIsScopedAndAnnotationsAreRemoved and ::testExtendNormalisation (phpunit) — PHP gebruik (usage) service backend, no UI surface.

## Requirements
### Requirement: The system SHALL return paginated gebruik records for the active register/schema configuration (REQ-001)

`getGebruiken(options)` MUST resolve the voorzieningen register + gebruik schema via `SettingsService::getVoorzieningenConfig()` and apply them to the search query as `@self.register` / `@self.schema`. The `extend` and `_extend` query options MUST be normalised to a string-array `_extend` (string input is split on commas + trimmed). The service MUST delegate to `ObjectService::searchObjectsPaginated` with `_rbac: false, _multitenancy: false` and return the paginated envelope. Each result MUST be stripped of the `interneAantekening` field before being returned. If configuration is missing OR if OpenRegister is not installed, the service MUST throw an `Exception` rather than return an empty result.

#### Scenario: Configured search returns paginated envelope
@e2e exclude covered by tests/Unit/Service/GebruikServiceGetGebruikenTest.php::testSearchIsScopedAndAnnotationsAreRemoved (phpunit) - a service result with no page behind it; the service result is the scoped search with the internal note removed from every result.
- GIVEN the voorzieningen register and gebruik schema are configured
- AND OpenRegister is installed
- WHEN `getGebruiken(['limit' => 10])` is called
- THEN the call MUST delegate to `ObjectService::searchObjectsPaginated` with `query['@self'] = { register: <id>, schema: <gebruik schema> }`
- AND the returned array MUST contain `results` (each without `interneAantekening`) and pagination metadata

#### Scenario: Extend string is split into array
@e2e exclude covered by tests/Unit/Service/GebruikServiceGetGebruikenTest.php::testExtendNormalisation (phpunit) - a service result with no page behind it; the test asserts the forwarded query carries the extend list as an array and no extend key.
- GIVEN configuration is in place
- WHEN `getGebruiken(['extend' => 'modules,diensten'])` is called
- THEN the query forwarded to ObjectService MUST contain `_extend: ['modules', 'diensten']`
- AND the original `extend` key MUST be removed

#### Scenario: Missing configuration throws
@e2e exclude covered by tests/Unit/Service/GebruikServiceGetGebruikenTest.php::testMissingGebruikSchemaThrows (phpunit) - a service result with no page behind it; the test asserts the refusal and that no search runs.
- GIVEN `SettingsService::getVoorzieningenConfig()` returns an array without `register` or `gebruik_schema`
- WHEN `getGebruiken([])` is called
- THEN the call MUST throw an `Exception` whose message references the missing voorzieningen configuration

#### Scenario: OpenRegister not installed throws
@e2e exclude covered by tests/Unit/Service/GebruikServiceGetGebruikenTest.php::testMissingOpenRegisterThrows (phpunit) - a service result with no page behind it; the test asserts the refusal names the missing app.
- GIVEN OpenRegister is not in the installed-apps list
- WHEN `getGebruiken([])` is called
- THEN the call MUST throw an `Exception` whose message says "OpenRegister app is not installed"

### Requirement: The system SHALL return application UUIDs scoped to the active register (REQ-002)

`getApplicationIds(options)` MUST resolve the voorzieningen register + module (applicatie) schema via SettingsService and run a paginated search via `ObjectService::searchObjectsPaginated` with `_rbac: false, _multitenancy: false`. For each result it MUST extract the application's UUID — prefer `$object['@self']['id']`, fall back to `$object['id']`, fall back to `null`. The returned value MUST be the bare array of UUIDs (not the full paginated envelope).

#### Scenario: Each application result yields a UUID
@e2e exclude covered by tests/Unit/Service/GebruikServiceGetApplicationIdsTest.php::testEveryApplicationOfThePageYieldsItsOwnId (phpunit) - a service result with no page behind it; the test asserts one entry per result, the @self id preferred, then the plain id, then null.
- GIVEN configuration is in place and the search returns 3 ObjectEntity instances
- WHEN `getApplicationIds([])` is called
- THEN the returned array MUST have length 3
- AND each entry MUST be either the `@self.id` value of the corresponding object or its `id`

