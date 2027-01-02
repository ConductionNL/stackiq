## ADDED Requirements

### Requirement: The license posture page is a declared dashboard over one endpoint (REQ-SLP-DECL-001)

The `LicensePosture` page SHALL be a manifest `type: "dashboard"` page whose portfolio share, per-vendor table and per-organisation report read `GET /apps/stackiq/api/license-posture` through one shared `endpointSource`, with an organisation selector in the page header. It SHALL NOT be a routed `type: "custom"` page.

#### Scenario: The page is declared as a dashboard
- GIVEN the page `LicensePosture` on `/license-posture`
- WHEN it loads
- THEN the manifest declares it as `type: "dashboard"` with the open-source share stats, the per-vendor table, the per-organisation report and the organisation selector
- AND `LicensePostureView` is no longer a routed `type: "custom"` page

#### Scenario: Every function of the old page is still reachable
- GIVEN any function the old `LicensePosture` page offered (portfolio share, per-vendor rollup with annual cost, SaaS subscriptions with the bought-outside-IT filter, per-organisation open-source-first report)
- WHEN the new page is live
- THEN it is reachable from the page
- AND the rights check is the endpoint's: 401 without a user, 403 for an organisation the user may not read
