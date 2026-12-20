---
status: done
---

# stackiq-notifications Specification

## Purpose
Declares x-openregister-notifications rules on the kwetsbaarheid, contract, moduleVersie, and beoordeeling schemas so the OpenRegister notification engine dispatches alerts on reported vulnerabilities, approaching contract expiry, newly published module versions, and submitted reviews. Each rule uses a working trigger type, targets admins, record manage-ACL holders, or a named group, and provides both Dutch and English subject strings.
## Requirements
### Requirement: Catalogue schemas declare notification rules

The `kwetsbaarheid`, `contract`, `moduleVersie`, and `beoordeeling` schemas SHALL
declare `x-openregister-notifications` rules so the OpenRegister
notification engine dispatches notifications on reported vulnerabilities,
approaching contract expiry, newly published module versions, and submitted
reviews. Every rule SHALL use a trigger type that works today (`created` or
`scheduled`), reference only an existing schema property, the record manage-ACL,
or a named group (never a `field:` recipient pointing at a nested-object or
non-existent property), and provide both `nl` and `en` subject strings.

#### Scenario: Reported vulnerability urgently notifies admins and record managers
@e2e exclude The dispatch is OpenRegister's notification engine; tests/Unit/Settings/NotificationRulesRecipientsTest.php asserts the rule is created-triggered, goes by nc-notification and email, addresses the admins group and the manage-ACL holders, and names name, CVE code and CVSS score in nl and en (the admins group is now software-catalog-admins).

- **WHEN** a `kwetsbaarheid` record is created
- **THEN** the engine dispatches `nc-notification` + `email` to the `stackiq-admins` group and the record's manage-ACL holders
- **AND** the subject includes the vulnerability name, CVE code, and CVSS score in the recipient's locale (nl/en)

#### Scenario: New review notifies record managers
@e2e exclude The dispatch is OpenRegister's notification engine; tests/Unit/Settings/NotificationRulesRecipientsTest.php asserts the review rule is created-triggered, goes by nc-notification and addresses the manage-ACL holders and the admins group.

- **WHEN** a `beoordeeling` record is created
- **THEN** the engine dispatches an `nc-notification` to the record's manage-ACL holders and the `stackiq-admins` group

#### Scenario: Contract expiry fires once its date-window filter is confirmed
<!-- @e2e exclude covered by tests/Unit/Settings/ContractExpiryRuleTest.php::testTheWarningComes90DaysAheadOncePerEndDate and ::testTheStatusClauseMatchesActiveAndExpiringContracts (phpunit) — the dispatch is OpenRegister's notification engine; the tests assert the rule's confirmed filter and that it is enabled -->

The rule shipped disabled until its scheduled date-window filter was confirmed. The change
contracts-expiry-warning-fires (archived 2026-11-25) confirmed it and enabled the rule.

- **GIVEN** the `catalogContract` `contract-expiry` rule with its confirmed filter: a daily scan of contracts in status `Active` or `Expiring` whose `endDate` falls within the next 90 days, deduplicated on `endDate`
- **WHEN** a contract matches that filter
- **THEN** the rule is `enabled: true`, so the engine dispatches the warning

### Requirement: A reported vulnerability alerts the organisations that use the affected software (REQ-CLR-002)

The vulnerability-reported rule SHALL address the application owners and information managers of every organisation with a usage of an affected application. The alert subject SHALL name the vulnerability by its `name` field. The review rule subject SHALL name the review and its rating by their current field names.

#### Scenario: An organisation that uses the application is told
@e2e exclude The dispatch is OpenRegister's notification engine; tests/Unit/Settings/VulnerabilityNotificationRuleTest.php asserts the rule's recipients resolve through the usages of the affected applications.

- **GIVEN** Gemeente Voorbeeld has a usage of Zaaksysteem X
- **WHEN** a vulnerability CVE-2026-1234 is reported for Zaaksysteem X
- **THEN** the application owner of that usage SHALL get a notification

#### Scenario: The alert names the vulnerability
@e2e exclude A template check; tests/Unit/Settings/VulnerabilityNotificationRuleTest.php asserts every placeholder in the subject names a property of the schema.

- **GIVEN** a vulnerability with name CVE-2026-1234
- **WHEN** its alert is sent
- **THEN** the subject SHALL contain CVE-2026-1234

### Requirement: A new version alerts the organisations that use the application (REQ-CLR-003)

The module-version-published rule SHALL address the application owners of every organisation with a usage of the application the version belongs to.

#### Scenario: A user of the application hears about the new version
@e2e exclude The dispatch is OpenRegister's notification engine; tests/Unit/Settings/VersionNotificationRuleTest.php asserts the rule's recipients resolve through the usages of the version's application.

- **GIVEN** Gemeente Voorbeeld has a usage of Zaaksysteem X
- **WHEN** the supplier publishes version 5.2 of Zaaksysteem X
- **THEN** the application owner of that usage SHALL get a notification naming version 5.2
