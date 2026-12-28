---
status: done
---

# fe-stores Specification

## Purpose
Provides the catalog's frontend state layer: Pinia stores and supporting services for settings, organisations and contact persons, UI navigation, and catalog data, plus an object-operations store plugin for shared CRUD and lifecycle actions. It also includes a theme service that detects the active Nextcloud light/dark theme and a heartbeat client that keeps the backend session alive during long operations.

@e2e exclude Pinia stores and FE services (settings/organisatie/navigation/catalog stores, object-operations plugin, theme service, heartbeat client) — every scenario asserts store-action / service behaviour (load/save/fetch/reset/saveObject/massOp/setModal/isDarkTheme/start-stop heartbeat). These are pure JS state/logic units tested by vitest with mocked fetch; they have no navigable UI surface of their own. The UI that consumes these stores is covered by the manifest dashboard/settings/index render tests.

## Requirements
### Requirement: Settings store (REQ-FE-501)

The settings store SHALL load, hold and persist the app's configuration (general, OpenRegister, email, user-groups, sync, ArchiMate, statistics, version) and SHALL expose actions to validate, auto-configure, test (email/round-trip) and poll status, surfacing errors to consumers.

`settings.js` exposes load*/save*/test*/validate*/poll actions and clears/holds error and status state for the settings UI.

#### Scenario: Load configuration
<!-- @e2e exclude covered by tests/vitest/settingsStoreBasic.spec.js::'reads only /api/settings and writes the admin flag and registers' and the recorded answers in tests/vitest/settingsStoreFetch.spec.js (vitest) — the settings store is state, not a page; the first test asserts the load action fills the admin flag and the registers, the second pins what every load action stores for a full, a refused and an empty answer against tests/vitest/golden/, and both go red when a load stops populating its state -->
<!-- @e2e exclude covered by tests/vitest/settingsStoreBasic.spec.js::'reads only /api/settings and writes the admin flag and registers' (vitest) — one load fills the admin flag, the OpenRegister flag and the available registers in the store; the store has no UI of its own -->
- WHEN a load action runs
- THEN the store MUST populate the corresponding configuration state

#### Scenario: Save configuration
<!-- @e2e exclude covered by tests/vitest/settingsStoreSaveExport.spec.js (`saveConfiguration / <state> / <answer>`, vitest) — the save action posts the schema and general configuration and answers success or error state; the recorded answers cover a clean save, nothing to save and a refused request, and go red when the store stops checking the answers (10 of 53 failed with the saved check removed) -->
<!-- @e2e exclude covered by tests/vitest/settingsStoreSaveExport.spec.js::'saveConfiguration / <state> / <answer>' (vitest, golden) — every save posts its sections and records success, an HTTP error, a refused answer or a network failure in the store's state, compared against tests/vitest/golden/settingsStoreSaveExport.json -->
- WHEN a save action runs with valid input
- THEN the store MUST persist it and reflect success or error state

### Requirement: Organisation/contact-person store (REQ-FE-502)

The organisation store SHALL fetch contact persons (with linked-user details) for an organisation and SHALL expose user-management actions (convert to user, change password, enable/disable, update groups, fetch groups/user info).

`organisatie.js` fetches contact persons and bulk/single user info and dispatches user-management mutations, holding error state.

#### Scenario: Fetch contact persons with user details
<!-- @e2e exclude covered by tests/vitest/organisatieStoreGolden.spec.js (`fetchContactPersonsWithUserDetails / <answer>`, vitest) — the organisation store calls the with-user-details route and fills the contact persons from the answer, or records the error; the recorded answers go red when the call or the state changes (8 of 120 failed with the route renamed) -->
<!-- @e2e exclude covered by tests/vitest/organisatieStoreGolden.spec.js::'fetchContactPersonsWithUserDetails / <answer>' (vitest, golden): a successful answer returns the contact persons, and an unsuccessful answer, an HTTP error and a network failure each leave the message in `error` and return an empty list, compared against tests/vitest/golden/organisatieStoreGolden.json -->
- WHEN the fetch action runs for an organisation
- THEN the action MUST return the contact persons with their linked-user details, and on a failure MUST record the message in `error` and return an empty list

#### Scenario: Run a user-management action
<!-- @e2e exclude covered by tests/vitest/organisatieStoreGolden.spec.js (`enableUser`, `disableUser`, `getBulkUserInfo`, `fetchAvailableGroups` and the other actions, each against a successful, a refused and a failing request, vitest) and tests/vitest/contactConvertToUser.spec.js — the store performs the action and updates or reports its state, recorded against tests/vitest/golden/ -->
<!-- @e2e exclude covered by tests/vitest/organisatieStoreGolden.spec.js::'updateUserGroups / <answer>' and the other user-management actions (vitest, golden) — a successful group change updates the contact person's groups in the store and a failure leaves them and sets `error`, compared against tests/vitest/golden/organisatieStoreGolden.json -->
- WHEN a user-management action runs
- THEN the store MUST perform it and reflect the updated state

### Requirement: Navigation store (REQ-FE-503)

The navigation store SHALL hold the active UI navigation state — the open modal, open dialog, current selection and selected organisation — and SHALL expose setters that carry transfer data between views.

`navigation.js` exposes setModal/setDialog/setSelected/setSelectedOrganisatie and a transfer-data accessor.

#### Scenario: Open a modal
<!-- @e2e exclude covered by tests/vitest/navigationStore.spec.js::'set modal correctly' (vitest) — `setModal` records the identifier in `modal`, which the shell reads; the store has no UI of its own -->
- WHEN `setModal` is called with a modal identifier
- THEN the store MUST record the active modal so the shell renders it

### Requirement: Catalog store (REQ-FE-504)

The catalog store SHALL hold catalog state and SHALL expose actions to clear errors and reset its state.

`catalog.js` exposes clearError and reset.

#### Scenario: Reset the catalog store
<!-- @e2e exclude covered by tests/vitest/catalogStore.spec.js::'resets everything' (vitest) — after `reset()` the whole state equals the initial `{catalogs: [], currentCatalog: null, loading: false, error: null}` -->
- WHEN `reset` is called
- THEN the store MUST return to its initial state

### Requirement: Object operations store plugin (REQ-FE-505)

The object-operations store plugin SHALL provide the shared CRUD and lifecycle actions for register objects — fetch/save/patch/copy/delete, publish/depublish, lock/unlock, validate, download, merge, the bulk-operation runner, selection management, and the supporting initialization/refresh helpers — and SHALL surface per-object error state.

`stackiqPlugin.js` augments stores with these object actions (e.g. `saveObject`, `deleteObject`, `publishObject`, `lockObject`, `mergeObjects`, `massPublishObjects`, `refreshObjectList`, `setActiveObject`, `toggleSelectAllObjects`, `updateColumnFilter`). The plugin installer and the generic `$patch` passthrough are framework plumbing and are excluded from coverage.

#### Scenario: Save an object
<!-- @e2e exclude covered by tests/vitest/stackiqPluginActions.spec.js::'creates a typed object with the organisation header and caches it, and updates by id' and ::'saves an object item through its own register and schema, stamping the update' (vitest) — the plugin POSTs a new object and PUTs an existing one, caches the answer in the store and throws on a refused save -->
<!-- @e2e exclude covered by tests/vitest/stackiqPluginActions.spec.js::'creates a typed object with the organisation header and caches it, and updates by id' and ::'saves an object item through its own register and schema, stamping the update' (vitest) — a new object is POSTed and an existing one PUT by id, and the saved object replaces the cached copy; a refused save throws; the plugin has no UI of its own -->
- WHEN `saveObject` is dispatched
- THEN the plugin MUST create or update the object and refresh the relevant state

#### Scenario: Run a bulk operation
<!-- @e2e exclude covered by tests/vitest/stackiqPluginActions.spec.js::'runs an operation on every object, keeps the errors per object and deselects the successes' and ::'routes each mass action to its single action' (vitest) — `massPublishObjects` runs the single action for every selected object, reports each result through the progress callback and keeps the failed ones selected -->
<!-- @e2e exclude covered by tests/vitest/stackiqPluginActions.spec.js::'runs an operation on every object, keeps the errors per object and deselects the successes' and ::'routes each mass action to its single action' (vitest) — massPublishObjects applies the action to each selected object, reports progress per object, keeps the failures with their reason and deselects the successes; the plugin has no UI of its own -->
- WHEN a mass-operation action (e.g. `massPublishObjects`) is dispatched over the selection
- THEN the plugin MUST apply the operation to each selected object and report progress

### Requirement: Theme service (REQ-FE-506)

The theme service SHALL detect the active Nextcloud theme (light/dark) and expose the corresponding theme variables to consumers.

`getTheme.js` exposes `getTheme`, `getThemeVariables` and `isDarkTheme`.

#### Scenario: Detect dark theme
<!-- @e2e exclude covered by tests/vitest/getTheme.spec.js::'is dark when the document carries the dark class' and 'reports dark when theming itself names the dark theme' (vitest) — `isDarkTheme()` is true then; `getThemeVariables()` reads the document root's own colour variables, which tests/vitest/themeVariables.spec.js::'reads every theme variable of the document root' asserts, and it holds no separate dark set -->
- WHEN the active theme is dark
- THEN `isDarkTheme()` MUST return true and `getThemeVariables()` MUST return the dark variables

### Requirement: Heartbeat client (REQ-FE-507)

The heartbeat client SHALL periodically send a heartbeat to the backend while active and SHALL allow starting, stopping and querying the heartbeat, plus wrapping an async operation with an active heartbeat.

`heartbeat.js` exposes start/stop/startHeartbeat/stopHeartbeat/sendHeartbeat/isHeartbeatRunning/withHeartbeat. The class constructor is excluded as initialization-only.

#### Scenario: Start and stop the heartbeat
<!-- @e2e exclude covered by tests/vitest/heartbeat.spec.js::'starts and reports running=true' and 'stop() halts further heartbeats' (vitest) — after start the first heartbeat is sent at once and `isHeartbeatRunning()` is true, and after stop no further one is sent -->
- WHEN `start()` is called and later `stop()`
- THEN the client MUST begin sending heartbeats and then cease, with `isHeartbeatRunning()` reflecting the state

