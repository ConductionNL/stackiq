# Declarative pages

## Why
Every page in every Conduction app becomes manifest config over shared nextcloud-vue widgets. Two pages of stackiq were still routed `type: "custom"` pages: `FeaturesRoadmap` and `AssistantActions`.

## What changes
- `FeaturesRoadmap` is already a `type: "roadmap"` page on main (REQ-FRM-001); `FeaturesRoadmapTabs` is no longer routed. Nothing more to do there.
- `AssistantActions` becomes a `type: "logs"` page over OpenRegister's audit list: `source` `/apps/openregister/api/audit-trails`, `sourceFilters`, `cursorPagination`, a fixed `filter` of `actionPrefix: mcp.` and `toolPrefix: stackiq.`, and filter controls for tool, user (`actor`) and period (`from`, `to`).
- `AssistantActionsView.vue`, `utils/assistantActions.js` and their unit spec are removed. A manifest spec (`tests/vitest/assistantActionsPage.spec.js`) pins the page's declaration, and the Playwright scenario runs against the new page.

## Differences from the old page
- A bare tool name is no longer read as one of stackiq's tools: the Tool filter takes the full tool id (`stackiq.module.get`). The fixed `toolPrefix` still limits the list to stackiq's tools.
- The Record column shows the record's id. The old page linked it to the record's stackiq page by looking up each schema's slug; a logs page can open a fixed page or a read-only detail dialog on a row click, not a page chosen per row. A row opens its detail dialog, which shows the audit entry with the record id.
- Outcome shows the failure class and is empty for a call that succeeded; the old page said "Succeeded" and "Failed".
- Paging is Previous and Next on the cursor instead of Load more.
- A user who may not read the audit list sees the logs page's load-error state instead of the notice "Only administrators can review assistant actions."

## Out of scope
A per-row record link on the logs page (a nextcloud-vue gap story if wanted).

Story: ConductionNL/stackiq#3616
