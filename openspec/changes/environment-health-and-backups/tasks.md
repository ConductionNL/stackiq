# Tasks: environment-health-and-backups

- [x] 1. Register fragment `lib/Settings/register.d/environment-health-and-backups.json`: `environmentCheck`, `availabilityDay`, `backupRun`, back-up policy fields on `environment`, refusal for `self-hosted` (REQ-EHB-001, 003, 005, 006). Test: `tests/Unit/Settings/EnvironmentHealthFragmentTest.php`.
  - Built: fragment with `environmentCheck`, `availabilityDay`, `backupRun` in the stackiq register and the five back-up policy fields on `environment` (0.1.4); `EnvironmentHealthRowGuard` stamps the environment's client on all three and refuses a row for a self-hosted or unknown environment (422); the three schemas follow `environment_staff_groups`. en + nl for the 51 new schema strings (`check:schema-l10n` at baseline 463). Live NC34 + PG16 + OR main 8742ea96: a forged client is replaced by Zuiddrecht's on a check and a back-up run, a back-up run for Veldhuis's self-hosted environment is refused with nothing stored, a 612 GB size and the policy fields store as sent.
- [ ] 2. Read-side stale rule on checks (REQ-EHB-002). Test: `tests/Unit/Service/EnvironmentHealthServiceTest.php`.
- [ ] 3. Daily roll-up job from workplace results to `availabilityDay`, period mean on read (REQ-EHB-003). Test: same suite, the 50-minute case.
- [ ] 4. Deferred incident writer on consecutive failures and recovery (REQ-EHB-004).
- [ ] 5. Environment detail page: health, availability and back-up widgets on `CnDetailPage`.
- [ ] 6. i18n Dutch and English; docs `docs/features/client-environments.md` section health and back-ups.
- [ ] 7. Playwright per scenario; drop each `@e2e exclude` line as its test lands.
