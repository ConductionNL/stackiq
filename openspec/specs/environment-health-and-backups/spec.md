# environment-health-and-backups Specification

## Purpose

Stackiq records the health of each service of a client environment, its availability per day, and its back-up policy and runs, so the client portals and the staff dashboard read one source. Synced from the change environment-health-and-backups.

## Requirements

### Requirement: REQ-EHB-001 Each service of an environment has one current state

Stackiq SHALL keep one current check per environment and service (workplace, sign-in, mail, back-up, test environment, certificate), each with a state, a short text, the latency when measured and the time of the check, carrying the environment's client. A new result SHALL replace the stored one. Board: commonground/PtStart (Gezondheid van je omgeving: "Werkplek, 212 ms", "laatste controle 09.12 uur").

#### Scenario: A passing workplace check is stored
<!-- @e2e exclude covered by tests/Unit/Service/Environment/ProbeCheckTest.php::testAResultBecomesTheWorkplaceCheck and tests/Unit/Service/Environment/EnvironmentHealthServiceTest.php::testACheckWithinTwiceItsIntervalKeepsItsState (phpunit): a workplace result with state ok and 212 ms at 09.12 becomes the stored workplace check row with that state, latency and time, and read back within its interval the check reads ok; the tests go red when the latency or the checked time is dropped from the row -->
- **GIVEN** the environment `noorderwaard.commonground.nu`
- **WHEN** a workplace result arrives at 09.12 with state ok and 212 ms
- **THEN** the workplace check of that environment reads ok, 212 ms, checked at 09.12

### Requirement: REQ-EHB-002 A check past its interval reads as stale, never as passing

When a check is older than twice its expected interval, stackiq SHALL answer it as `stale` with the time of the last result. A stale or missing check SHALL NOT count as up in any availability figure.

#### Scenario: The feed stops
@e2e exclude read-side rule at a fixed clock: tests/Unit/Service/Environment/EnvironmentHealthServiceTest.php; verified live in stackiq#2691
- **GIVEN** a workplace check with a five-minute interval, last result ok at 09.12
- **WHEN** it is read at 09.40
- **THEN** it answers `stale`, last good result 09.12

### Requirement: REQ-EHB-003 Availability is recorded per day and summed per period

Stackiq SHALL record per environment and day the availability as a percentage with two decimals, the minutes down and each incident with start, duration and text. It SHALL answer the availability over a period of days as the time-weighted mean of those days. A day without results SHALL be reported as unknown. Board: conduction/PtEnvironment ("Beschikbaarheid, laatste 30 dagen", "99,98%"), conduction/PtHome (tile "99,98% uptime in de laatste 90 dagen").

#### Scenario: One outage in thirty days
@e2e exclude covered by tests/Unit/Service/Environment/EnvironmentHealthServiceTest.php::testOneOutageInThirtyDaysIs9988 (phpunit)
- **GIVEN** Zuiddrecht's environment was down 50 minutes on 26 November and up on every other day from 13 November to 12 December
- **WHEN** the availability over those 30 days is read
- **THEN** the answer is 99,88% with one incident of 50 minutes on 26 November

### Requirement: REQ-EHB-004 An outage is logged as an incident event

When the workplace check fails on two consecutive results, stackiq SHALL write an `incident` event on the environment with its start, and SHALL add the duration when the check passes again. Board: conduction/PtEnvironment (Laatste wijzigingen: "Storing zoekserver, 50 minuten").

#### Scenario: An outage and its recovery
@e2e exclude deferred job: tests/Unit/Service/Environment/IncidentTransitionTest.php; a browser cannot run the background job; verified live in stackiq#2692
- **GIVEN** two failed workplace results from 14.10 on 26 November
- **WHEN** the check passes again at 15.00
- **THEN** the change log holds one incident from 14.10 of 50 minutes, in the incident tone

### Requirement: REQ-EHB-005 The environment holds its back-up policy

The environment SHALL hold its back-up schedule, retention, location, whether the copy is encrypted and the restore target in hours. Board: conduction/PtEnvironment (Back-ups), commonground/PtEnvironment (tab Back-ups: Bewaard, Locatie).

#### Scenario: The policy is shown as recorded
<!-- @e2e exclude covered by tests/Unit/Service/Environment/EnvironmentHealthServiceStoreTest.php::testTheBackupPolicyIsReturnedAsRecorded (phpunit): an environment recorded as daily, 30 days, second data centre in NL, encrypted and restore within 4 hours returns exactly those five values in the back-ups of its health; the test goes red when a value is changed or a sixth is added -->
- **GIVEN** Zuiddrecht's policy: daily, 30 days, second data centre in NL, encrypted, restore within 4 hours
- **WHEN** the back-ups of Zuiddrecht are read
- **THEN** all five values are returned as recorded

### Requirement: REQ-EHB-005-b Each back-up run is recorded with its result

Stackiq SHALL record each back-up run (daily, database, copy to the second site, restore test) with start, end, result and size, carrying the environment's client. The last restore test SHALL be the newest run of that kind. Board: conduction/PtEnvironment ("Laatste hersteltest: 3 november, geslaagd"), commonground/PtEnvironment (Laatste, Laatste hersteltest).

#### Scenario: The last restore test is shown with its result
<!-- @e2e exclude covered by tests/Unit/Service/Environment/EnvironmentHealthServiceTest.php::testTheLastRestoreTestIsTheNewestOfItsKind (phpunit): of a failed restore test on 3 October and a succeeded one on 3 November, the newest of the restore-test kind is 3 November, succeeded, and a daily run does not displace it; the test goes red when the oldest or the newest run of any kind is taken -->
- **GIVEN** restore tests on 3 October (failed) and 3 November (succeeded) for Zuiddrecht
- **WHEN** the back-ups of Zuiddrecht are read
- **THEN** the last restore test is 3 November, succeeded

### Requirement: REQ-EHB-006 A self-hosted environment has no health or back-up rows

Stackiq SHALL NOT store checks, availability or back-up runs for an environment of kind `self-hosted`, and SHALL refuse such a row. Board: conduction/PtHomeMkb (no hosting or back-up block).

#### Scenario: A back-up run for a self-hosted environment is refused
@e2e exclude covered by tests/Unit/EventListener/EnvironmentHealthRowGuardTest.php::testABackupRunForASelfHostedEnvironmentIsRefused (phpunit)
- **GIVEN** Veldhuis's self-hosted environment
- **WHEN** a back-up run is written for it
- **THEN** it is refused and nothing is stored
