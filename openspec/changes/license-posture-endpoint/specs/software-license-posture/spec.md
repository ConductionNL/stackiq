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
