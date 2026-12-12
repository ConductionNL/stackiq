# Tasks: client-environment-installation

- [ ] 1. Register fragment `lib/Settings/register.d/client-environment-installation.json` with `environment` and `environmentEvent`, authorization on `environment_staff_groups` (REQ-CEI-001, 002, 004, 006). Test: `tests/Unit/Settings/ClientEnvironmentFragmentTest.php`.
- [ ] 2. Admin setting `environment_staff_groups` with its fail mode (empty means administrators only, ADR-102) (REQ-CEI-006).
- [ ] 3. Deferred listener on `object.updated` of `environment` that diffs apps and Nextcloud version into `environmentEvent` rows, stamping `client` from the environment (REQ-CEI-003). Test: `tests/Unit/EventListener/EnvironmentChangeListenerTest.php`.
- [ ] 4. Match `apps[].module` by Nextcloud app id against `module` (REQ-CEI-002).
- [ ] 5. Manifest pages Environments index and detail on `CnIndexPage` and `CnDetailPage` (REQ-CEI-006), after design.md Q6.
- [ ] 6. i18n: Dutch and English for every label (ADR-005).
- [ ] 7. Docs: `docs/features/client-environments.md` with screenshots (ADR-010).
- [ ] 8. Playwright per scenario; drop each `@e2e exclude` line as its test lands.
