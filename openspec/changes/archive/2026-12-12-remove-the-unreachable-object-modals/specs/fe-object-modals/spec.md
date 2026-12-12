# fe-object-modals

## MODIFIED Requirements

### Requirement: Object-action modal text MUST be translatable
Every user-visible string rendered by the object-action modal family (`src/modals/object/*.vue`, `src/modals/BulkSyncDialog.vue`) and the ArchiMate import/export settings section (`src/views/settings/sections/ArchiMateImportExport.vue`) MUST be wrapped in `t('stackiq', '…')` with the English literal as the translation key, per ADR-004.
No literal English prose (headings, table headers, button labels, empty-state text, placeholders) MAY be rendered directly in a `<template>` block.

#### Scenario: A Dutch-locale user opens the organisation merge confirmation
- GIVEN a Nextcloud user with language set to Dutch (`nl`)
- WHEN they confirm merging one organisation into another
  (`src/modals/object/MergeOrganisationConfirmDialog.vue`)
- THEN every heading, table header, button label, and status message MUST
  render in Dutch (via `l10n/nl.json`)
- AND no residual English literal MUST appear

#### Scenario: A Dutch-locale user opens ArchiMate import/export settings
- GIVEN a Nextcloud admin with language set to Dutch (`nl`)
- WHEN they open the ArchiMate import/export admin settings section
- THEN every label, button, and status message MUST render in Dutch
- AND no residual English literal MUST appear

#### Scenario: `test:l10n` tooling catches a future un-wrapped literal
- GIVEN a developer adds a new hardcoded English string to an
  object-action modal instead of using `t()`
- WHEN `npm run test:l10n` (or an equivalent template-literal scan) is run
- THEN the CI job SHOULD flag the un-wrapped literal so this class of
  regression cannot silently reappear
  (existing `check-l10n.js` only validates keys that ARE wrapped in
  `t()`; extending it to flag un-wrapped `<template>` prose is a
  reasonable follow-up but not required to satisfy this requirement — the
  MUST above concerns the modals' actual rendered text, not the tooling)

## REMOVED Requirements

### Requirement: View object detail modal (REQ-FE-101)

**Reason**: `ViewObject.vue` was only mounted for modal keys nothing set. Object detail is the manifest detail page (`CnDetailPage`).
**Migration**: none; the screen was unreachable.

### Requirement: Merge objects (REQ-FE-103)

**Reason**: `MergeObject.vue` no longer exists. Organisations merge from the organisation page (`OrganisationMergePanel`, organisation lifecycle `merge`).
**Migration**: none.

### Requirement: Migrate object between register/schema (REQ-FE-104)

**Reason**: `MigrationObject.vue` was only mounted for a modal key nothing set.
**Migration**: none; the screen was unreachable.

### Requirement: Upload/download object files (REQ-FE-105)

**Reason**: `UploadObject.vue` and `DownloadObject.vue` were only mounted for keys nothing set. Files are managed on the manifest detail page.
**Migration**: none; the screens were unreachable.
