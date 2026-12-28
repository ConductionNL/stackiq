## MODIFIED Requirements

### Requirement: Stackiq MUST consume `RegisterResolverService` for register / schema resolution

#### Scenario: ModuleComplianceService uses resolver
- GIVEN `ModuleComplianceService` checks compliance for the `modules` register
- WHEN it resolves register / schema IDs
- THEN it MUST ask the settings service, which reaches `RegisterResolverService` through `CatalogueLocator`
- AND the settings service MUST fall back to the legacy `IAppConfig` value only when the resolver has no answer

#### Scenario: Sync services use resolver
- GIVEN `GebruikSyncService` and `OrganizationSyncService` run their cron jobs
- WHEN each resolves its target register / schema
- THEN both MUST ask the settings service, which reaches `RegisterResolverService` through `CatalogueLocator`
- AND non-register tunables MUST remain on `IAppConfig`

## REMOVED Requirements

### Scenario: Sync service stamps source language
Removed: `GebruikSyncService` writes no translated content; the sync half is left to a separate build story.

## MODIFIED Scenarios

#### Scenario: Pre-release fallback
- GIVEN a caller of `orClient.js` passes no organisation
- WHEN it builds the write headers
- THEN `X-OpenRegister-Organisation` MUST NOT be stamped
- AND views MUST behave as single-tenant
