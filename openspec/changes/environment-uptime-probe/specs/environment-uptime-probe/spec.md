# environment-uptime-probe specification

## Purpose

Stackiq calls the public URL of an environment on an interval and records the result as the environment's workplace check, so the existing incident and availability rules work for every environment without an outside uptime service.

## ADDED Requirements

### Requirement: REQ-EUP-001 An environment can carry one HTTP probe

An environment SHALL accept an optional probe with a URL, an interval in seconds (default 60, at least 30), a paused flag and an expectation (status code, default 200; optional keyword; optional JSON path and value). For a URL ending in `/status.php` the default expectation SHALL be `installed` true and `maintenance` false. Stackiq SHALL refuse a probe whose URL is not https (unless the probe allows http) or resolves to a private, loopback or link-local address.

#### Scenario: A status.php probe gets the Nextcloud expectation
@e2e exclude spec first: the build adds the test and drops this line
- **GIVEN** an environment `zuiddrecht.commonground.nu`
- **WHEN** a probe with URL `https://zuiddrecht.commonground.nu/status.php` and no expectation is saved
- **THEN** the probe expects HTTP 200, `installed` true and `maintenance` false, every 60 seconds

#### Scenario: A probe into the cluster is refused
@e2e exclude spec first: the build adds the test and drops this line
- **GIVEN** any environment
- **WHEN** a probe with URL `https://10.0.0.5/status.php` is saved
- **THEN** it is refused and the environment keeps no probe

### Requirement: REQ-EUP-002 Due probes run in the background and write the workplace check

A background job SHALL run each unpaused probe whose last result is older than its interval, with a timeout of 10 seconds and the user agent `Stackiq-Probe/<version>`, and SHALL write the environment's `workplace` check with state `ok` when every expectation holds, `warning` when a `status.php` answers maintenance on, and `failed` otherwise, with the latency and a short text naming the first expectation that failed. A paused probe SHALL write nothing and SHALL be shown as paused, neither up nor down. Two consecutive failed results SHALL open an incident and the first passing result SHALL close it, as REQ-EHB-004 states.

#### Scenario: A 500 becomes an incident after the second failure
@e2e exclude deferred job: a browser cannot run the background job; the build covers it in a unit test and a live run recorded in the PR
- **GIVEN** a probe on `https://zuiddrecht.commonground.nu/status.php` whose last result was ok
- **WHEN** two consecutive runs get HTTP 500
- **THEN** the workplace check reads failed with text "HTTP 500", and one incident event is open from the first failure

#### Scenario: A paused probe is neither up nor down
@e2e exclude spec first: the build adds the test and drops this line
- **GIVEN** a paused probe
- **WHEN** the job runs
- **THEN** no check is written and the environment page shows the probe as paused

#### Scenario: The staff summary counts environments with an outage, never a paused one
@e2e exclude server-side read model: the build covers it in a unit test of EnvironmentSummaryService::compose
- **GIVEN** three active environments: one with a failed workplace check, one whose probe is paused with an older failed check, one all ok
- **WHEN** staff read the environment summary
- **THEN** `outages` reads one failing and one paused, so "Omgevingen met storing" (board conduction/LpToday) shows 1

### Requirement: REQ-EUP-003 A monitor list imports as environments with probes, idempotently

Stackiq SHALL import a list of `{name, url, interval, paused}` from an occ command and an admin-only endpoint. It SHALL match an existing environment on the probe URL (then on the host for a `status.php` URL) and update it, and SHALL create a missing one with status `active` when its probe is not paused and `planned` when it is, no client, source `probe`, and kind `instance` for a `status.php` URL or `website` otherwise. A second import of the same list SHALL change nothing. A row with a refused URL SHALL be reported and SHALL NOT stop the other rows.

#### Scenario: Importing the same list twice
@e2e exclude server-side import: the build covers it in a unit test and a live run recorded in the PR
- **GIVEN** a list of three monitors, one of them paused
- **WHEN** it is imported twice
- **THEN** the first import creates three environments with probes (one paused) and the second reports three unchanged

#### Scenario: A running probe makes a new environment active
@e2e exclude server-side import: the build covers it in a unit test
- **GIVEN** a list with one monitor that is not paused and one that is
- **WHEN** it is imported
- **THEN** the environment of the running monitor is created `active`, so the environment summary counts it
- **AND** the environment of the paused monitor is created `planned`

#### Scenario: The import leaves an existing environment's status alone
@e2e exclude server-side import: the build covers it in a unit test
- **GIVEN** an environment a person set to `planned` whose monitor is not paused
- **WHEN** the import updates its probe
- **THEN** its status stays `planned`
