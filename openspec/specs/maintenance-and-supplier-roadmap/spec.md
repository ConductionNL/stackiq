# maintenance-and-supplier-roadmap Specification

## Purpose
Organisations follow the maintenance suppliers plan on the products they use, and read each supplier's roadmap and planned releases. Matrix rows `stackiq:life-maintenance-window` and `stackiq:mkt-supplier-roadmap`.

## Requirements

### Requirement: REQ-MSR-001 A supplier announces planned maintenance on a product

A supplier SHALL record a maintenance window on its own product with a title, a start and an end, the expected impact and a status that moves from planned to in progress to completed, or to cancelled.

#### Scenario: A supplier announces a maintenance window
@e2e tests/e2e/workflows/maintenance.spec.ts

- **GIVEN** a supplier of product X
- **WHEN** the supplier opens the page of X, clicks Add under Planned maintenance and saves a window next Saturday 08:00 to 12:00 with impact unavailable
- **THEN** the Planned maintenance section of X lists the window as planned

### Requirement: REQ-MSR-002 Organisations that use a product see its planned maintenance

The product page SHALL list its maintenance windows, and the dashboard SHALL list the planned windows of the next 30 days for products the user's organisation uses.

#### Scenario: A municipality sees the window on its dashboard
@e2e tests/e2e/workflows/maintenance.spec.ts

- **GIVEN** a municipality with a usage of product X and a planned window on X next Saturday
- **WHEN** its information manager opens the dashboard
- **THEN** the Planned maintenance widget lists X with next Saturday's window and impact unavailable

### Requirement: REQ-MSR-003 The owners of every usage are notified

When a supplier announces a window, stackiq SHALL notify the business and technical owners of every usage of the product, and SHALL remind them a day before the window starts while it is still planned. Only the product's own supplier (the organisation named as its provider) or a catalogue administrator SHALL reach those owners; a product that names no provider SHALL be announced by a catalogue administrator only, and a refused window SHALL hold no owners to notify.

#### Scenario: Owners get the announcement
@e2e exclude Delivered by OpenRegister's notification engine; tests/Unit/EventListener/MaintenanceRecipientsListenerTest.php asserts the resolved owners and tests/Unit/Settings/MaintenanceRoadmapFragmentTest.php the rules.

- **GIVEN** two municipalities use product X and both usages have a business owner
- **WHEN** the supplier announces a window on X
- **THEN** both business owners receive a Nextcloud notification naming X and the window

#### Scenario: Another supplier cannot reach the owners
@e2e exclude Authorisation in the background job and the register; tests/Unit/EventListener/MaintenanceRecipientsListenerTest.php asserts the refusal and tests/Unit/Settings/MaintenanceRecipientRulesTest.php the field rules.

- **GIVEN** product X supplied by organisation A, and a supplier of organisation B
- **WHEN** the supplier of B announces a window on X, or writes the owners to notify on a window itself
- **THEN** no owner of a usage of X receives a notification

### Requirement: REQ-MSR-004 A product page shows the supplier's roadmap

The product page SHALL show the supplier's roadmap statement and the product's versions on a timeline, planned versions first, and the Module versions list SHALL filter on planned releases. A supplier SHALL release a planned version from its page through the version lifecycle.

#### Scenario: A buyer reads what ships next
@e2e tests/e2e/workflows/maintenance.spec.ts

- **GIVEN** product X with a roadmap statement and version 3.0 in development with a planned date in March
- **WHEN** a municipal buyer opens the page of X
- **THEN** the roadmap shows the statement and version 3.0 in March on the timeline

#### Scenario: A supplier releases the planned version
@e2e tests/e2e/workflows/maintenance.spec.ts

- **GIVEN** version 3.0 of product X in development
- **WHEN** the supplier opens the version and clicks Release
- **THEN** its status reads in use

### Requirement: REQ-MSR-005 The operator plans a maintenance window on one client environment

Stackiq SHALL let staff plan a maintenance window on one client environment with a start and end, the release, what changes per app or Nextcloud from one version to the next, the downtime in minutes and a runbook link. The window SHALL carry the environment's client. A product window without an environment SHALL keep working as before. Board: conduction/PtEnvironment (Onderhoudsvenster, "Lees het draaiboek").

#### Scenario: Noor plans Zuiddrecht's upgrade
<!-- @e2e exclude covered in part by tests/Unit/Service/Environment/ReleasePlanServiceStoreTest.php::testPlanForCreatesMissingWindows, tests/Unit/EventListener/MaintenanceEnvironmentClientListenerTest.php::testAnEnvironmentWindowTakesItsEnvironmentsClient and tests/Unit/Settings/EnvironmentMaintenanceFragmentTest.php::testTheEnvironmentFieldsAndTheMergedVersion (phpunit): a planned window is saved with its release and the planned status, takes its environment's client, and the schema holds the changes, downtime and runbook fields. Not asserted: that the three changes, the downtime and the runbook link survive the save -->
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
<!-- @e2e exclude covered in part by tests/Unit/Settings/EnvironmentMaintenanceFragmentTest.php::testTheEnvironmentFieldsAndTheMergedVersion (phpunit): the window schema holds the date field the test environment's date is recorded in. Not asserted: that staff recording the test environment's version sets that date, which is a plain field edit on OpenRegister's own update path -->
- **GIVEN** Noorderwaard's window for Nextcloud 33.0.1 to 33.0.2 on 20 December
- **WHEN** staff record that the test environment runs 33.0.2 since 13 December
- **THEN** the window holds 13 December as its test date

### Requirement: REQ-MSR-006 An environment window records the client's answer through a ticket

An environment window SHALL hold an agreement state (`not-asked`, `awaiting`, `agreed`, `move-requested`), who agreed and when, and the pipelinq ticket that carries the answer. The window's date SHALL change only by staff. The usage-owner notifications of REQ-MSR-003 SHALL NOT fire for an environment window. Board: commonground/PtEnvironment (Akkoord, Verplaatsen), conduction/PtEnvironment (Verzet).

#### Scenario: Sanne asks to move the update
@e2e exclude needs pipelinq and portaliq in one stack; unit tests MaintenanceAgreementServiceTest::testAMoveRequestMakesTheWindowReadMoveRequestedAndKeepsItsDate and MaintenanceAgreementTicketTest cover it
- **GIVEN** Noorderwaard's window on Saturday 20 December 02.00 awaits agreement
- **WHEN** a ticket from Sanne asking to move it is linked to the window
- **THEN** the window reads `move-requested` with that ticket, and keeps 20 December until staff change it

#### Scenario: A ticket of another client does not move the window
@e2e exclude needs pipelinq and portaliq in one stack; unit tests MaintenanceAgreementServiceTest::testATicketOfAnotherClientDoesNotMoveTheWindow and MaintenanceAgreementTicketTest cover it
- **GIVEN** a window of client A that awaits agreement
- **WHEN** a ticket of client B naming that window is created
- **THEN** the window still reads `awaiting` with its own ticket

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

### Requirement: REQ-MSR-009 A planned environment window has a ticket the client agrees on

A maintenance window on a client environment that is saved as planned SHALL get exactly one pipelinq request ticket for the window's client, waiting on the client, that names the window. The window SHALL link that ticket and read `awaiting`. When the client agrees on that ticket in the portal, the window SHALL read `agreed` with the moment, and with the person when the approval names one. A product window, a window without a client and a cancelled window SHALL get no ticket.

#### Scenario: A planned update has a ticket to agree on
@e2e exclude needs pipelinq and portaliq in one stack; unit tests MaintenanceAgreementServiceTest and MaintenanceAgreementListenerTest cover it
- **GIVEN** stackiq plans an update window for the environment `zuiddrecht.conduction.cloud` of Gemeente Zuiddrecht
- **WHEN** the window is saved
- **THEN** a pipelinq `clientRequests` ticket exists for that window, linked to the client, that the client's portal "agree" action can answer
- **AND** saving the window again opens no second ticket

#### Scenario: The client agrees
@e2e exclude needs pipelinq and portaliq in one stack; unit tests MaintenanceAgreementServiceTest and MaintenanceAgreementTicketTest cover it
- **GIVEN** that ticket
- **WHEN** Fatima chooses "agree" on the maintenance block in the portal
- **THEN** the ticket records the agreement with her name and time, and the maintenance window shows it as agreed
