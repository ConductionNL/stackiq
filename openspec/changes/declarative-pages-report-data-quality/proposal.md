# The Data quality page is manifest config

## Why

`DataQuality` (`/datakwaliteit`) was a 391-line hand-written view behind a `type: "custom"` page. Its content is one
organisation-scoped report answer drawn as score tiles, a bar per rule and a table, which the shared widgets now
express. The page then shares the fleet's header, cards and controls (ConductionNL/stackiq#3732).

## What changes

- `DataQuality` is a `type: "dashboard"` page in `src/manifest.d/data-quality.json`: a workspace filter for the
  organisation, a `stat-grid` of the three score tiles, a `progress-list` of the rules and an `object-table` of the least
  complete entries, all reading `GET /api/data-quality` with the page's organisation.
- Three cell formatters (`completenessPercent`, `missingFieldList`, `confirmedDate`) live in
  `src/utils/dataQualityCells.js` and are registered in `src/formatters.js`.
- `DataQualityReport.vue`, its `DataQualityReportView` registration and its vitest specs are deleted.
- `@conduction/nextcloud-vue` moves to `^2.313.0-dev.105`, which carries the `progress-list` widget.

## As built

- A rule bar reads `{title} ({type}): {met} of {total} meet it`. The old page turned the type into a phrase ("is filled
  in", "is recent", "has the right format"); a widget label cannot branch on a field, so the type is shown as it is.
- The picker no longer selects the only organisation by itself; the organisation is chosen in the filter and kept in the
  address.
- The score captions no longer singularise for one rule or one application.

## Impact

`src/manifest.d/data-quality.json`, `src/formatters.js`, `src/customComponents.js`, `l10n/en.json`, `l10n/nl.json`.
The endpoint and its rights check are not changed.
