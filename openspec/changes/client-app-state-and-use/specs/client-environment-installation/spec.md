## ADDED Requirements

### Requirement: REQ-CEI-010 An installed app says how the client uses it and whether it is in normal use

An installed app line MAY carry `usage` (one short line on what the client uses it for), `state` (`planned` or `trial`, left out for an app in normal use) and `plannedFor` (the day a planned app is expected). The client portal collection of environments SHALL declare `appStore` on its `apps` field with `nextcloudVersion` as the platform, so the portal marks each app against the Nextcloud app store. Board: conduction/PtHome (Je omgeving: state pill and use line per app).

#### Scenario: The portal marks the apps and shows the use line
- **GIVEN** the environment `zuiddrecht.conduction.cloud` on Nextcloud 31.0.4 with Dossiq 2.4.1, whose line says "Zaken en dossiers, 148 gebruikers"
- **WHEN** the client opens Je omgeving on the portal
- **THEN** the portal reads the `clientEnvironments` collection with `appStore` declared, marks Dossiq against the app store, and shows the use line under its name

#### Scenario: A report without the new fields still validates
- **GIVEN** a report whose app lines carry only app id, name, installed version and enabled
- **WHEN** it replaces the app list
- **THEN** the environment saves it, and the portal shows no use line and no planned or trial state
