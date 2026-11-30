## ADDED Requirements

### Requirement: REQ-ART-005 The Data tab SHALL show the last round-trip check

After a round-trip check answers, the server SHALL keep its report as the last check in stackiq's app configuration, with the time it ran and the checked file's name, and at most ten examples per category; the AMEF register SHALL stay untouched. `GET /api/archimate/round-trip-check/last` SHALL answer that report to a Nextcloud admin (`last: null` when no check has run) and SHALL refuse anyone else with 403. The ArchiMate card on the Data tab SHALL show, under a rule, the board's round-trip line (board SkInstellingenGegevens): "Round-trip check of <date>: <n> of <m> elements and all <k> relationships came back unchanged." (or "<n> of <k> relationships" when some did not), "<x> elements were lost." when elements are missing, "the model was not imported" for an against-imported check of a model nobody imported, and "No round-trip check has run yet." before the first check. Beside it, View report SHALL show the last check's report table and Check round trip SHALL open the file picker and mode choice of REQ-ART-004; a new check replaces the line and the report.

#### Scenario: The card names the last check
@e2e exclude The line is drawn from a stored report; tests/vitest/archiMateRoundTripLine.spec.js asserts the line for a lossless, a lossy and a not-imported report, and tests/Unit/Service/ArchiMate/LastRoundTripCheckTest.php asserts the store keeps the file name, the time and ten examples per category.

- **GIVEN** a round-trip check ran on 2 October 2026 on a file whose 28,500 elements came back with 3 missing and whose 41,210 relationships all came back
- **WHEN** a Nextcloud admin opens the Data tab
- **THEN** the ArchiMate card SHALL read "Round-trip check of 2 Oct 2026: 28,497 of 28,500 elements and all 41,210 relationships came back unchanged. 3 elements were lost."
- **AND** View report SHALL show the report table of that check

#### Scenario: Only an admin reads the last check
@e2e exclude The route test covers it without a second user; tests/Unit/Controller/ArchiMateRoundTripControllerTest.php asserts the route carries neither NoAdminRequired nor PublicPage, so Nextcloud's security middleware refuses a non-admin before the controller runs.

- **GIVEN** a signed-in user who is not an admin
- **WHEN** they request `/api/archimate/round-trip-check/last`
- **THEN** the response SHALL be 403
