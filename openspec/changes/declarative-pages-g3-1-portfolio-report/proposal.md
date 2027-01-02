## Why

`PortfolioReport` (`/portfolio-report`, `src/views/organisaties/PortfolioReport.vue`, 892 lines) is a routed `type: "custom"` page. It hand-builds a header, an organisation selector, a chart, a summary table and row tables over one endpoint, `GET /api/portfolio-report`. The fleet decision of 29 Dec 2026 is that such a page is manifest config over shared widgets: nextcloud-vue now lets one report page bind all its widgets to one endpoint with a page scope control (nextcloud-vue#3767, `endpointSource` with `responsePath`, a select scope writing a `@workspace` key).

## What Changes

- `PortfolioReport` becomes a `type: "dashboard"` manifest page. The organisation selector is the page scope control and writes `@workspace.organisation`; every widget reads the same `GET /api/portfolio-report` answer with its own `responsePath`.
- The TIME quadrant summary becomes `CnStatsBlock` tiles (count, end-of-support exposed, cloud transition, annualised and one-off cost per quadrant).
- The quadrant count chart becomes a `CnChartWidget` on `quadrants`.
- The application rows and the overlap groups become `CnDataTable` widgets on `rows` and on the overlap list.
- The page keeps what it offers today: refresh, CSV export (`buildCsvExportUrl`), the "only value/fit mismatches" filter, the truncated-answer note and the same rights check on the endpoint.
- `PortfolioReportView` and its CSS are deleted, or reduced to the one registered widget the page mounts where a function has no shared widget (the value/fit scatter, `ValueFitPlot`).

## Functions to keep reachable

| Function today | Where it lands |
| --- | --- |
| Organisation selector (options from the `organization` collection) | Page scope control, options from the same collection |
| Refresh | The shared actions menu (Refresh) |
| Export CSV | A page action that opens `buildCsvExportUrl(organisation)` |
| Quadrant summary table | `CnStatsBlock` tiles, `responsePath: quadrants.<key>` |
| Count chart, with quadrant colours | `CnChartWidget`, `responsePath: quadrants` |
| Value/fit scatter (`ValueFitPlot`) | The registered widget the page mounts (no shared scatter widget yet) |
| Overlap groups with the modules that share a component | `CnDataTable` on the answer's `overlapGroups` (built server-side by `PortfolioOverlapGroups`) |
| Rows grouped by quadrant, with the mismatch filter | `CnDataTable` on `rows`, grouped by quadrant; the mismatch filter is a table filter |
| Truncated-answer note | The shared error and notice state of the page |

## Differences from the old page

- Export CSV is hidden until an organisation is chosen (a `visibleWhen` on the workspace organisation), because the export needs one; the old page showed a disabled button.
- Refresh is the page's own actions menu (Refresh), not a button in the header.
- The overlap line names the applications of a group joined by " · " (`{applications|values}`).
- The mismatch switch ("Recorded class differs from scores") becomes a marker: every row whose recorded class differs from the one its scores suggest carries a pill saying so, in its quadrant group. The rows are no longer narrowed by a switch.

## Open points for the build

- `package.json` pins `@conduction/nextcloud-vue` `^2.313.0-dev.30`: check that the installed release carries nextcloud-vue#3807 (the endpoint binding) before converting, and bump it if not.
- Grouping rows by quadrant and the overlap list are computed in the browser today (`groupRowsByQuadrant`, `overlapGroups` in `src/utils/portfolioReport.js`). Either the endpoint answers them ready to bind, or a table grouping option is needed in the library; decide before converting.

- The organisation select can be a `workspace-filter` widget (`style: "select"`, `writes: "organisation"`), whose options come from an `endpointSource` answering `{ value, label }` entries. Stackiq has no route that lists organisations in that shape (`appinfo/routes.php`), so the build adds a small options endpoint, or binds the select to a `source` over the `organization` schema if its facet answer carries the uuid as value and the name as label.
- The installed `@conduction/nextcloud-vue` is 2.313.0-dev.32 and its v2 schema already has `endpointSource` with `responsePath`, so no bump is needed for the binding itself.

## Impact

- `src/manifest.json` (the `PortfolioReport` page), `src/customComponents.js`, `src/views/organisaties/PortfolioReport.vue`, `src/utils/portfolioReport.js`
- Spec `portfolio-rationalization-time`

Story: ConductionNL/stackiq#3730
