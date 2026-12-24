---
status: done
---

# settings-admin-controller Specification

## Purpose
Exposes the REST endpoints for administering the app's configuration: paired get/update endpoints for each configuration domain (general, sync, voorzieningen, AMEF, email, ArchiMate, user-groups, cronjob) plus configuration status, auto-configuration, import, synchronisation, heartbeat, statistics, and email-template management. Each endpoint delegates to SettingsService and returns the current or updated state as JSON, with exports returned as downloadable responses and progress streamed over SSE.

<!-- @e2e exclude covered by tests/Unit/Controller/SettingsControllerGeneralEndpointsTest.php::testUpdateSyncConfigStoresTimeWindowAsString, ::testUpdateGeneralConfigStoresCatalogLocation, ::testClearCacheClearsAndReportsSuccess, ::testStatsWrapsStatistics and tests/Unit/Controller/SettingsControllerStatusContractTest.php::testStatusComposesTheConfigurationSnapshot (phpunit) — the endpoints are an HTTP contract and the settings page render is covered by fe-settings-ui; the tests assert the stored config values, the cache clear, the statistics wrapper and the status snapshot, and go red when the cache clear is dropped -->

## Requirements
### Requirement: The system SHALL expose read/write endpoints for app configuration (REQ-001)

The controller MUST expose paired get/update endpoints for each configuration domain — general, sync, voorzieningen, AMEF, email, ArchiMate, user-groups, cronjob — plus the OpenRegister object-service/configuration-service accessors, `index`/`create`/`load`, and the catalog autoconfigure flows. Each MUST delegate to SettingsService and return the current or updated config as JSON.

#### Scenario: REQ-001 case 1

<!-- @e2e exclude covered by tests/Unit/Controller/SettingsControllerGeneralEndpointsTest.php::testGetGeneralConfigReturnsCatalogLocation (phpunit) — controller endpoint with no UI surface of its own; the test ran green and returns the stored general configuration as JSON -->
- WHEN `getGeneralConfig()` is called by an admin
- THEN it MUST return the current general configuration as JSON

#### Scenario: REQ-001 case 2

<!-- @e2e exclude covered by tests/Unit/Controller/SettingsControllerConfigEndpointsGoldenTest.php::testConfigActionsForEveryCaller (phpunit) — controller endpoint with no UI surface of its own; the test ran green and pins updateVoorzieningenConfig delegating to the service and answering with its result -->
- WHEN `updateVoorzieningenConfig()` is called with a body
- THEN SettingsService MUST persist it and the endpoint MUST return the updated config

### Requirement: The system SHALL expose configuration status, auto-configuration and import endpoints (REQ-002)

`status`, `initialize`, `autoConfigure`, `consolidatedAutoConfigure`, `manualImport`, `forceUpdate`, `resetAutoConfig`, `clearCache`, `getProgress`, `streamProgress`, and `getVersionInfo` MUST run the corresponding SettingsService configuration/diagnostic operation and report the result (JSON, or an SSE stream for `streamProgress`).

#### Scenario: REQ-002 case 1

<!-- @e2e exclude covered by tests/Unit/Controller/SettingsControllerMaintenanceEndpointsTest.php::testAutoConfigureSavesFoundConfiguration (phpunit) — controller endpoint with no UI surface of its own; the test ran green and runs auto-configuration and returns the result -->
- WHEN `autoConfigure()` is called
- THEN the consolidated auto-configuration MUST run and its result MUST be returned

#### Scenario: REQ-002 case 2

<!-- @e2e exclude covered by tests/Unit/Controller/SettingsControllerStatusContractTest.php::testStreamProgressOpensAnEventStreamForTheOwner (phpunit) — controller endpoint with no UI surface of its own; the test ran green and opens the progress event stream for the operation -->
- WHEN `streamProgress(operationId)` is called
- THEN it MUST stream progress events for the operation

### Requirement: The system SHALL expose synchronisation, heartbeat and statistics endpoints (REQ-003)

`getSyncStatus`, `getSyncConfig`/`updateSyncConfig`, `performSync`, `syncOrganisations`, `bulkSyncStandards`, `heartbeat`, `stats`, `debug`, `getObjectCounts`, `getObjectsCounts`, and `getObjectsStatistics` MUST run the matching sync/diagnostic/statistics routine and return the result as JSON.

#### Scenario: REQ-003 case 1

<!-- @e2e exclude covered by tests/Unit/Controller/SettingsControllerMaintenanceEndpointsTest.php::testPerformSyncIncrementalSuccess (phpunit) — controller endpoint with no UI surface of its own; the test ran green and runs the sync for the window and returns stats -->
- WHEN `performSync(minutesBack)` is called
- THEN the synchronisation MUST run for that window and stats MUST be returned

#### Scenario: REQ-003 case 2

<!-- @e2e exclude covered by tests/Unit/Controller/SettingsControllerStatusContractTest.php::testHeartbeatEchoesTheClientTimestampAndStampsTheServer (phpunit) — controller endpoint with no UI surface of its own; the test ran green and returns the heartbeat payload -->
- WHEN `heartbeat()` is called
- THEN it MUST return the current liveness/heartbeat payload

### Requirement: The system SHALL expose email-configuration and template endpoints (REQ-004)

`getEmailSettings`/`updateEmailSettings`, `getEmailConfig`/`updateEmailConfig`, `getAmefConfig`/`updateAmefConfig`, `sendTestEmail`, `testEmailConnection`, `getEmailTemplates`, `getEmailTemplate`, `updateEmailTemplate`, `getEmailTemplateDefault`, and `getEmailTemplateVariables` MUST manage the email transport configuration and templates, returning the settings/template/test result as JSON.

#### Scenario: REQ-004 case 1

<!-- @e2e exclude covered by tests/Unit/Controller/SettingsControllerMaintenanceEndpointsTest.php::testSendTestEmailDelegatesToService (phpunit) — controller endpoint with no UI surface of its own; the test ran green and dispatches the test email and returns the outcome -->
- WHEN `sendTestEmail()` is called with a recipient
- THEN a test email MUST be dispatched and the outcome returned

#### Scenario: REQ-004 case 2

<!-- @e2e exclude covered by tests/Unit/Controller/SettingsControllerEmailArchiMateContractTest.php::testUpdateEmailTemplateAcceptsTheLegacyContentKey (phpunit) — controller endpoint with no UI surface of its own; the test ran green and persists the named template -->
- WHEN `updateEmailTemplate(name)` is called
- THEN the named template MUST be persisted

### Requirement: The system SHALL expose user-group and ArchiMate management endpoints (REQ-005)

The user-group endpoints (`getGenericUserGroups`/`setGenericUserGroups`, `getOrganizationAdminGroups`/`setOrganizationAdminGroups`, `getSuperUserGroups`/`setSuperUserGroups`, `getAllGroups`, `getUserGroupsConfig`/`updateUserGroupsConfig`) and the ArchiMate endpoints (`importArchiMate`, `exportArchiMate`, `exportOrgArchiMate`, `downloadArchiMate`, `getArchiMateSettings`, `getArchiMateConfig`/`updateArchiMateConfig`, `clearArchiMateImportStatus`, `killArchiMateImport`, `cancelArchiMateImport`, `clearArchiMateExportStatus`, `testArchiMateRoundTrip`) plus cronjob endpoints (`getCronjobConfig`/`updateCronjobConfig`, `getCronjobUsers`, `getCronjobOrganisations`) MUST apply the requested mutation or return the requested data — exports returning a downloadable Response.

#### Scenario: REQ-005 case 1

<!-- @e2e exclude covered by tests/Unit/Controller/SettingsControllerArchiMateExportTest.php::testFullExportDownloadsTheXml (phpunit) — controller endpoint with no UI surface of its own; the test ran green and returns the model as a downloadable response -->
- WHEN `exportArchiMate()` is called
- THEN it MUST return the ArchiMate model as a downloadable Response

#### Scenario: REQ-005 case 2

<!-- @e2e exclude covered by tests/Unit/Controller/SettingsControllerAdminGuardGoldenTest.php::testUserGroupActionsForAnAdmin (phpunit) — controller endpoint with no UI surface of its own; the test ran green and persists the super-user group list through the service -->
- WHEN `setSuperUserGroups()` is called with a body
- THEN the super-user group list MUST be persisted

