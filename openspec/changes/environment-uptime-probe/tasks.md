# Tasks: environment-uptime-probe

- [ ] 1. Schema: `clientEnvironment.probe` object, `kind` += `website`, `source` += `probe` in `lib/Settings/register.d/` (REQ-EUP-001). Test: register validation (`npm run check:registers` equivalent in this repo) and a schema unit test.
- [x] 2. `ProbeExpectation` (pure): evaluates status, keyword, JSON path, the `status.php` default and the maintenance warning; returns state + text (REQ-EUP-001, 002). Test: `tests/Unit/Service/Environment/ProbeExpectationTest.php`.
  Built: `resolve()` fills the defaults (status 200; a `/status.php` URL expects installed true, maintenance false), `judge()` gives ok / warning / failed with the first failed expectation as text. 9 tests.
- [x] 3. `ProbeAddressGuard`: https only unless allowed, refuses private, loopback and link-local resolutions (REQ-EUP-001, D6). Test: `tests/Unit/Service/Environment/ProbeAddressGuardTest.php`.
  Built: `refusal(url, schemes)` answers null or 'not a web address' / 'only https' / 'host does not resolve' / 'private address' (every A and AAAA record checked; IPv6 link-local and unique-local included). 5 tests.
- [ ] 4. `ProbeRunner` + `EnvironmentProbeJob` (TimedJob 60 s, due selection oldest first, 20 per run, concurrency 5, 10 s timeout, user agent) writing the workplace check through the existing save path; skip environments with a set-up integriq probe flow (REQ-EUP-002, D2-D4). Tests: `ProbeRunnerTest` (scheduling, paused, two-failure incident through `IncidentTransition`, recovery), register the job in `JobRegistrar`.
- [ ] 5. `EnvironmentProbeImport` + `occ stackiq:environment:import-probes <file> [--dry-run]` + `POST /api/environments/probes/import` (admin only) (REQ-EUP-003, D5). Tests: `EnvironmentProbeImportTest` (create, update, unchanged, refused row), controller test for the admin check.
- [ ] 6. UI: probe state on the environment page and in "Omgevingen met storing" (paused shown as paused). Test: vitest spec.
- [ ] 7. i18n en + nl for the new labels; docs `docs/features/client-environments.md` section "Uptime probes" with the import format and a screenshot.
- [ ] 8. Live NC35 run: two probes (one at a 200, one at a 500) showing ok, down and an incident; recorded in the PR. Then the beta release (bump PR, published GitHub release).
