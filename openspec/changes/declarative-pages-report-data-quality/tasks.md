## 1. Library

- [x] 1.1 Check that `@conduction/nextcloud-vue` in `package.json` carries the `progress-list` widget (ConductionNL/nextcloud-vue#4002); it did not at dev.89, so it is bumped to `^2.313.0-dev.105`.

## 2. Manifest

- [x] 2.1 Declare `DataQuality` as `type: "dashboard"` with an organisation filter, score tiles, a progress bar per rule and a table of the least complete entries, all bound to one `GET /api/data-quality` answer in `src/manifest.d/data-quality.json`.
- [x] 2.2 Remove the `type: "custom"` entry and the `DataQualityReportView` registration.

## 3. Cleanup and tests

- [x] 3.1 Delete `src/views/organisaties/DataQualityReport.vue` and its render and context specs.
- [x] 3.2 Add a manifest assertion for each function of the old page and a test for the three cell formatters.
- [x] 3.3 `npm run check:manifest`, `npm run test:l10n`, eslint on the touched files.
