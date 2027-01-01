# The SyncStatus page is manifest config

Story: ConductionNL/stackiq#3733 (split from #3618).

## Why
`SyncStatusView` was a hand-written view routed as `type: "custom"`. It showed
the sync schedule, the last run and a running sync with its progress, read once from
`GET /api/sync/status`. A page of facts over one endpoint is what the shared
dashboard page and the facts widget already draw.

## What changes
- `SyncStatus` becomes a `type: "dashboard"` page with three fact cards (Schedule,
  Running now, Last run), all reading `GET /api/sync/status`.
- The endpoint source polls every 3 seconds (`refreshInterval`) and stops for good
  once the answer's `current` is null (`stopWhen`).
- `SyncStatusView` and its unit spec are deleted; the page test asserts the manifest.

## Out of scope
The endpoint, its permission check and the menu entry are unchanged.
