## ADDED Requirements

### Requirement: The admin page is one shell with tabs (REQ-FE-311)

The admin page SHALL be one `CnAdminSettingsShell` with the board look and an underline tab strip General, Data, Exchange and Access (ids `general`, `data`, `exchange`, `access`). The open tab SHALL be in the address fragment, only the open tab SHALL be mounted, and the version card SHALL be on the first tab. Each tab SHALL hold the sections its board draws: Data the ArchiMate import and export, the end-of-life feed, organisation synchronisation and the CMDB import (board SkSettingsData); Exchange catalogue federation, the service desk exchange and the webhooks (board SkSettingsExchange); Access the roles and groups (each catalogue role, what it may do and the groups that grant it), registration and review moderation and the mail templates (board SkAdminAccess); General the statistics, the general settings, the OpenRegister integration, the background jobs, the user group lists (generic, organisation admin and super user groups) and the mail transport (sending, types and testing). A link into the page SHALL name the tab that holds its section.

#### Scenario: A link opens the tab of its section
- GIVEN the service desk exchange sits on the Exchange tab
- WHEN an admin follows the CMDB page's settings button to `/settings/admin/stackiq#exchange`
- THEN the Exchange tab MUST be open, with the service desk exchange section mounted
- AND the sections of the other tabs MUST NOT be mounted

#### Scenario: Picking a tab puts it in the address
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
