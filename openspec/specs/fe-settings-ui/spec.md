---
status: done
---

# fe-settings-ui Specification

## Purpose
Provides the app's settings interface — a sectioned shell that surfaces overall configuration status and lets admins configure OpenRegister integration, user-group role mapping, email delivery, scheduled jobs, and organisation synchronisation. Also offers ArchiMate import/export, a statistics overview, version information, and a navigation-configuration panel.
## Requirements
### Requirement: Settings shell & navigation (REQ-FE-301)

The settings shell SHALL present the available configuration sections, switch between them, and surface the overall configuration status.

`Settings.vue` and `SoftwareCatalogSettings.vue` load the consolidated configuration, render section navigation, and report whether the app is fully configured.

#### Scenario: Open settings
- WHEN the settings view loads
- THEN it MUST display the configuration sections and the current configuration status

### Requirement: OpenRegister integration configuration (REQ-FE-302)

The OpenRegister integration section SHALL let the admin select registers/schemas for the app's object types, validate the selection, run auto-configuration, and persist it.

`OpenRegisterIntegration.vue` loads OpenRegister essentials, binds register/schema selections per object type, validates and saves the configuration, and supports auto-configure.


#### Scenario: Save OpenRegister mapping
<!-- @e2e exclude covered by tests/vitest/settingsViewRendered.spec.js::'offers a schema picker per object type and saves the picked schemas' (vitest) — the save posts the chosen register and schema per object type to /api/settings -->
- WHEN the admin selects registers/schemas and saves
- THEN the section MUST persist the configuration and report the result
<!-- @e2e exclude needs an OpenRegister with several registers; covered by tests/vitest/openRegisterIntegrationMounted.spec.js::'saves and refreshes through the store with the right toasts' (vitest): a save goes through the store and reports success, a refused save reports its error, and a refresh reloads the essentials -->

### Requirement: User groups configuration (REQ-FE-303)

The user-groups section SHALL let the admin configure which Nextcloud groups map to the app's roles and persist that mapping.

`UserGroupsConfiguration.vue` loads available groups and the current mapping, edits it, and saves.


#### Scenario: Save group mapping
<!-- @e2e exclude covered by tests/vitest/roleMappingSettings.spec.js::'loads the mapping with the user groups and sends it back on save' and 'posts the source groups per role without blanks, the type defaults and the interval' (vitest) — the save posts the role mapping to /api/user-groups/config; mutation-checked (dropping sourceGroups from the payload fails both) -->
- WHEN the admin changes the group mapping and saves
- THEN the section MUST persist the mapping and report the result
<!-- @e2e exclude admin save needs a stack with several groups; covered by tests/vitest/sbomComplianceAndUserGroups.spec.js::'reloads the groups on mount quietly, saves them and says how it went' (a save reports success, a refused save reports the error) and tests/vitest/userGroupsConfigurationRender.spec.js::'shows validation errors and the save outcome of each tab' (vitest) -->

### Requirement: Email configuration (REQ-FE-304)

The email section SHALL let the admin configure email delivery settings, test the connection, send a test email, and persist the settings.

`EmailConfiguration.vue` loads email config, validates input, tests the connection / sends a test message, and saves.


#### Scenario: Test and save email settings
<!-- @e2e exclude covered by tests/vitest/emailConfigurationMounted.spec.js::'reports the connection test and the test email, also when they fail' and 'saves through the store and survives a failing save' (vitest) -->
- WHEN the admin tests the email connection and saves
- THEN the section MUST report the test result and persist the settings
<!-- @e2e exclude the connection test needs a mail server; covered by tests/vitest/emailConfigurationMounted.spec.js::'reports the connection test and the test email, also when they fail' and ::'saves through the store and survives a failing save' (vitest) -->

### Requirement: Cronjob configuration (REQ-FE-305)

The cronjob section SHALL let the admin view and configure the app's scheduled jobs and persist the configuration.

`CronjobConfiguration.vue` loads cronjob config/status, edits schedule settings, and saves.


#### Scenario: Save cronjob configuration
<!-- @e2e exclude covered by tests/vitest/syncAndCronjobSettings.spec.js::'saves a job with its organisation, or says why not' (vitest) -->
- WHEN the admin changes the cronjob settings and saves
- THEN the section MUST persist the configuration and report the result
<!-- @e2e exclude covered by tests/vitest/cronjobConfigurationActions.spec.js::'saves the organisation and enabled flag' and ::'reports a refused save with and without a message' and tests/vitest/cronjobConfigurationMounted.spec.js::'saves the job with its switch flipped, and saves a newly chosen organisation' (vitest) -->

### Requirement: Organization synchronization configuration (REQ-FE-306)

The organization-sync section SHALL let the admin configure the external organisation source, the sync time window, run/trigger a sync, and view sync status.

`OrganizationSynchronization.vue` loads sync config and status, updates the time window, triggers synchronisation, and reports status.


#### Scenario: Configure and run organisation sync
<!-- @e2e exclude covered by tests/vitest/organizationSynchronizationGolden.spec.js::'matches the recorded outcomes' (vitest) — the golden runs performManualSync with a 60-minute window selected and records the POST to /api/settings/sync with timeWindow 60, the success toast and the status reload for that window (and the refusal, HTTP error and network-down replies); mutation-checked (posting another window fails it) -->
- WHEN the admin sets the sync window and triggers a sync
- THEN the section MUST dispatch the sync and report its status

### Requirement: ArchiMate import/export (REQ-FE-307)

The ArchiMate section SHALL let the admin export the catalog to ArchiMate and import an ArchiMate file, validating the round-trip and reporting import/export status.

`ArchiMateImportExport.vue` loads ArchiMate status, exports to ArchiMate, imports an uploaded file, validates the round-trip, and surfaces progress/result.


#### Scenario: Export to ArchiMate
- WHEN the admin triggers an export
- THEN the section MUST produce the ArchiMate export and report status

#### Scenario: Import an ArchiMate file
<!-- @e2e exclude covered by tests/vitest/settingsStoreArchiMateImport.spec.js::'posts the file with the import options and starts polling' and 'marks the import failed on a server error and stops polling' (vitest) -->
- WHEN the admin uploads and confirms an ArchiMate file
- THEN the section MUST dispatch the import and report the result

### Requirement: Statistics overview (REQ-FE-308)

The statistics overview SHALL load and display aggregate object counts and statistics for the catalog.

`StatisticsOverview.vue` loads object counts and statistics from the store and renders them.

#### Scenario: View statistics
- WHEN the statistics section loads
- THEN it MUST display the current object counts and statistics
<!-- @e2e exclude covered by tests/vitest/statisticsOverviewRender.spec.js::'loads on mount and renders one row per statistic' and ::'shows the last update moment when the statistics carry one' (vitest) -->

### Requirement: Version information (REQ-FE-309)

The version section SHALL load and display the app's version information.

`VersionInformation.vue` loads version info from the store and renders it.

#### Scenario: View version information
- WHEN the version section loads
- THEN it MUST display the current version information
<!-- @e2e exclude covered by tests/vitest/versionInformationRender.spec.js::'shows an up-to-date, auto-configured instance with OpenRegister active' and ::'shows a version mismatch and a missing OpenRegister' (vitest) -->

### Requirement: Navigation configuration panel (REQ-FE-310)

The navigation configuration panel SHALL load the current configuration and persist edits made by the user.

`Configuration.vue` fetches the configuration data and saves changes.


#### Scenario: Save navigation configuration
- WHEN the user edits and saves the configuration
- THEN the panel MUST persist it and report the result

### Requirement: The admin page is one shell with tabs (REQ-FE-311)

The admin page SHALL be one `CnAdminSettingsShell` with the board look and an underline tab strip General, Data, Exchange and Access (ids `general`, `data`, `exchange`, `access`). The open tab SHALL be in the address fragment, only the open tab SHALL be mounted, and the version card SHALL be on the first tab. Each tab SHALL hold the sections its board draws: Data the ArchiMate import and export, the end-of-life feed, organisation synchronisation and the CMDB import (board SkSettingsData); Exchange catalogue federation, the service desk exchange and the webhooks (board SkSettingsExchange); Access the roles and groups (each catalogue role, what it may do and the groups that grant it), registration and review moderation and the mail templates (board SkAdminAccess); General the statistics, the general settings, the OpenRegister integration, the background jobs, the user group lists (generic, organisation admin and super user groups) and the mail transport (sending, types and testing). A link into the page SHALL name the tab that holds its section.

#### Scenario: A link opens the tab of its section
<!-- @e2e exclude covered in two parts (vitest). tests/vitest/adminSettingsTabs.spec.js::'uses the board look, the underline strip, the fragment and lazy tabs' shows the admin page asks the shell for fragment tabs and lazy tabs, and ::'Exchange (SkSettingsExchange): federation, integrations, service desk exchange, webhooks' shows the service desk exchange sits on the Exchange tab; the shell is the library's CnAdminSettingsShell, whose ConductionNL/nextcloud-vue tests/components/CnAdminSettingsShellTabInFragment.spec.js::'opens the tab the fragment names' shows `#exchange` opens that tab. That the other tabs' sections stay unmounted is the shell's lazy-tab behaviour and is not asserted here -->
- GIVEN the service desk exchange sits on the Exchange tab
- WHEN an admin follows the CMDB page's settings button to `/settings/admin/stackiq#exchange`
- THEN the Exchange tab MUST be open, with the service desk exchange section mounted
- AND the sections of the other tabs MUST NOT be mounted

#### Scenario: Picking a tab puts it in the address
<!-- @e2e exclude covered by the library's shell, which the admin page configures with `tabInFragment` (tests/vitest/adminSettingsTabs.spec.js::'uses the board look, the underline strip, the fragment and lazy tabs'): ConductionNL/nextcloud-vue tests/components/CnAdminSettingsShellTabInFragment.spec.js::'writes the picked tab to the fragment and leaves the query alone' and ::'adds a history entry per picked tab, so Back returns to the previous tab' (vitest) -->
- GIVEN the admin page is open on General
- WHEN the admin picks Access
- THEN the address MUST end in `#access`
- AND Back MUST return to General

### Requirement: The organisation sync card shows its schedule and last run (REQ-FE-312)

The organisation synchronisation card on the Data tab SHALL follow board SkSettingsData: its title is Organisation synchronisation with the subtitle "Organisations, contact persons and users from the national catalogue", and it SHALL first show, from `GET /api/sync/status`, the schedule ("Every hour"), the last run (its end time, how long it took and how many organisations and contact persons it processed, or "The sync has not run yet."), the next run (the last run's end plus the interval, "Off" when the scheduled sync is switched off) and the last run's result ("Last run completed: <n> new, <n> updated, <n> errors"). Sync now stays in the card body and Save in the footer; a manual sync SHALL refresh the facts. The status grid, the incremental time window and the voorzieningen sync SHALL stay available behind "Sync details and tools".

#### Scenario: The card names the last run
@e2e tests/e2e/spec-coverage/settings.spec.ts

- GIVEN the organisation sync ran and kept its last run record
- WHEN an admin opens `/settings/admin/stackiq#data`
- THEN the Organisation synchronisation card MUST show the schedule, the last run with its organisations and contact persons, the next run and the result line
- AND the status grid MUST sit behind "Sync details and tools"

### Requirement: Check all probes stackiq's connections now (REQ-FE-313)

The Integrations card on the Exchange tab SHALL offer Check all beside Add integration (board SkSettingsExchange, Alles controleren). Check all SHALL post `app=stackiq` to integriq's `POST /apps/integriq/api/connections/probe` (integriq REQ-CONN-008), say how many integrations were checked ("No integration has a linked source to check." when none), and read the rows again so their chips and lines show the new probe. An integriq without the route (404) SHALL be named as such; any other failure SHALL show its reason. Check all SHALL be off while integriq is missing or the card lists no rows.

#### Scenario: Check all checks the integrations and shows the new state
@e2e tests/e2e/spec-coverage/admin-settings-tabs.spec.ts

- GIVEN integriq lists stackiq's connections on the Exchange tab
- WHEN an admin chooses Check all
- THEN integriq SHALL probe stackiq's linked connections
- AND the card SHALL say how many were checked and list the rows again

### Requirement: The bulk update card names the overdue applications (REQ-FE-314)

The standards bulk update card on the Data tab SHALL show, beside the compliance claims, how many applications' standards are out of step with their compliance claims (board SkSettingsData, Achterstallig): "<n> applications whose standards are out of step with their compliance claims", or "Not counted yet". The count SHALL be what the bulk sync would change: a daily background job runs the bulk sync as a preview (ModuleStandardsPreview), which saves nothing and counts those modules, and keeps the count in the app configuration; Update all keeps the modules it could not update as the new count. `GET /api/standards/overdue` SHALL answer the stored count to an admin (`overdue: null` before the first count) without running the sync, and the card SHALL read it again after Update all.

#### Scenario: The card names the overdue applications
@e2e tests/e2e/spec-coverage/settings.spec.ts

- GIVEN the daily count found 17 applications whose standards differ from their compliance claims
- WHEN an admin opens the Data tab
- THEN the bulk update card SHALL read "17 applications whose standards are out of step with their compliance claims"
- AND after Update all the card SHALL read the count again
