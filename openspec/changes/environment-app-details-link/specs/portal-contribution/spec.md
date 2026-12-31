## ADDED Requirements

### Requirement: Each app of a client environment links to its details

The `apps` table of the `clientEnvironments` client collection SHALL end with a column `appId`, labelled "Actie", that renders as a link reading "Details" to `https://apps.nextcloud.com/apps/{value}`, where `{value}` is the app line's `appId`.

#### Scenario: An app links to its app store page

<!-- @e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testClientEnvironmentMarksItsAppsAgainstTheAppStore (phpunit) — the portal draws the link from the manifest (portaliq tests/line-table.spec.mjs); the test asserts the column, its render, its address and its word -->

- **GIVEN** an environment whose app "Filinq" is reported with `appId` "filinq"
- **WHEN** the client opens the environment's apps in the portal
- **THEN** the row of "Filinq" ends on "Details" under "Actie", linking to https://apps.nextcloud.com/apps/filinq
