## ADDED Requirements

### Requirement: The portfolio report page is manifest config

The portfolio rationalization report on `/portfolio-report` MUST be declared in the manifest as a `type: "dashboard"` page over the shared widgets, reading `GET /api/portfolio-report` for the organisation chosen in its header. It MUST NOT be a routed `type: "custom"` page, and `PortfolioReportView` MUST NOT be routed.

#### Scenario: The page is a dashboard over the report endpoint
- **Given** the page `PortfolioReport` on `/portfolio-report`
- **When** it loads
- **Then** the manifest declares it as `type: "dashboard"` with TIME quadrant tiles, a quadrant chart and lists that read `/apps/stackiq/api/portfolio-report` with `organisation` set to the page's organisation filter
- **And** no manifest page routes `PortfolioReportView`
<!-- @e2e tests/e2e/spec-coverage/portfolio-report-time.spec.ts 'the quadrant summary counts each quadrant and flags the usage past end of support' -->

#### Scenario: Every function of the old page is still reachable
- **Given** the functions the old page offered: choosing an organisation, exporting the CSV, the quadrant summary, the overlap list, the applications in use with their mismatch, the value-against-fit plot and the truncation notice
- **When** the new page is live
- **Then** each is declared on the page, and the endpoint still refuses an organisation the reader may not read
<!-- @e2e exclude covered by tests/vitest/portfolioReportPage.spec.js (vitest) — each function is a manifest declaration, asserted one by one there (organisation filter, endpoint binding, quadrant tiles and chart, overlap line, grouped rows with the mismatch pill, CSV export, grid placement); the report endpoint and its rights check are not changed by this change -->
