# bio-compliance-assessment Specification (delta)

## ADDED Requirements

### Requirement: The BIO 2.0 measures ship with the app and show their level (REQ-BIO-010)

stackiq SHALL ship the BIO 2.0 overheidsmaatregelen as reference data and import them on install and upgrade. The source is the public MinBZK Baseline-Informatiebeveiliging-Overheid repository (docs/maatregelen/index.md, BIO2 v2.0); each shipped measure SHALL carry its code, name (the code: the source gives no titles), description (the measure text), theme (its category: Organisatorische, Mensgerichte, Fysieke or Technologische maatregelen), BIO version and source URL, so the attribution is kept. BIO2 drops the BBN levels, so a shipped measure SHALL carry no BBN level; a controls entry without an overheidsmaatregel, or a moved, merged or withdrawn number, is not shipped. A measure with the same code that already exists SHALL be kept, not duplicated or overwritten. The BIO measures page SHALL show code, name, theme, BIO version and BBN level (the level stays for measures an administrator enters with one, such as BIO 1 measures; it is empty for the shipped BIO 2.0 measures).

(Amended 30 Nov 2026 per the coordinator's decision of 2026-11-30T08:38Z in FINISH-ORDER.md DECISIONS, option a': the original text named a BBN level per shipped measure, which BIO2 no longer has.)

#### Scenario: A fresh install
- GIVEN a new instance with the catalogue register imported
- WHEN an administrator opens BIO measures
- THEN the BIO 2.0 measures are listed, each with its code, theme and source

#### Scenario: An upgrade with hand-entered measures
- GIVEN an administrator typed in measure 5.17.03 before
- WHEN the app upgrades
- THEN there is still one measure 5.17.03, with the administrator's text

### Requirement: A compliance claim says whether the application meets the measure (REQ-BIO-011)

A compliance claim on a BIO measure or standard SHALL record a result, meets or does not meet. The compliance matrix and an application's compliance list SHALL show four states: verified (meets, with third-party evidence), claimed (meets, without), does not meet, and unknown (no claim). The summary SHALL count the cells that do not meet.

#### Scenario: Recording a measure that is not met
- GIVEN an application without encryption at rest
- WHEN its owner adds a claim on measure 10.1.1 with result "does not meet"
- THEN the matrix cell shows Does not meet, and the summary counts it

#### Scenario: Not assessed stays apart
- GIVEN an application with no claim on 9.4.1
- WHEN the matrix renders
- THEN the cell shows Unknown, not Does not meet

#### Scenario: Existing claims
- GIVEN claims made before this change
- WHEN the app upgrades
- THEN each has result "meets" and shows as verified or claimed as before
