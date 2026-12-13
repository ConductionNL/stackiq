# Tasks: environment-status-feed

- [ ] 1. Integriq flow templates and mappings `lib/Settings/flows/environment-platform-inventory.json`, `environment-instance-inventory.json`, `environment-probe.json`, plus a `connections.json` entry; set-up action in admin settings like the ITSM exchange (REQ-ESF-001, 002). Test: `tests/Unit/Settings/EnvironmentFlowTemplatesTest.php`. Platform template waits on design.md Q4.
- [x] 2. Freshness stamping and stale limits per source (REQ-ESF-003). Test: `tests/Unit/Service/EnvironmentFreshnessTest.php`.
  Built: `EnvironmentFreshness` (limits, `stamp()`, read side); the report endpoint (3) and the flow mappings (1) stamp through it.
- [ ] 3. Report endpoint with per-environment hashed token, field whitelist, rate limit and brute-force protection; route in `appinfo/routes.php` with `#[PublicPage]`, `#[NoCSRFRequired]` (REQ-ESF-004). Test: `tests/Unit/Controller/EnvironmentReportControllerTest.php`.
- [ ] 4. Contribution collections for the `client` audience in `lib/Portal/PortalContributionProvider.php` (REQ-ESF-005). Test: extend `tests/Unit/Portal/PortalContributionProviderTest.php`.
- [x] 5. Listener for `OCA\Keepiq\Event\ClientEnvironmentsRequestedEvent`, registered only when the class exists (REQ-ESF-006). Test: `tests/Unit/EventListener/ClientEnvironmentsListenerTest.php`.
  Built: `ClientEnvironmentsListener`, registered by the event's class name (never autoloaded, so without keepiq it never fires). keepiq's event (its client-organisation-scope task 1.1) is not built yet; the listener reads `getClientOrganisationId()` (or `getClientId()`) and answers with `addEnvironment(ref, label)`, and leaves any other shape unanswered (fail closed).
- [x] 6. Summary endpoint with the group check before the read (REQ-ESF-007). Test: `tests/Unit/Controller/EnvironmentSummaryControllerTest.php`.
- [ ] 7. Docs `docs/features/client-environments.md`: sources, intervals, the self-hosted token; i18n Dutch and English for admin labels.
- [ ] 8. Live set-up against the sources is a human step (no agent touches Nextcloud-base, the cluster or cloud.conduction.nl).
