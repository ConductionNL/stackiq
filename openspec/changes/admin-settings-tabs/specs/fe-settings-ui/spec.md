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
