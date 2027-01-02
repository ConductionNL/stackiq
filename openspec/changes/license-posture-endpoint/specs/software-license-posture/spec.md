## ADDED Requirements

### Requirement: The portfolio licence posture is one backend answer

`GET /api/license-posture` SHALL answer the open, closed and unknown counts of the in-production portfolio, the open share and the licence mix, computed with the same rules as the browser util `portfolioPosture`: each in-production usage (start date in production set, phased-out date empty) is one unit, counted by the licence type of its module, with an empty licence type counted as Unknown. An optional `organisation` parameter SHALL limit the usages to that consuming organisation. The usages and modules SHALL be read with the caller's own rights and tenancy, and an organisation the caller may not read SHALL be refused before any query.

#### Scenario: The backend answer matches the figures the page derived in the browser

- **GIVEN** an authenticated reader
- **WHEN** they call `GET /api/license-posture`
- **THEN** the answer holds the open, closed and unknown counts weighted by in-production deployment
- **AND** the numbers equal those `portfolioPosture` in `src/utils/licensePosture.js` gives on the same modules and usages

#### Scenario: A reader who may not read a schema gets the rest

- **GIVEN** a reader who may not read one of the underlying schemas
- **WHEN** they call `GET /api/license-posture`
- **THEN** the answer leaves that part out and never widens what they may read

#### Scenario: An organisation the reader may not read is refused

- **GIVEN** a reader who may not read organisation X
- **WHEN** they call `GET /api/license-posture?organisation=X`
- **THEN** the answer is 403 and no query ran

### Requirement: The vendor rollup and the organisation report are backend answers

`GET /api/license-posture` SHALL also answer `vendors`, the per-vendor rollup, and, when `organisation` is given, `organisation`, the open-source-first report of that organisation, with the numbers `perVendorRollup` and `perOrganisationPosture` in `src/utils/licensePosture.js` give on the same modules, usages and contracts. A vendor row SHALL hold the in-production deployment count, the licence-type mix and the annualised cost of the contracts of its usages (monthly times twelve, annual as it is, one-off and unknown periods left out; null when no contract applies). The organisation report SHALL hold the counts, the open share and the distinct closed-source modules behind the closed share. The contracts SHALL be read with the caller's own rights and tenancy, and without a configured contract schema the vendors SHALL carry no cost.

#### Scenario: The vendor rollup matches the figures the page derived in the browser

- **GIVEN** an authenticated reader
- **WHEN** they call `GET /api/license-posture`
- **THEN** `vendors` holds one row per vendor with in-production deployments
- **AND** the counts, mix and annualised cost equal those `perVendorRollup` gives on the same modules, usages and contracts

#### Scenario: The organisation report matches the figures the page derived in the browser

- **GIVEN** an authenticated reader who may read organisation X
- **WHEN** they call `GET /api/license-posture?organisation=X`
- **THEN** `organisation` holds the counts, open share and closed-source contributors
- **AND** they equal those `perOrganisationPosture` gives for X on the same modules and usages

#### Scenario: A reader who may not read the contracts still gets the vendors

- **GIVEN** a reader who may not read the contract schema
- **WHEN** they call `GET /api/license-posture`
- **THEN** the vendor rows answer without an annualised cost and never widen what the reader may read
