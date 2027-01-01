## 1. Library

- [x] 1.1 Check that the installed `@conduction/nextcloud-vue` carries the report endpoint binding (nextcloud-vue#3807); bump `package.json` if not. The locked 2.313.0-dev.32 has `endpointSource` with `responsePath`, `pageFilters` with `optionsFrom` and `headerActions` with `href`; no bump needed.
- [x] 1.2 Decide where quadrant grouping and overlap groups are computed (endpoint answer or table option). Decided: the endpoint answers them. `overlapGroups` is in the answer (`PortfolioOverlapGroups`); grouping the rows by quadrant is a table grouping on each row's `quadrant`, or a `rowsByQuadrant` answer field when the table has no grouping option.

## 2. Manifest

- [ ] 2.1 (in progress: the page, the organisation filter, the five quadrant tiles, the overlap list and the application rows are declared; the quadrant chart and the quadrant summary read the new `quadrantSummary` answer field; the rows are grouped by quadrant with a mismatch marker; the value/fit plot and the truncation notice are the registered `portfolio-value-fit` widget) Declare `PortfolioReport` as `type: "dashboard"` with the organisation scope control, `CnStatsBlock` tiles, `CnChartWidget` and the row and overlap `CnDataTable` widgets over `GET /api/portfolio-report`.
- [x] 2.2 Keep refresh, CSV export, the mismatch filter and the truncated note reachable; register the value/fit scatter as a widget.
- [ ] 2.3 Remove the `type: "custom"` entry and the `PortfolioReportView` registration.

## 3. Cleanup and tests

- [ ] 3.1 Delete `PortfolioReport.vue` and its unused CSS, or reduce it to the scatter widget.
- [ ] 3.2 Update or remove its vitest specs; add a manifest assertion for each function in the table of the proposal.
- [ ] 3.3 `npm run check:manifest`, `npm run lint`, diff check.
