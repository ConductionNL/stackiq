## ADDED Requirements

### Requirement: Each app of a client environment reads whether it is on

The `apps` table of the `clientEnvironments` client collection SHALL carry a column `enabled`, labelled "In je omgeving", that renders as a chip. The chip SHALL read "Aan" with the success tone for an app whose `enabled` is true, and "Uit" with the neutral tone for one whose `enabled` is false. The column SHALL be read-only: the contribution SHALL offer no action that changes `enabled`.

#### Scenario: An enabled app reads as on

<!-- @e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testClientEnvironmentMarksEachAppOnOrOff (phpunit) — the portal draws the chip from the manifest; the test asserts the column, its chip render, its words and its tones -->

- **GIVEN** an environment whose app "Bestanden" is reported with `enabled` true
- **WHEN** the client opens the environment's apps in the portal
- **THEN** the row of "Bestanden" shows a chip "Aan" in the success tone under "In je omgeving"

#### Scenario: A disabled app reads as off

<!-- @e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testClientEnvironmentMarksEachAppOnOrOff (phpunit) — the portal draws the chip from the manifest; the test asserts the words and tones for true and false -->

- **GIVEN** an environment whose app "Projecten" is reported with `enabled` false
- **WHEN** the client opens the environment's apps
- **THEN** the row of "Projecten" shows a chip "Uit" in the neutral tone, and nothing on the page changes it
