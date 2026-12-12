# Tasks: environment-health-and-backups

- [ ] 1. Register fragment `lib/Settings/register.d/environment-health-and-backups.json`: `environmentCheck`, `availabilityDay`, `backupRun`, back-up policy fields on `environment`, refusal for `self-hosted` (REQ-EHB-001, 003, 005, 006). Test: `tests/Unit/Settings/EnvironmentHealthFragmentTest.php`.
- [ ] 2. Read-side stale rule on checks (REQ-EHB-002). Test: `tests/Unit/Service/EnvironmentHealthServiceTest.php`.
- [ ] 3. Daily roll-up job from workplace results to `availabilityDay`, period mean on read (REQ-EHB-003). Test: same suite, the 50-minute case.
- [ ] 4. Deferred incident writer on consecutive failures and recovery (REQ-EHB-004).
- [ ] 5. Environment detail page: health, availability and back-up widgets on `CnDetailPage`.
- [ ] 6. i18n Dutch and English; docs `docs/features/client-environments.md` section health and back-ups.
- [ ] 7. Playwright per scenario; drop each `@e2e exclude` line as its test lands.
