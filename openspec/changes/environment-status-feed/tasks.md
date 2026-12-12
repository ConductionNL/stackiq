# Tasks: environment-status-feed

- [ ] 1. Integriq flow templates and mappings `lib/Settings/flows/environment-platform-inventory.json`, `environment-instance-inventory.json`, `environment-probe.json`, plus a `connections.json` entry; set-up action in admin settings like the ITSM exchange (REQ-ESF-001, 002). Test: `tests/Unit/Settings/EnvironmentFlowTemplatesTest.php`. Platform template waits on design.md Q4.
  - Flows `environment-instance-inventory.json` (S2), `environment-probe.json` (S3) and `environment-self-hosted-pull.json` (self-hosted pull, coordinator decision D-N2) shipped with `EnvironmentFlowTemplatesTest`; they run on integriq's `nextcloud-instance` and `nextcloud-public` source templates and its `openconnector.source-probe` step (integriq change `environment-status-sources`). Open: the set-up action and the `connections.json` entry, and the platform template (Q4).
- [ ] 2. Freshness stamping and stale limits per source (REQ-ESF-003). Test: `tests/Unit/Service/EnvironmentFreshnessTest.php`.
- [ ] 3. Report endpoint with per-environment hashed token, field whitelist, rate limit and brute-force protection; route in `appinfo/routes.php` with `#[PublicPage]`, `#[NoCSRFRequired]` (REQ-ESF-004). Test: `tests/Unit/Controller/EnvironmentReportControllerTest.php`.
- [ ] 4. Contribution collections for the `client` audience in `lib/Portal/PortalContributionProvider.php` (REQ-ESF-005). Test: extend `tests/Unit/Portal/PortalContributionProviderTest.php`.
- [ ] 5. Listener for `OCA\Keepiq\Event\ClientEnvironmentsRequestedEvent`, registered only when the class exists (REQ-ESF-006). Test: `tests/Unit/EventListener/ClientEnvironmentsListenerTest.php`.
- [ ] 6. Summary endpoint with the group check before the read (REQ-ESF-007). Test: `tests/Unit/Controller/EnvironmentSummaryControllerTest.php`.
- [ ] 7. Docs `docs/features/client-environments.md`: sources, intervals, the self-hosted token; i18n Dutch and English for admin labels.
- [ ] 8. Live set-up against the sources is a human step (no agent touches Nextcloud-base, the cluster or cloud.conduction.nl).
