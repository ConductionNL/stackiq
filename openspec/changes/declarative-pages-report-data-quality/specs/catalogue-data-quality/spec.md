## ADDED Requirements

### Requirement: The Data quality page is manifest config

The Data quality page on `/datakwaliteit` MUST be declared in the manifest as a `type: "dashboard"` page over the shared widgets, reading `GET /api/data-quality` for the organisation chosen in its header. It MUST NOT be a routed `type: "custom"` page, and `DataQualityReportView` MUST NOT be routed.

#### Scenario: The page is a dashboard over the report endpoint
- **Given** the page `DataQuality` on `/datakwaliteit`
- **When** it loads
- **Then** the manifest declares it as `type: "dashboard"` with score tiles, a progress bar per rule and a table of the least complete entries, all reading `/apps/stackiq/api/data-quality` with `organisation` set to the page's organisation filter
- **And** no manifest page routes `DataQualityReportView`
<!-- @e2e exclude covered by tests/vitest/dataQuality.spec.js (vitest): the page is a manifest declaration, asserted widget by widget there; the endpoint is not changed -->

#### Scenario: Every function of the old page is still reachable
- **Given** the functions the old page offered: choosing an organisation, the register score, average completeness and not-confirmed figures, the declared rules with how many entries meet each, and the least complete entries with what is missing, when each was last confirmed and a link to the application in use
- **When** the new page is live
- **Then** each is declared on the page, and the endpoint still refuses an organisation the reader may not read
<!-- @e2e exclude covered by tests/vitest/dataQuality.spec.js and tests/vitest/dataQualityCells.spec.js (vitest) — each function is a manifest declaration or a cell formatter asserted there; the report endpoint and its rights check are not changed by this change (tests/Unit/Controller/DataQualityReportControllerTest.php) -->
