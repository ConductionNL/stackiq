# environment-status-feed specification

## Purpose

Client environment data reaches stackiq through integriq and self-hosted reports, and leaves it through one read surface: portaliq's contribution collections, keepiq's environment event, and launchpad's staff summary.

## ADDED Requirements

### Requirement: REQ-ESF-001 Integriq feeds environments without stackiq holding a credential

Stackiq SHALL ship integriq synchronization templates and mappings for the Argo platform, for operator-run Nextcloud instances and for an HTTP probe, and SHALL let an administrator set them up from stackiq's admin settings by choosing integriq sources. Stackiq SHALL NOT store or send a source credential. A run SHALL match environments on `sourceRef` and update them; a second run SHALL NOT create a duplicate.

#### Scenario: A second inventory run updates
@e2e exclude spec first: server-side flow, covered by the build change's flow template test and a live run recorded in the PR
- **GIVEN** an instance source for `zuiddrecht.conduction.cloud` already synchronised once
- **WHEN** the hourly run reads it again
- **THEN** the same environment is updated and the number of environments is unchanged

### Requirement: REQ-ESF-002 Integriq never writes what staff own, and a new source waits for a client

A feed SHALL NOT write an environment's client, status, package, subscription, support tier or hosting party. An environment first seen by a feed SHALL be created with status `planned` and no client, and SHALL NOT be offered to a portal or to keepiq until staff link a client and set it active.

#### Scenario: A new platform tenant is not shown to anyone
@e2e exclude spec first: no build yet, the build change adds the e2e test and drops this line
- **GIVEN** a platform tenant stackiq has not seen before
- **WHEN** the inventory run reads it
- **THEN** a planned environment without a client is created, and no portal collection and no keepiq answer contains it

### Requirement: REQ-ESF-003 Every source has an interval, and late data reads as stale

Stackiq SHALL stamp each write with the time and the source, and SHALL answer data older than its stale limit (inventory 120 minutes, checks 10 minutes, back-up runs 26 hours, self-hosted reports 8 days) as stale with its last time. A consumer SHALL be able to tell stale from current on every row.

#### Scenario: The instance stops answering
@e2e exclude spec first: read-side rule, covered by the build change's unit test
- **GIVEN** the last inventory of Zuiddrecht at 08.00
- **WHEN** a portal reads it at 10.30
- **THEN** the row says stale, last read 08.00

### Requirement: REQ-ESF-004 A self-hosted client reports its versions with a token

Stackiq SHALL accept `POST /apps/stackiq/api/environments/report` without a Nextcloud session only with a valid per-environment token, checked before the body is read. For a self-hosted environment it SHALL store only the Nextcloud version and a list of apps with id, version and enabled; for an instance environment it SHALL store only a back-up result (kind, start, end, result, size). Board: conduction/PtHomeMkb ("cloud.veldhuis.nl · Nextcloud 31.0.4", "Pipelinq v1.5.2 Update klaar").

#### Scenario: Veldhuis reports
@e2e exclude spec first: API-only endpoint, covered by the build change's controller test and a Newman call
- **GIVEN** Veldhuis's environment with a token
- **WHEN** its instance posts Nextcloud 31.0.4 and Pipelinq 1.5.2 with that token
- **THEN** the environment holds those versions and the report time

#### Scenario: An AIO instance reports its back-up
@e2e exclude spec first: API-only endpoint, covered by the build change's controller test
- **GIVEN** an instance environment whose back-up integriq cannot read, with a token
- **WHEN** a script on the box posts a succeeded daily back-up with that token
- **THEN** a back-up run is stored and the environment's back-up check reads ok, and before the first report the back-up reads unknown

### Requirement: REQ-ESF-004-b The report token is kept secret and guessing it is slowed down

Stackiq SHALL store a report token hashed and show it to staff once. It SHALL rate-limit reports per environment and SHALL apply Nextcloud's brute-force protection to failed tokens. Consumer: the self-hosted client of conduction/PtHomeMkb.

#### Scenario: A wrong token changes nothing
@e2e exclude spec first: API-only endpoint, covered by the build change's controller test
- **GIVEN** any environment
- **WHEN** a report arrives with a token that matches none
- **THEN** the answer is 401, nothing is stored, and the failure counts for brute-force protection

### Requirement: REQ-ESF-005 The portal reads environment data scoped to the client of the signed-in person

Stackiq's portal contribution SHALL declare its environment collections for the `client` audience, each with `scopeClaim` `pipelinq.clientId` on the field `client` and a field whitelist. Environments that are planned or retired SHALL be left out. The collection list is in design.md. Consumer: portaliq. Boards: conduction/PtEnvironment, conduction/PtHome, commonground/PtEnvironment, commonground/PtStart.

#### Scenario: Fatima reads only Zuiddrecht
@e2e exclude spec first: no build yet, the build change adds the e2e test and drops this line
- **GIVEN** Fatima's portal account carries the pipelinq client id of Gemeente Zuiddrecht
- **WHEN** the portal reads `clientEnvironments` for her
- **THEN** it returns `zuiddrecht.conduction.cloud` and no environment of another client

#### Scenario: A person without the claim reads nothing
@e2e exclude spec first: fail-closed contract, covered by portaliq's claim-resolution suite
- **GIVEN** a portal account without a pipelinq client id
- **WHEN** the portal reads any environment collection
- **THEN** it returns zero rows

#### Scenario: The commonground portal does not name the host
@e2e exclude spec first: no build yet, the build change adds the e2e test and drops this line
- **GIVEN** Noorderwaard's environment with a hosting party recorded
- **WHEN** Sanne opens the environment page on mijn.commonground.nu
- **THEN** she sees the location "Nederland" and no hosting party name

### Requirement: REQ-ESF-006 Stackiq answers keepiq with the environments of a client

When keepiq dispatches `ClientEnvironmentsRequestedEvent` with a client organisation id, stackiq SHALL answer one row `{ref, label}` per environment of that client with status active or suspended, `ref` being the environment id and `label` its address. Stackiq SHALL register the listener only when the event class exists. Board: conduction/CnKqHandover ("Omgeving").

#### Scenario: Noor hands over to Zuiddrecht
@e2e exclude spec first: in-process event, covered by the build change's listener test
- **GIVEN** Gemeente Zuiddrecht has the active environment `zuiddrecht.conduction.cloud` and a retired one
- **WHEN** keepiq asks the environments of Gemeente Zuiddrecht
- **THEN** stackiq answers one row with label `zuiddrecht.conduction.cloud`

### Requirement: REQ-ESF-007 Staff read a summary of all client environments

Stackiq SHALL serve `GET /apps/stackiq/api/environments/summary` with the number of active environments, the mean availability over 30 days with the number of environments counted and stale, and the release plans. Consumer: launchpad. Board: conduction/LpToday (Upgrades gepland, Uptime klanten).

#### Scenario: Noor's dashboard reads the summary
@e2e exclude spec first: API-only endpoint, covered by the build change's controller test
- **GIVEN** 31 active hosted environments and 12 planned for release 2026.12
- **WHEN** Noor, in the staff group, reads the summary
- **THEN** it answers 31 environments, release 2026.12 at 12 of 31, and the 30-day mean with its counts

### Requirement: REQ-ESF-007-b The summary lists installations, clients and upcoming windows

The summary SHALL also answer app installations per day over the last 7 days, per client the apps, users and next window, and the windows starting in the next 7 days. Consumer: launchpad. Board: conduction/LpToday (Installaties deze week, Mijn klanten, Installatie Dossiq bij Zuiddrecht).

#### Scenario: An installation shows on its day
@e2e exclude spec first: API-only endpoint, covered by the build change's controller test
- **GIVEN** Dossiq installed on Zuiddrecht's environment on Friday and a window there on Friday 14:00
- **WHEN** Noor reads the summary that week
- **THEN** Friday counts one installation and the window is listed under the next 7 days

### Requirement: REQ-ESF-007-c Only staff read the summary

Stackiq SHALL serve the summary only to members of `environment_staff_groups` and SHALL check that before any read. Consumer: launchpad, board conduction/LpToday.

#### Scenario: A user outside the staff groups is refused
@e2e exclude spec first: API-only endpoint, covered by the build change's controller test
- **GIVEN** a Nextcloud user not in `environment_staff_groups`
- **WHEN** the user calls the summary
- **THEN** the answer is 403 and no environment is read
