# client-environment-installation Specification

## Purpose

Stackiq records each client's Nextcloud environment: which one it is, where it runs, what runs on it, which client it belongs to, and every change to its apps and version. Owner decision by Ruben, 12 Dec 2026. Synced from the change client-environment-installation.

## Requirements

### Requirement: REQ-CEI-001 An environment is recorded with its client, address, kind and hosting

Stackiq SHALL record a client environment as an `environment` object with its address, its other addresses, its test address, its kind (`platform`, `instance` or `self-hosted`), its hosting party and location, its package and support tier, the date the organisation became a client, and the pipelinq client it belongs to. An active environment SHALL NOT be saved without a client. Board: conduction/PtEnvironment (Nextcloud, Host, Pakket, Klant sinds), commonground/PtEnvironment (heading line).

#### Scenario: Staff records Zuiddrecht's environment
@e2e tests/e2e/spec-coverage/client-environments.spec.ts 'the Environments page lists Zuiddrecht under its client as active'
- **GIVEN** the pipelinq client Gemeente Zuiddrecht
- **WHEN** Noor saves an environment `zuiddrecht.conduction.cloud` of kind `instance`, host Procolix in `NL`, package "Common Ground+ met SLA Plus", client since 14 March 2024, client Gemeente Zuiddrecht
- **THEN** the Environments page lists it under Gemeente Zuiddrecht with status active

#### Scenario: An active environment without a client is refused
@e2e exclude schema validation: tests/Unit/Settings/ClientEnvironmentFragmentTest.php (the if/then rule); verified live in stackiq#2681
- **GIVEN** an environment payload with status active and no client
- **WHEN** it is saved
- **THEN** OpenRegister refuses it and names the missing client

### Requirement: REQ-CEI-002 An environment holds its Nextcloud version and its apps with installed versions

The environment SHALL hold its Nextcloud version and edition and a list of installed apps, each with app id, name, installed version, whether it is enabled, and the catalogue application it matches by Nextcloud app id when the catalogue has one. The list SHALL be replaced as a whole on each report. Board: conduction/PtEnvironment (table Apps: App, Versie), conduction/PtHome (Je omgeving), conduction/PtHomeMkb (Je apps van Conduction), commonground/PtEnvironment (Aan in je omgeving).

#### Scenario: A report sets the app list
@e2e tests/e2e/spec-coverage/client-environments.spec.ts 'a report sets exactly the apps it names, with their versions'; the link to each catalogue application is tests/Unit/Service/Environment/EnvironmentEventWriterTest.php::testLinkModulesSavesTheLinkedApps (phpunit)
- **GIVEN** the environment `zuiddrecht.conduction.cloud`
- **WHEN** a report names Nextcloud 31.0.4 Enterprise with Dossiq 2.4.1, OpenRegister 3.1.0 and Filinq 1.8.2
- **THEN** the environment holds exactly those three apps with those versions, each linked to its catalogue application

### Requirement: REQ-CEI-003 Every change to apps or version becomes an environment event

When the stored app list or Nextcloud version of an environment changes, stackiq SHALL write one `environmentEvent` per difference: an app installed, updated or removed, or Nextcloud updated, with the old and new version and the time. The event SHALL carry the environment's client. Writing the events SHALL run deferred, outside the write that changed the environment. Board: conduction/PtEnvironment (Laatste wijzigingen: "Filinq 1.8.2 geïnstalleerd, 5 december").

#### Scenario: An update is logged
@e2e exclude deferred job: tests/Unit/Service/Environment/EnvironmentChangeDiffTest.php; a browser cannot run the background job; verified live in stackiq#2681
- **GIVEN** Filinq 1.8.1 on Zuiddrecht's environment
- **WHEN** a report on 5 December names Filinq 1.8.2
- **THEN** one event of type `app-updated` records Filinq from 1.8.1 to 1.8.2 on 5 December for client Gemeente Zuiddrecht

#### Scenario: An unchanged report writes no event
@e2e exclude deferred job: tests/Unit/Service/Environment/EnvironmentChangeDiffTest.php; a browser cannot run the background job; verified live in stackiq#2681
- **GIVEN** an environment whose report names the same apps and versions as stored
- **WHEN** the report is saved
- **THEN** no event is written

### Requirement: REQ-CEI-004 An environment holds what the client uses and how it signs in

The environment SHALL hold storage in use, users in total, users active in the last 30 days, the end date of its certificate, its identity provider, how groups are synchronised and whether administrators need a second step. Contracted storage and licences SHALL NOT be stored here; they belong to the client's subscription. Board: conduction/PtEnvironment (Opslag "612 GB van 1 TB", Gebruikers "212 van 250 licenties"), commonground/PtEnvironment (Domein en inloggen).

#### Scenario: In-use numbers sit on the environment, contracted numbers do not
@e2e tests/e2e/spec-coverage/client-environments.spec.ts 'the environment returns what is in use and no contracted numbers'; the schema side is tests/Unit/Settings/ClientEnvironmentFragmentTest.php::testInUseNumbersOnlyNoContractedOnes (phpunit)
- **GIVEN** a report of 612 GB in use, 212 users and 188 active in 30 days
- **WHEN** the environment is read
- **THEN** it returns those three numbers and no contracted storage or licence count

### Requirement: REQ-CEI-005 A self-hosted environment holds only what its client reports

An environment of kind `self-hosted` SHALL hold its address, its Nextcloud version and its apps, and SHALL leave hosting party, back-up, health and maintenance empty. Board: conduction/PtHomeMkb ("eigen beheer", "cloud.veldhuis.nl · Nextcloud 31.0.4").

#### Scenario: Veldhuis reports its own versions
@e2e tests/e2e/spec-coverage/client-environments.spec.ts 'a self-hosted environment holds its versions and no hosting party'; the report path is tests/Unit/Controller/EnvironmentReportControllerTest.php::testVeldhuisReports and ::testAReportFromASelfHostedClientLeavesTheHostingPartyEmpty (phpunit)
- **GIVEN** Veldhuis Engineering hosts `cloud.veldhuis.nl` itself
- **WHEN** its report names Nextcloud 31.0.4 and Pipelinq 1.5.2
- **THEN** the environment holds those versions and no hosting party

### Requirement: REQ-CEI-006 Staff see and edit environments, nobody else reads them directly

Stackiq SHALL show an Environments page listing every environment with client, address, kind, Nextcloud version, status and last report, and a detail page with its apps and events. Only members of the groups in the admin setting `environment_staff_groups` SHALL read or write environments and events through OpenRegister. Clients SHALL read them only through the portal contribution. An empty setting SHALL mean only administrators.

#### Scenario: A user outside the staff groups is refused
@e2e exclude RBAC needs a second signed-in user: tests/Unit/Service/Environment/EnvironmentStaffGroupsTest.php; verified live in stackiq#2681
- **GIVEN** a Nextcloud user not in `environment_staff_groups`
- **WHEN** the user lists environments through the objects API
- **THEN** the call returns no environment

#### Scenario: A retired environment keeps its history
@e2e tests/e2e/spec-coverage/client-environments.spec.ts 'a retired environment still lists its changes'
- **GIVEN** an environment with events, set to retired
- **WHEN** Noor opens it
- **THEN** its events are still listed, and the status shows retired
