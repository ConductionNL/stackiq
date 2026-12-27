---
status: done
---

# fe-object-modals Specification

## Purpose
Provides the frontend object modals for working with OpenRegister objects: creating and editing, deleting and locking, bulk operations over a selection, and managing the selected-objects list. Each modal validates input and dispatches the matching Pinia store action, reporting success or failure.

## Requirements

Object detail, files and publishing live on the manifest detail pages; organisations merge from the organisation page. The former view, merge, migrate and upload/download modals were unreachable and were removed (change 2026-12-12-remove-the-unreachable-object-modals).

### Requirement: Create/edit object modal (REQ-FE-102)

The object modal SHALL allow creating a new object or editing an existing one, validating the form and dispatching a save to the store.

`ObjectModal.vue` builds the form from the schema, validates input, and on submit dispatches a create or update action and surfaces success/error feedback.

#### Scenario: Save a valid object

<!-- @e2e exclude covered by tests/vitest/objectModalSave.spec.js::'creates a new publication from the form, stores it and refreshes the publications' (vitest) — the test submits a valid form and asserts the POST, the stored object, the success state and the refresh -->

- WHEN the user submits a valid form
- THEN the modal MUST dispatch a save action and report the result

### Requirement: Delete/lock single object (REQ-FE-106)

The delete and lock dialogs SHALL confirm the action with the user and dispatch the delete or lock/unlock action for the active object.

`DeleteObject.vue` confirms and dispatches deletion; `LockObject.vue` confirms and dispatches lock/unlock.

#### Scenario: Confirm a delete
<!-- @e2e exclude covered by tests/vitest/objectDialogsMounted.spec.js::'deletes, confirms, offers Close and closes itself after two seconds' and 'a failed delete shows the cause, or a fallback text' (vitest) — the tests click Delete and assert the store's deleteObject call with the object, the success text and the dialog closing; mutation-checked (removing the store call fails both) -->
- WHEN the user confirms deletion
- THEN the dialog MUST dispatch the delete action and report the result

### Requirement: Bulk object operations (REQ-FE-107)

The bulk-operation modals SHALL apply an operation (delete, depublish, publish, lock, unlock, validate) to all currently selected objects, reporting per-object progress and the aggregate result.

`MassDeleteObject.vue`, `MassDepublishObjects.vue`, `MassPublishObjects.vue`, `MassLockObjects.vue`, `MassUnlockObjects.vue` and `MassValidateObjects.vue` each confirm the operation, iterate the selection through the store's mass-operation action, and surface progress and outcome.

#### Scenario: Bulk publish selected objects
<!-- @e2e exclude covered by tests/vitest/massObjectActions.spec.js (vitest, the 'publish, all succeed / some fail / all fail' cases of golden/massObjectActions.json) — the tests confirm a bulk publish over the selection and assert the publication.publish call with every selected object, the loading state, and the success or error outcome -->
- WHEN the user confirms a bulk publish over the current selection
- THEN the modal MUST dispatch the operation for each selected object and report the aggregate result

### Requirement: Selected-objects list management (REQ-FE-108)

The selected-objects list SHALL display the current selection and allow removing individual entries or clearing the whole selection.

`SelectedObjectsList.vue` renders the selection from store state and dispatches selection mutations.

#### Scenario: Remove an object from the selection
<!-- @e2e exclude covered by tests/vitest/selectedObjectsList.spec.js::'removes the clicked object from the store selection' (vitest) — the test clicks the remove button of the second of two objects and asserts setSelectedObjects is called with the remaining one -->
- WHEN the user removes an item from the selected list
- THEN it MUST be removed from the selection state

### Requirement: Object-action modal text MUST be translatable
Every user-visible string rendered by the object-action modal family (`src/modals/object/*.vue`, `src/modals/BulkSyncDialog.vue`) and the ArchiMate import/export settings section (`src/views/settings/sections/ArchiMateImportExport.vue`) MUST be wrapped in `t('stackiq', '…')` with the English literal as the translation key, per ADR-004.
No literal English prose (headings, table headers, button labels, empty-state text, placeholders) MAY be rendered directly in a `<template>` block.

#### Scenario: A Dutch-locale user opens the organisation merge confirmation

<!-- @e2e exclude covered by tests/vitest/dutchModalAndArchimateSettings.spec.js (vitest) — the locale is applied by Nextcloud from the catalogue, so the test reads every string MergeOrganisationConfirmDialog.vue wraps and asserts it has an English entry and a Dutch entry that differs from the English key, naming the few words that are the same in Dutch -->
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
