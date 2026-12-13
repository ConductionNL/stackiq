# Tasks: environment-maintenance-windows

- [x] 1. Register fragment `lib/Settings/register.d/environment-maintenance-windows.json`: new optional fields on `maintenanceWindow`, `module` optional when `environment` is set, `client` stamped from the environment (REQ-MSR-005, 006). Test: `tests/Unit/Settings/EnvironmentMaintenanceFragmentTest.php`.
  - Built: fragment with the D1 fields; `module` left the main register's required list and is required by if/then only without an environment; `client` stamped from the environment by `MaintenanceEnvironmentClientListener` (a client in the request is overwritten). Version 0.2.0 lives in maintenance-recipient-rules.json, which merges last. Live NC34 + PG16 + OR main 07115ce8: a window on Zuiddrecht's environment without a module saves, with the environment's client although the request named another, and three changes. Note: maintenanceWindow has hardValidation false, so required fields are not refused on save (unchanged by this task).
- [x] 2. Recipient resolver skips windows with an environment (REQ-MSR-006). Test: extend `tests/Unit/EventListener/MaintenanceRecipientsListenerTest.php`.
  - Built: `MaintenanceRecipientsListener` queues nothing for a window with an environment; live: no MaintenanceRecipientsJob for the environment window.
- [ ] 3. Release plan count and "plan a release for these environments" action (REQ-MSR-007). Test: `tests/Unit/Service/ReleasePlanServiceTest.php`.
- [x] 4. Deferred `maintenance-completed` event on completion (REQ-MSR-008).
  - Built: `MaintenanceCompletedEvent` (pure) + `MaintenanceCompletedListener` queue the event through `EnvironmentEventsJob` with the window's client. Live NC34 + PG16 + OR main 07115ce8: Zuiddrecht's window set in progress then completed gives one event 'Release 2026.12 completed: nextcloud 31.0.4 to 32.0.0, ...' at the window's end, and the environment still reads 31.0.4.
- [ ] 5. Environment detail page: maintenance widget with plan action; i18n Dutch and English; docs section.
- [ ] 6. After design.md Q9: listener on the pipelinq agreement ticket, or a staff field.
- [ ] 7. Playwright per scenario; drop each `@e2e exclude` line as its test lands.
