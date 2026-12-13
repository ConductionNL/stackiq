# Tasks: client-environment-installation

- [x] 1. Register fragment `lib/Settings/register.d/client-environment-installation.json` with `environment` and `environmentEvent`, authorization on `environment_staff_groups` (REQ-CEI-001, 002, 004, 006). Test: `tests/Unit/Settings/ClientEnvironmentFragmentTest.php`.
  - Built: both schemas start at `admin` only (fail closed); task 2 rewrites them to the configured groups. `module.nextcloudAppId` added for task 4. Test name kept; the listener test is `tests/Unit/Service/Environment/EnvironmentChangeDiffTest.php` (the diff is a pure class, the listener only queues `EnvironmentEventsJob`).
- [x] 2. Admin setting `environment_staff_groups` with its fail mode (empty means administrators only, ADR-102) (REQ-CEI-006).
  - Built: `EnvironmentStaffGroups` (unreadable or empty = administrators only; unknown group refused, nothing stored) and admin-only `GET`/`PUT /api/settings/environment-staff-groups` (`EnvironmentController`); saving rewrites read/create/update/delete of `environment` and `environmentEvent`, other actions kept. The register import keeps a stored schema's authorization, so it survives upgrades. The field on the admin settings page belongs with task 6 (labels).
- [x] 3. Deferred listener on `object.updated` of `environment` that diffs apps and Nextcloud version into `environmentEvent` rows, stamping `client` from the environment (REQ-CEI-003). Test: `tests/Unit/EventListener/EnvironmentChangeListenerTest.php`.
- [x] 4. Match `apps[].module` by Nextcloud app id against `module` (REQ-CEI-002).
- [ ] 5. Manifest pages Environments index and detail on `CnIndexPage` and `CnDetailPage` (REQ-CEI-006), after design.md Q6.
- [ ] 6. i18n: Dutch and English for every label (ADR-005).
- [ ] 7. Docs: `docs/features/client-environments.md` with screenshots (ADR-010).
- [ ] 8. Playwright per scenario; drop each `@e2e exclude` line as its test lands.
