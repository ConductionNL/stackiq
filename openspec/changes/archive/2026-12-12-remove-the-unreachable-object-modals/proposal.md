# Remove the unreachable object modals

## Why

Playwright coverage (cov-pw-n9, 12 Dec 2026) found that four of the object
modals in `fe-object-modals` cannot be opened from the UI:

- `ViewObject.vue` (REQ-FE-101) renders only for the modal keys
  `viewOrganisatie` and `viewContactpersoon`; nothing in `src/` sets them.
- `MergeObject.vue` (REQ-FE-103) no longer exists. Organisations are merged
  from the organisation page through `OrganisationMergePanel` and
  `MergeOrganisationConfirmDialog` (organisation lifecycle `merge`).
- `MigrationObject.vue` (REQ-FE-104) renders only for `migrationOrganisatie`;
  nothing sets it.
- `UploadObject.vue` renders only for `uploadOrganisatie`; nothing sets it.
  `DownloadObject.vue` (REQ-FE-105) is mounted under the dialog key
  `downloadObject`, which nothing sets, and then also waits for the modal key
  `downloadObject`, so it could never show.

Object detail, files, publishing and editing live on the manifest detail pages
(nextcloud-vue `CnDetailPage`) and the generic `ObjectModal` (REQ-FE-102), which
stays. Wiring the old modals back in would bring back a second, unmaintained
detail screen next to the manifest one, so they are removed with their
requirements.

## What changes

- Delete `ViewObject.vue`, `UploadObject.vue`, `MigrationObject.vue` and
  `DownloadObject.vue`, their mounts in `Modals.vue` and `Dialogs.vue`, and the
  unit tests that only exercised them.
- `modalsSwitch` and `dialogsSwitch` tests assert the old keys render nothing.
- Remove REQ-FE-101, REQ-FE-103, REQ-FE-104 and REQ-FE-105 from
  `fe-object-modals`. REQ-FE-102 and REQ-FE-106..108 are unchanged. The translatable-text
  requirement's merge scenario now names `MergeOrganisationConfirmDialog.vue`.
