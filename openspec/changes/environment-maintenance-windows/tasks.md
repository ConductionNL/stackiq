# Tasks: environment-maintenance-windows

- [ ] 1. Register fragment `lib/Settings/register.d/environment-maintenance-windows.json`: new optional fields on `maintenanceWindow`, `module` optional when `environment` is set, `client` stamped from the environment (REQ-MSR-005, 006). Test: `tests/Unit/Settings/EnvironmentMaintenanceFragmentTest.php`.
- [ ] 2. Recipient resolver skips windows with an environment (REQ-MSR-006). Test: extend `tests/Unit/EventListener/MaintenanceRecipientsListenerTest.php`.
- [ ] 3. Release plan count and "plan a release for these environments" action (REQ-MSR-007). Test: `tests/Unit/Service/ReleasePlanServiceTest.php`.
- [ ] 4. Deferred `maintenance-completed` event on completion (REQ-MSR-008).
- [ ] 5. Environment detail page: maintenance widget with plan action; i18n Dutch and English; docs section.
- [ ] 6. After design.md Q9: listener on the pipelinq agreement ticket, or a staff field.
- [ ] 7. Playwright per scenario; drop each `@e2e exclude` line as its test lands.
