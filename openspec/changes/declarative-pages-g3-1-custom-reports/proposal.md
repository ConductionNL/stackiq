# Custom reports as manifest config

## Why
The Custom reports page (`/reports/custom`) is still a routed `type: "custom"` page, `CustomReportsView.vue` (345 lines). Every page of the fleet becomes manifest config over the shared nextcloud-vue widgets, so it gets the fleet's header, actions and cards and stops being a hand-written view.

## What changes
- `CustomReports` becomes a `type: "reports"` page: a card per saved report (the caller's OpenRegister export profiles over the six catalogue schemas), a define form dialog and a run action, with the result in a CnDataTable.
- `CustomReportsView.vue` is deleted, or reduced to the registered widget the page mounts where a shared widget cannot yet do a part of it.
- OpenRegister keeps owning the profiles, their owner and the export right, as REQ-CER-004 says; the page reads and writes them through the same routes.

## Out of scope
New report functions. A gap in the shared widgets is filed as a nextcloud-vue story, not built here.

Story: ConductionNL/stackiq#3731
