## MODIFIED Requirements

### Requirement: The Synchronisation page is manifest config

The Synchronisation page SHALL be declared in `src/manifest.d/operations-sync-status-and-progress.json` as a dashboard page over `GET /api/sync/status`, with the rights check `sync.view` unchanged.

#### Scenario: The page is declared, not hand-written
- **GIVEN** the page `SyncStatus` on `/organisaties/synchronisation`
- **WHEN** it loads
- **THEN** the manifest declares it as type dashboard with fact cards for the schedule, the running sync and the last run, and it is no longer a routed custom page

#### Scenario: A running sync shows its progress
- **GIVEN** a sync is running
- **WHEN** the page opens
- **THEN** the phase, the progress meter and the item count of the running sync are shown; refreshing while it runs waits for facts-widget support in nextcloud-vue

#### Scenario: Every function stays reachable
- **GIVEN** the schedule, the last run and the progress of a running sync were shown by the old view
- **WHEN** the new page is live
- **THEN** each is a fact or meter of a card on the page, behind the same `sync.view` permission
