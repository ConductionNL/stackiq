## ADDED Requirements

### Requirement: The setup actions use the shared example-set ids

The setup controller SHALL answer `load-example-set` and `skip-example-set`, and SHALL keep answering `load-demo-data`, `install-demo-data` and `skip-demo-data` as aliases.

#### Scenario: Load by the shared id
- GIVEN an admin has picked the example dataset
- WHEN `load-example-set` is posted
- THEN the dataset is imported and the choice is recorded

@e2e exclude covered by tests/Unit/Controller/SetupControllerTest.php::testLoadByTheSharedIdImportsAndRecordsTheChoice (phpunit)

#### Scenario: Skip by the shared id
- WHEN `skip-example-set` is posted
- THEN nothing is imported and both setup steps count as answered

@e2e exclude covered by tests/Unit/Controller/SetupControllerTest.php::testSkipByTheSharedIdImportsNothingAndAnswersBothSteps (phpunit)

### Requirement: One example import at a time

A load SHALL hold an exclusive lock for its duration.

#### Scenario: Second load while one runs
- GIVEN an import is running
- WHEN another load is posted
- THEN the response is 409 and nothing is imported

@e2e exclude covered by tests/Unit/Controller/SetupControllerTest.php::testALoadAlreadyRunningIsRefusedAndImportsNothing (phpunit)

### Requirement: The wizard offers the cross-app example sets with a part of this app

The setup status SHALL list, as `exampleSets`, every example set OpenRegister knows that carries a part of this app (such as the Conduction set), and `load-example-set` with `sets` SHALL run those sets through OpenRegister: a check when `dryRun` is set, else an install. A set without a part of this app SHALL be refused, and without OpenRegister's example-set service no set SHALL be offered.

#### Scenario: The Conduction set is offered
- GIVEN OpenRegister knows the Conduction set, which carries a stackiq part, and a set without one
- WHEN the setup status is read
- THEN `exampleSets` lists the Conduction set and not the other

@e2e exclude covered by tests/Unit/Service/Setup/ExampleSetOfferTest.php::testOnlySetsWithAPartOfThisAppAreOffered (phpunit)

#### Scenario: Load the Conduction set
- GIVEN the Conduction set is offered
- WHEN `load-example-set` is posted with `sets: ["conduction"]`, first with `dryRun`, then without
- THEN OpenRegister queues a check, then an install, and each answer is 202

@e2e exclude covered by tests/Unit/Service/Setup/ExampleSetOfferTest.php::testADryRunChecksAndALoadInstalls and tests/Unit/Controller/SetupControllerExampleSetsTest.php::testPostedSetsRunThroughTheOffer (phpunit)

#### Scenario: A set already running
- GIVEN the Conduction set is running
- WHEN it is loaded again
- THEN the answer is 409

@e2e exclude covered by tests/Unit/Service/Setup/ExampleSetOfferTest.php::testASetAlreadyRunningAnswers409 (phpunit)

#### Scenario: The new accounts are shown once
- GIVEN an install of the Conduction set has finished and created accounts
- WHEN the example-sets step posts `example-set-run` with `set: "conduction"`
- THEN the answer is 200 with the run and the new accounts as `users` (username and one-time password), and a second report lists no users
- AND a set that never ran answers 404, and a set without a part of this app is refused before OpenRegister is asked

@e2e exclude covered by tests/Unit/Service/Setup/ExampleSetOfferTest.php::testTheRunReportShowsTheNewPasswordsOnce, ::testNoReportForASetThatNeverRanOrIsNotOffered and tests/Unit/Controller/SetupControllerExampleSetsTest.php::testTheStepPollsTheRunReport (phpunit)
