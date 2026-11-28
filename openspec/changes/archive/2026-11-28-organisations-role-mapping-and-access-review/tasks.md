# Tasks: organisations-role-mapping-and-access-review

## Implementation tasks

### Task 1: Add the role map and its admin settings
- **spec_ref**: openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-001-a-nextcloud-admin-shall-map-each-catalogue-role-onto-groups-of-their-choice
- **files**: `lib/Service/RoleGroupMap.php`, `lib/Service/SettingsService.php`, `lib/Controller/SettingsController.php`, `src/views/settings/sections/UserGroupsConfiguration.vue`, `src/store/modules/settings.js`, `tests/Unit/Service/RoleGroupMapTest.php`, `tests/Unit/Controller/SettingsControllerUserGroupsTest.php`, `l10n/en.json`, `l10n/nl.json`
- **acceptance_criteria**:
  - GIVEN no saved mapping WHEN the map is read THEN each of the six roles has its lower-case role group and no source groups, and the four organisation types have their default roles on the English enum
  - GIVEN an admin WHEN they save Gebruik-beheerder onto Inkoop and an interval of 180 days THEN the config returns both
  - GIVEN a non-admin WHEN they read or write the config THEN they get 403
- [x] Implement
- [x] Test (PHPUnit tests/Unit/Service/RoleGroupMapTest.php and tests/Unit/Controller/SettingsControllerUserGroupsTest.php)

### Task 2: Keep role groups in step and fix the two broken paths
- **spec_ref**: openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
- **files**: `lib/Service/RoleGrantSync.php`, `lib/Service/Stackiq/GroupHandler.php`, `lib/Service/Stackiq/ContactPersonHandler.php`, `tests/Unit/Service/RoleGrantSyncTest.php`
- **acceptance_criteria**:
  - GIVEN roles from the contact person, a mapped group and the organisation type WHEN rolesFor() runs THEN it returns their union, compared without regard to case
  - GIVEN a person who no longer derives a role WHEN the sync runs THEN they leave that role group and keep every non-role group
  - GIVEN a Supplier contact without roles WHEN their account is created THEN they are in aanbod-beheerder
  - GIVEN the old updateGemeenteGroups() WHEN the code is searched THEN it is gone
- [x] Implement
- [x] Test (PHPUnit tests/Unit/Service/RoleGrantSyncTest.php)

### Task 3: Run the sync at sign-in, on changes and nightly, after a safe upgrade
- **spec_ref**: openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
- **files**: `lib/EventListener/RoleGrantLoginListener.php`, `lib/BackgroundJob/RoleGrantSyncJob.php`, `lib/Repair/SeedRolesFromGroups.php`, `lib/AppInfo/Application.php`, `appinfo/info.xml`, `tests/Unit/Repair/SeedRolesFromGroupsTest.php`, `tests/Unit/BackgroundJob/RoleGrantSyncJobTest.php`
- **acceptance_criteria**:
  - GIVEN a real UserLoggedInEvent WHEN the listener runs THEN the user is synced
  - GIVEN a current role group member without the role WHEN the repair step runs THEN the role is written onto their contact person and logged
  - GIVEN many users WHEN the nightly job runs THEN it works in bounded batches
- [x] Implement
- [x] Test (PHPUnit tests/Unit/Repair/SeedRolesFromGroupsTest.php and tests/Unit/BackgroundJob/RoleGrantSyncJobTest.php)

### Task 4: Add the review fields and the review endpoints
- **spec_ref**: openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-004-a-reviewer-shall-confirm-or-withdraw-a-persons-access-and-the-decision-shall-be-recorded
- **files**: `lib/Settings/register.d/organisations-role-mapping-and-access-review.json`, `lib/Controller/AccessReviewController.php`, `appinfo/routes.php`, `tests/Unit/Controller/AccessReviewControllerTest.php`, `tests/Unit/Settings/AccessReviewDeclarationTest.php`
- **acceptance_criteria**:
  - GIVEN the merged register WHEN contactPerson is read THEN it has accessReviewedAt and accessReviewedBy and a higher version
  - GIVEN a functional administrator WHEN they list their own organisation THEN each row carries roles with sources, last sign-in, enabled, reviewed at and by, and due
  - GIVEN another organisation WHEN they list it THEN they get 403, and a Nextcloud admin gets 200
  - GIVEN their own contact person WHEN they confirm it THEN the endpoint refuses
- [x] Implement
- [x] Test (PHPUnit tests/Unit/Controller/AccessReviewControllerTest.php and tests/Unit/Settings/AccessReviewDeclarationTest.php)

### Task 5: Add the Access review page under Organisations
- **spec_ref**: openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-003-a-functional-administrator-shall-review-the-access-of-their-organisations-people
- **files**: `src/manifest.d/organisations-role-mapping-and-access-review.json`, `src/menu-layout.json`, `src/views/access/AccessReviewView.vue`, `src/customComponents.js`, `lib/Controller/DashboardController.php`, `tests/vitest/accessReviewView.spec.js`, `l10n/en.json`, `l10n/nl.json`
- **acceptance_criteria**:
  - GIVEN a functional administrator WHEN they open Organisations THEN Access review is a child entry, and a regular user does not see it
  - GIVEN a due row WHEN Keep access is chosen THEN the row shows today and the reviewer, and is no longer due
  - GIVEN a role from a mapped group WHEN the row renders THEN it names the group and offers no Remove role for it
  - GIVEN a Nextcloud admin WHEN the page renders THEN it offers an organisation picker and Disable account
- [x] Implement
      2026-11-17: the permission list is built here, since the other change has not built it yet. `ShellPermissions` gives every signed-in user `user` (the shell shows every entry when the list is empty), Nextcloud admins `admin`, and admins plus `functioneel-beheerder`/`organisatie-beheerder` members `access.review`. `DashboardController` hands it to the shell as initial state `permissions`, and `App.vue` reads it, falling back to `OC.currentUser.permissions`. PHPUnit: `ShellPermissionsTest`, `DashboardControllerContractTest::testPageProvidesTheUsersPermissionList`.
      Built: the page fragment, the menu entry under Organisations with `permission: access.review`, `AccessReviewView` (registered in `src/customComponents.js`), its icon, and the English and Dutch strings. Left: `access.review` in the shell's permission list (`DashboardController`), which `operations-sync-status-and-progress` introduces and is not built yet; until it is, the entry shows for everyone and the endpoint refuses anyone but admins and the organisation's functional administrators.
- [x] Test (vitest tests/vitest/accessReviewView.spec.js and Playwright tests/e2e/spec-coverage/access-review.spec.ts) (e2e written, runs in nightly; not verified on a live instance)
      vitest done (9 tests); the Playwright spec needs a live instance.
      2026-11-17, written: `tests/e2e/spec-coverage/access-review.spec.ts` (two never-reviewed colleagues listed as due, Keep access makes a row current by the reviewer, Remove role takes Gebruik-beheerder from the row, the contact person and the group, a regular user's menu has no Access review). Not run against a live instance yet.

### Task 6: Seed review dates and document both features
- **spec_ref**: openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-003-a-functional-administrator-shall-review-the-access-of-their-organisations-people
- **files**: `lib/Settings/stackiq_mock_register.json`, `docs/features/role-mapping-and-access-review.md`
- **acceptance_criteria**:
  - ~~GIVEN a fresh demo import WHEN the Access review page opens THEN it shows one current and two due rows~~ (dropped 28 Nov 2026, FINISH-ORDER.md DECISIONS option (a): a demo import must not create accounts; the resolved review dates stay, the review is verified by access-review.spec)
  - GIVEN the docs WHEN a reader opens the feature page THEN it explains role groups, mapped groups and the review with screenshots, and points SAML and OpenID Connect users to OpenRegister's derived grants
- [x] Implement
      Built: `accessReviewedAt` on the first two demo contact persons as `-P7D` and `-P14M`, resolved against the import date by `RelativeDemoDates` in `DemoDataService` (the third has none), and `docs/features/role-mapping-and-access-review.md`. Screenshots done 25 Nov (role-mapping.png, access-review.png in the docs page, captured by tests/e2e/docs/screenshots.spec.ts). Left: the demo contact persons have no accounts, so whether the page shows the three rows needs that live check too.
      Live check 28 Nov 2026 (NC 34.0.6, PostgreSQL 16, PHP 8.4, OpenRegister main c5e58018; setup wizard Load "Example data", 178 objects): the review dates land resolved (contact person 1 `accessReviewedAt` 7 days before the import, 2 fourteen months before, 3 empty), but all three demo contact persons have an empty `organization` and no `username`. `AccessReviewController::rows()` lists only the people of the picked organisation who have a Nextcloud account, so on a fresh demo import the Access review page shows no rows for any organisation, not one current and two due. Getting three rows needs the demo import to attach the people to a demo organisation and to Nextcloud accounts. Creating accounts from a demo import is an access decision, queued for Ruben in COORDINATOR-QUEUE (28 Nov). Until he decides, this task stays open; the review itself is verified live by access-review.spec 4/4, which seeds its own people with accounts.
- [x] Test (Playwright tests/e2e/spec-coverage/role-mapping.spec.ts and tests/e2e/spec-coverage/access-review.spec.ts against the demo data)
      Live 25 Nov 2026, late (NC 34.0.6, PostgreSQL 16, OpenRegister main with openregister#11305): role-mapping.spec 1/1, access-review.spec 4/4. Spec fixes: rows are named by the account (contactPerson has no name fields); the review organisation is a Supplier, so Gebruik-beheerder comes only from the contact person; the regular user signs in through the login form and the Organisations group is opened before the missing entry is asserted; the role-mapping member gets a contact person (the sync leaves accounts without one alone) and the mapping is restored from config.roleMapping. Both specs seed their own people rather than read the demo data (the demo contact persons have no accounts).
  - Live run 25 Nov 2026 (sandbox Nextcloud 34, OpenRegister main), both specs red at first. Fixed: the User Groups Configuration CSS hid every tab panel, so the Role mapping table never showed; the Access review picker offered no organisations on a page opened from a link; the specs looked for a `tab` role and matched options by accessible name (the picker's highlight splits it). Still red, for the next run: role-mapping times out waiting for the mapped member to land in `gebruik-beheerder` after Save User Groups (30 s poll); access-review's seeded colleagues have no row, because the spec seeds `firstName`/`lastName`/`username` on `contactPerson`, which the live schema does not declare (OpenRegister discards them).
      25 Nov 2026, later: contactPerson now declares `username` (create/update admin-only, per Ruben's decision of 25 Nov) and the contact person sync writes it as a system save (#2256), so RoleGrantSync and the access review can find accounts again. Both specs still need a live re-run; access-review.spec should seed `username` as an admin and drop `firstName`/`lastName`.
      2026-11-17, written: `tests/e2e/spec-coverage/role-mapping.spec.ts` (an admin maps Gebruik-beheerder onto a seeded Inkoop group and its member lands in `gebruik-beheerder`; only the role mapping is restored afterwards). The access-review spec seeds its own rows rather than reading the demo data, because the demo contact persons have no accounts. Not run live yet.

## Verification

- `openspec validate organisations-role-mapping-and-access-review --type change --strict`
- PHPUnit: tests/Unit/Service/RoleGroupMapTest.php, tests/Unit/Controller/SettingsControllerUserGroupsTest.php, tests/Unit/Service/RoleGrantSyncTest.php, tests/Unit/Repair/SeedRolesFromGroupsTest.php, tests/Unit/BackgroundJob/RoleGrantSyncJobTest.php, tests/Unit/Controller/AccessReviewControllerTest.php, tests/Unit/Settings/AccessReviewDeclarationTest.php
- vitest: tests/vitest/accessReviewView.spec.js
- Playwright: tests/e2e/spec-coverage/role-mapping.spec.ts and tests/e2e/spec-coverage/access-review.spec.ts
- Docs in docs/features/role-mapping-and-access-review.md with screenshots (ADR-010)
- English and Dutch strings for the roles, the mapping table, the page, its states and actions (ADR-005)
