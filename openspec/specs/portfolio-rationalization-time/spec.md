# portfolio-rationalization-time Specification

## Purpose
An organisation sees its application portfolio in the four Gartner TIME quadrants (Tolerate, Invest, Migrate, Eliminate), with end-of-life exposure, hosting model and cost per quadrant, and exports the rows behind it as CSV. The classification is recorded per usage; the report is a bounded, organisation-scoped server aggregate (`GET /api/portfolio-report`, `lib/Service/PortfolioReportService.php`) opened from the Reports page. Matrix rows `stackiq:ctr-saas-spend` and `stackiq:ins-reports-page`.
## Requirements
### Requirement: TIME classification fields are recorded on the gebruik schema

The `gebruik` schema SHALL gain three optional fields: `timeClassification`
(enum: `Tolerate`, `Invest`, `Migrate`, `Eliminate`), `timeRationale` (free
text), and `timeReviewDate` (date). TIME classification SHALL be recorded
per gebruik (per organisation's usage of an application), never on the
module or application itself, mirroring how `geplandeVervanging` is scoped
per gebruik rather than per module. Existing gebruik objects SHALL remain
valid without the new fields, and SHALL be treated as unclassified
(no TIME quadrant) until a value is set.

#### Scenario: User classifies a gebruik as Migrate with a rationale
@e2e tests/e2e/spec-coverage/portfolio-report-time.spec.ts
<!-- @e2e tests/e2e/spec-coverage/portfolio-report-time.spec.ts 'a usage classified Migrate sits in the Migrate group with its rationale and review date' -->

- **WHEN** a user edits a gebruik and sets `timeClassification` to
  `Migrate`, a `timeRationale`, and a `timeReviewDate`
- **THEN** the gebruik stores all three fields
- **AND** the gebruik appears in the `Migrate` quadrant of the portfolio
  report for its organisation

#### Scenario: Existing objects are unaffected by the schema addition

<!-- @e2e exclude covered by tests/Unit/Service/PortfolioTimeRegisterShapeTest.php::testGebruikHasOptionalTimeFields (phpunit) — the register import is not driven from a page; the test asserts the three TIME fields are optional, so existing objects without them stay valid, and the report test asserts such usages sit in Unclassified -->

- **WHEN** the updated register definition is imported over existing
  gebruik data
- **THEN** existing gebruik objects without the new fields load and save
  unchanged
- **AND** they are excluded from every TIME quadrant count until classified

#### Scenario: Clearing the classification returns the gebruik to unclassified

<!-- @e2e exclude covered by tests/Unit/Service/PortfolioReportServiceTest.php::testAClearedClassificationFallsIntoUnclassified (phpunit) — the test reports usages with a null, empty and absent classification and asserts each lands in Unclassified and in no TIME quadrant count -->

- **WHEN** a user clears a previously set `timeClassification` on a gebruik
- **THEN** the gebruik has no `timeClassification` value
- **AND** it no longer counts toward any TIME quadrant in the report

### Requirement: Editing TIME fields preserves every other gebruik field

The gebruik edit flow SHALL read the complete current gebruik object before
submitting a save and SHALL carry every existing field forward unchanged
alongside the edited TIME fields, because OpenRegister's `saveObject` is
PUT-semantic. Editing only `timeClassification`, `timeRationale`, or
`timeReviewDate` SHALL NOT null out, omit, or otherwise alter any other
gebruik field (including `status`, phase-start dates, relations such as
`module`, `deelnemers`, `koppelingen`, or `cloudDienstverleningsmodel`).

#### Scenario: A TIME-only edit leaves unrelated fields intact
<!-- @e2e exclude covered by tests/vitest/objectModalTimeEdit.spec.js (vitest): the edit form starts from the whole usage, and after editing only the TIME fields the PUT body still carries status, startDateInProduction, cloudDienstverleningsmodel, module, participants and koppelingen unchanged -->

- **GIVEN** a gebruik with `status: "In productie"`,
  `startDateInProduction` set, and `cloudDienstverleningsmodel: ["SaaS"]`
- **WHEN** a user edits only the TIME fields and saves
- **THEN** the saved gebruik still has `status: "In productie"`,
  the same `startDateInProduction`, and `cloudDienstverleningsmodel: ["SaaS"]`
  unchanged

### Requirement: Portfolio rationalization report aggregates per organisation

The app SHALL provide a portfolio rationalization report for a selected
organisation that shows: TIME quadrant counts (Tolerate / Invest / Migrate /
Eliminate, plus an Unclassified count) across the organisation's gebruiken;
EOL exposure reusing the `application-lifecycle-tracking` end-of-support
derivation (count and list of gebruiken whose linked `moduleVersie` has
passed or approaching end-of-support); cloud-transition share derived from
the existing `cloudDienstverleningsmodel` field (share of gebruiken per
hosting model — no new deployment-model field is introduced); and an
annualised cost overlay per TIME quadrant, reusing the
`contract-administration` annualised-cost derivation over each gebruik's
linked contracts. Figures SHALL be computed at query time, never persisted.

#### Scenario: Report shows quadrant counts with EOL and cost overlay
@e2e tests/e2e/spec-coverage/portfolio-report-time.spec.ts
<!-- @e2e tests/e2e/spec-coverage/portfolio-report-time.spec.ts 'the quadrant summary counts each quadrant and flags the usage past end of support'; the cost sums per quadrant are tests/Unit/Service/PortfolioReportServiceTest.php::testAggregateQuadrantsCountsAndSums (phpunit) -->

- **GIVEN** an organisation with gebruiken classified across all four TIME
  quadrants, some with end-of-support versions, and some with active
  contracts
- **WHEN** a user opens the portfolio rationalization report for that
  organisation
- **THEN** the report shows a count per TIME quadrant (including
  Unclassified)
- **AND** each quadrant shows its EOL-exposed gebruik count
- **AND** each quadrant shows its cloud-transition share by hosting model
- **AND** each quadrant shows its summed annualised contract cost

#### Scenario: Unclassified gebruiken are visible, not hidden
@e2e tests/e2e/spec-coverage/portfolio-report-time.spec.ts
<!-- @e2e tests/e2e/spec-coverage/portfolio-report-time.spec.ts 'a usage without a classification is listed under Unclassified'; also tests/Unit/Service/PortfolioReportServiceTest.php::testAClearedClassificationFallsIntoUnclassified (phpunit) -->

- **GIVEN** an organisation with gebruiken that have no `timeClassification`
  set
- **WHEN** the report is opened
- **THEN** those gebruiken appear in an `Unclassified` group rather than
  being omitted from the report

### Requirement: Report aggregation queries are bounded

Every query the portfolio report endpoint issues against OpenRegister SHALL
set an explicit `_limit` or use `searchObjectsPaginated` — the report SHALL
NOT issue an unbounded `searchObjects()` call, per the
`bound-unbounded-searchobjects-scans` bounded-query requirement. The report
SHALL apply an explicit page-size ceiling per organisation in addition to
the natural bound of "one organisation's gebruiken", and SHALL disclose when
the result set is truncated at that ceiling rather than silently dropping
rows.

#### Scenario: Report query sets an explicit limit

<!-- @e2e exclude covered by tests/Unit/Service/PortfolioReportServiceTest.php::testBuildReportGebruikAndContractQueriesCarryLimit (phpunit) — the query shape is not visible from a page; the test captures every OpenRegister query the report issues and asserts a positive _limit on each -->

- **WHEN** the portfolio report endpoint builds its query for an
  organisation's gebruiken
- **THEN** the query array MUST include an explicit `_limit` value
- **AND** the value MUST NOT be silently omitted or left to default

#### Scenario: Truncation is disclosed, not silent

<!-- @e2e exclude covered by tests/Unit/Service/PortfolioReportServiceTest.php::testBuildReportDisclosesTruncation (phpunit) — a page-size ceiling of one cannot be configured from a browser on a seeded install; the test answers 5 of which 1 fits and asserts truncated, the total and the included count -->

- **GIVEN** an organisation's gebruik count exceeds the report's page-size
  ceiling
- **WHEN** the report is generated
- **THEN** the report indicates it is showing a bounded subset (e.g. "first
  N of M")
- **AND** does not present the truncated figures as a complete total
  without that disclosure

### Requirement: Report and CSV export are scoped to the requester's authorised organisation(s)

The portfolio report endpoint (and its CSV export variant) SHALL scope every
result to organisations the requesting user is authorised to see, using the
current tenant/organisation-scoping mechanism that gates other gebruik and
contract reads. A request naming an organisation the requesting user is not
authorised to see SHALL be denied (fail closed), never silently returned
empty or narrowed after an initial broader fetch.

#### Scenario: Report request for an unauthorised organisation is denied

<!-- @e2e exclude covered by tests/Unit/Controller/PortfolioReportControllerTest.php::testCrossOrganisationRequestIsDeniedBeforeQuery (phpunit) — the test requests another organisation's report and asserts the 403 and that the report is never built, so none of its data can be in the answer -->

- **GIVEN** a user is not authorised to see organisation B's gebruiken
- **WHEN** that user requests the portfolio report for organisation B
- **THEN** the request is denied
- **AND** no organisation B gebruik, contract, or cost data is included in
  the response

#### Scenario: Report request for an authorised organisation returns only that organisation's data

<!-- @e2e exclude covered by tests/Unit/Service/PortfolioReportServiceTest.php::testTheReportQueryIsScopedToTheRequestedOrganisation (phpunit) — the authorisation is the controller's and the scoping is the usage query; the test requests the report for organisation A and asserts the one usage query is filtered on A and the report names A -->

- **GIVEN** a user is authorised to see organisation A
- **WHEN** that user requests the portfolio report for organisation A
- **THEN** the response contains only gebruiken, EOL exposure, and cost
  figures belonging to organisation A

### Requirement: CSV export of the portfolio report

The portfolio report SHALL offer a CSV export of its underlying gebruik-level
rows (organisation, application/module, TIME classification, rationale,
review date, lifecycle phase, EOL status, hosting/deployment model, and
annualised cost), scoped and bounded identically to the on-screen report —
the export SHALL NOT be a separate unbounded or unscoped data path.

#### Scenario: CSV export matches the on-screen report's scope

<!-- @e2e exclude covered by tests/Unit/Service/PortfolioReportServiceTest.php::testTheCsvHoldsOneRowPerReportRowWithTheSameScope (phpunit) — the test builds the report and the CSV over the same usages and asserts one CSV row per report row, the identical queries (organisation scope and page-size bound) and the TIME, rationale, review date and cost columns -->

- **GIVEN** a user views the portfolio report for an organisation
- **WHEN** the user exports it as CSV
- **THEN** the CSV contains one row per gebruik shown in the report, with
  the same organisation scoping and page-size bound as the on-screen view
- **AND** each row includes TIME classification, rationale, review date,
  lifecycle phase, EOL status, hosting/deployment model, and annualised cost

#### Scenario: CSV export is denied for an unauthorised organisation

<!-- @e2e exclude covered by tests/Unit/Controller/PortfolioReportControllerTest.php::testCsvFormatDeniedForUnauthorisedOrganisation (phpunit) — the test requests another organisation's CSV and asserts the 403 and that no CSV is built -->

- **GIVEN** a user is not authorised to see organisation B's gebruiken
- **WHEN** that user requests the CSV export for organisation B
- **THEN** the request is denied and no CSV is returned

### Requirement: The portfolio report is opened from the Reports page

The Reports page (`/reports`, page `Reports` of type `reports` in `src/manifest.json`) SHALL list the portfolio report as a card labelled "Portfolio rationalization" with the description "Overlapping and ageing software across the portfolio.", and the card SHALL open the `PortfolioReport` page at `/portfolio-report`. The Reports page SHALL be reached from the Reports entry in the app navigation's settings section. Catalogue index pages SHALL NOT be listed as report cards.

#### Scenario: A user opens the portfolio report from the Reports page
@e2e tests/e2e/spec-coverage/portfolio-report-entry.spec.ts
<!-- @e2e tests/e2e/spec-coverage/portfolio-report-entry.spec.ts 'Reports in the navigation shows the portfolio card, and the card opens /portfolio-report' -->
- **WHEN** a user opens Reports from the app navigation
- **THEN** the page shows the card "Portfolio rationalization"
- **AND** choosing the card opens `/portfolio-report`
