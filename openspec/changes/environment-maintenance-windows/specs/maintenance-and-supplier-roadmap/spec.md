# maintenance-and-supplier-roadmap delta

## ADDED Requirements

### Requirement: REQ-MSR-005 The operator plans a maintenance window on one client environment

Stackiq SHALL let staff plan a maintenance window on one client environment with a start and end, the release, what changes per app or Nextcloud from one version to the next, the downtime in minutes and a runbook link. The window SHALL carry the environment's client. A product window without an environment SHALL keep working as before. Board: conduction/PtEnvironment (Onderhoudsvenster, "Lees het draaiboek").

#### Scenario: Noor plans Zuiddrecht's upgrade
@e2e exclude spec first: no build yet, the build change adds the e2e test and drops this line
- **GIVEN** Zuiddrecht's environment on Nextcloud 31.0.4 with Dossiq 2.4.1 and OpenRegister 3.1.0
- **WHEN** Noor plans a window on 18 December 20:00 to 22:00, release 2026.12, Nextcloud to 32, Dossiq to 2.5.0, OpenRegister to 3.2.0, downtime 15 minutes, with a runbook link
- **THEN** the window is stored as planned for client Gemeente Zuiddrecht with those three changes

#### Scenario: A product window still needs no environment
@e2e tests/e2e/workflows/maintenance.spec.ts
- **GIVEN** a supplier of product X
- **WHEN** the supplier saves a window on X without an environment
- **THEN** the window is stored as before and REQ-MSR-003 notifies the usage owners

### Requirement: REQ-MSR-005-b An environment window records when the test environment got the update

An environment window SHALL hold the date its test environment received the same versions, so the client can check their connections first. Board: commonground/PtEnvironment (Update gepland: "Je testomgeving draait al op 33.0.2 sinds 13 december"), commonground/PtStart (Volgende update).

#### Scenario: The test environment went first
@e2e exclude spec first: no build yet, the build change adds the e2e test and drops this line
- **GIVEN** Noorderwaard's window for Nextcloud 33.0.1 to 33.0.2 on 20 December
- **WHEN** staff record that the test environment runs 33.0.2 since 13 December
- **THEN** the window holds 13 December as its test date

### Requirement: REQ-MSR-006 An environment window records the client's answer through a ticket

An environment window SHALL hold an agreement state (`not-asked`, `awaiting`, `agreed`, `move-requested`), who agreed and when, and the pipelinq ticket that carries the answer. The window's date SHALL change only by staff. The usage-owner notifications of REQ-MSR-003 SHALL NOT fire for an environment window. Board: commonground/PtEnvironment (Akkoord, Verplaatsen), conduction/PtEnvironment (Verzet).

#### Scenario: Sanne asks to move the update
@e2e exclude spec first: no build yet, the build change adds the e2e test and drops this line
- **GIVEN** Noorderwaard's window on Saturday 20 December 02.00 awaits agreement
- **WHEN** a ticket from Sanne asking to move it is linked to the window
- **THEN** the window reads `move-requested` with that ticket, and keeps 20 December until staff change it

#### Scenario: No usage owner is notified for an environment window
@e2e exclude spec first: recipient resolver, covered by the build change's unit test
- **GIVEN** a window on Zuiddrecht's environment that changes Dossiq
- **WHEN** it is saved
- **THEN** no owner of a Dossiq usage receives a notification

### Requirement: REQ-MSR-007 Staff see how many environments have planned a release

Stackiq SHALL answer per release the number of active environments that are not self-hosted with a window of that release that is planned, in progress or completed, against the number of such environments. Staff SHALL be able to create the windows of one release for several environments in one action. Board: conduction/LpToday (Upgrades gepland: "12 van 31, release 2026.12, voor de kerst").

#### Scenario: Twelve of thirty-one planned
@e2e exclude aggregate over 31 environments: tests/Unit/Service/Environment/ReleasePlanServiceTest.php; the endpoint was checked live
- **GIVEN** 31 active hosted environments, 12 of them with a planned window of release 2026.12
- **WHEN** staff read the release plan of 2026.12
- **THEN** the answer is 12 of 31

### Requirement: REQ-MSR-008 A completed environment window is logged

When an environment window is set to completed, stackiq SHALL write a `maintenance-completed` event on the environment naming the release and the changes. It SHALL NOT change the environment's inventory; the next inventory report does. Board: conduction/PtEnvironment (Laatste wijzigingen).

#### Scenario: The upgrade completes
@e2e exclude deferred job: tests/Unit/Service/Environment/MaintenanceCompletedEventTest.php; a browser cannot run the background job; verified live in the build PR
- **GIVEN** Zuiddrecht's window of 18 December in progress
- **WHEN** Noor sets it to completed
- **THEN** the change log holds a `maintenance-completed` event of 18 December naming release 2026.12, and the stored Nextcloud version is unchanged until the next report
