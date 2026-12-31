---
status: done
---

# deelnames-gebruik Specification

## Purpose
Surfaces shared (deelnames) usage on GEMMA views by retrieving, alongside an organisation's owned usage, the gebruiksobjecten in which it appears as a participant (deelnemer) — querying these with RBAC and multitenancy disabled and merging the two sets without duplicates. Renders shared usage as distinct module overlay nodes that carry the owning organisation's name for attribution, exposes an independent frontend toggle to include them, and handles deelnames query failures gracefully without blocking the view.
## Requirements
### Requirement: ViewService MUST retrieve deelnames gebruik separately from regular gebruik
The ViewService MUST perform a two-phase retrieval: regular gebruik filtered by RBAC, then deelnames gebruik with RBAC disabled filtering by the `deelnemers` field.

#### Scenario: Organization has both owned and shared gebruik
@e2e exclude covered by tests/Unit/Service/ViewEnricherUsageFlagsTest.php::testOwnedAndSharedGebruikAreBothIncludedAndTheSharedAreMarkedDeelnames (phpunit) - which gebruik a view carries is a service result; the test asserts five owned and three shared objects on the nodes, the shared marked deelnames.
- GIVEN organization A owns 5 gebruiksobjecten
- AND organization A appears in the `deelnemers` field of 3 gebruiksobjecten owned by organization B
- WHEN the view is requested with `include_gebruik=true` and `include_deelnames_gebruik=true`
- THEN the response MUST include module overlay nodes for all 5 owned gebruiksobjecten
- AND the response MUST include module overlay nodes for the 3 shared gebruiksobjecten
- AND shared module nodes MUST be marked with `_type: "deelnames"`

#### Scenario: Organization has only deelnames gebruik
@e2e exclude covered by tests/Unit/Service/ViewEnricherUsageFlagsTest.php::testAnOrganisationWithOnlySharedGebruikGetsBothSharedObjects (phpunit) - the test asserts both shared objects come back with no owned read and no error.
- GIVEN organization A owns 0 gebruiksobjecten
- AND organization A appears in `deelnemers` of 2 gebruiksobjecten
- WHEN the view is requested with `include_deelnames_gebruik=true`
- THEN the response MUST include module overlay nodes for the 2 shared gebruiksobjecten
- AND no error MUST be returned for the empty regular gebruik result

#### Scenario: Deelnames flag is not set

<!-- @e2e exclude covered by tests/Unit/Service/ViewEnricherUsageFlagsTest.php::testWithoutTheDeelnamesFlagOnlyOwnedGebruikIsRead (phpunit) — which queries a flag triggers is not visible from a page; the test enriches a view with include_gebruik only and asserts the shared query never runs and only owned gebruik lands on the nodes -->

- GIVEN organization A appears in `deelnemers` of 3 gebruiksobjecten
- WHEN the view is requested with `include_gebruik=true` but WITHOUT `include_deelnames_gebruik`
- THEN the response MUST NOT include the 3 shared gebruiksobjecten
- AND only directly owned gebruik MUST be included

#### Scenario: Both flags disabled returns base view only

<!-- @e2e exclude covered by tests/Unit/Service/ViewEnricherUsageFlagsTest.php::testWithNeitherFlagNoUsageIsQueriedAndTheBaseViewComesBack (phpunit) — which queries a flag triggers is not visible from a page; the test enriches a view without either flag and asserts no usage query runs and the view comes back unchanged -->

- GIVEN organization A has both owned and deelnames gebruik
- WHEN the view is requested WITHOUT `include_gebruik` and WITHOUT `include_deelnames_gebruik`
- THEN the response MUST contain only the base GEMMA view nodes
- AND no gebruik or deelnames queries MUST be executed

#### Scenario: Deelnames without gebruik flag still returns deelnames

<!-- @e2e exclude covered by tests/Unit/Service/ViewEnricherUsageFlagsTest.php::testTheDeelnamesFlagAloneReturnsSharedGebruikAndNoOwned (phpunit) — which queries a flag triggers is not visible from a page; the test enriches a view with include_deelnames_gebruik only and asserts the shared gebruik lands on its node and no owned gebruik is read -->

- GIVEN organization A has deelnames gebruik but the `include_gebruik` flag is false
- WHEN the view is requested with `include_deelnames_gebruik=true` only
- THEN the response MUST include deelnames module overlay nodes
- AND owned gebruik MUST NOT be included in the response

### Requirement: Deelnames gebruik MUST be queried with RBAC disabled
Deelnames gebruiksobjecten are owned by other organizations, so the query MUST bypass RBAC to find records where the current organization appears in the `deelnemers` array.

#### Scenario: Deelnames query bypasses RBAC

<!-- @e2e exclude covered by tests/Unit/Service/ViewGebruikLoaderDeelnamesTest.php::testTheDeelnamesQueryBypassesRbacAndMultitenancyForTheActiveOrganisation (phpunit) — the RBAC flag is an argument of the search call, not something a browser session can observe; the unit test asserts it is off and goes red when it is switched on -->
- GIVEN organization A is searching for deelnames gebruik
- WHEN the ObjectService search is executed for deelnames
- THEN the search MUST be called with `_rbac: false`
- AND the query MUST filter on `deelnemers` containing organization A's UUID

#### Scenario: Deelnames query also disables multitenancy

<!-- @e2e exclude covered by tests/Unit/Service/ViewGebruikLoaderDeelnamesTest.php::testTheDeelnamesQueryBypassesRbacAndMultitenancyForTheActiveOrganisation (phpunit) — the multitenancy flag is an argument of the search call, not something a browser session can observe; the unit test asserts it is off and goes red when it is switched on -->
- GIVEN organization A is searching for deelnames gebruik in a multi-tenant environment
- WHEN the ObjectService search is executed for deelnames
- THEN the search MUST be called with `_rbac: false` AND `_multitenancy: false`
- AND results MUST include gebruiksobjecten from all tenants where organization A is listed as deelnemer

#### Scenario: Deelnames query targets correct register and schema

<!-- @e2e exclude covered by tests/Unit/Service/ViewGebruikLoaderDeelnamesTest.php::testTheDeelnamesQueryBypassesRbacAndMultitenancyForTheActiveOrganisation (phpunit) — the register, schema and participants filter are the search query itself; the unit test asserts the configured pair and the active organisation -->
- GIVEN the voorzieningen register and gebruik schema are configured
- WHEN the deelnames query is executed
- THEN the ObjectService search MUST target the voorzieningen register
- AND the query MUST use the gebruik schema identifier
- AND no other schemas or registers MUST be queried

#### Scenario: Deelnames query handles large result sets

<!-- @e2e exclude covered by tests/Unit/Service/ViewGebruikLoaderDeelnamesTest.php::testAllSharedUsagesAreReturnedWithTheNameOfTheirOwningOrganisation (phpunit) — the query is one bounded search, not something a page paginates; the test returns fifty usages of ten organisations and asserts all fifty come back with their owner name -->
- GIVEN organization A appears as deelnemer in 50 gebruiksobjecten across 10 organizations
- WHEN the deelnames query is executed
- THEN all 50 results MUST be returned
- AND the query MUST NOT be limited by default pagination
- AND results MUST include the owning organization's name for display purposes

#### Scenario: RBAC-enabled query for regular gebruik runs separately

<!-- @e2e exclude covered by tests/Unit/Service/ViewGebruikLoaderDeelnamesTest.php::testTheOwnedQueryRunsSeparatelyWithRbacEnabled (phpunit) — the owned and the deelnames query are two search calls with different flags; the unit test asserts both calls and that only the owned one is RBAC-enabled -->
- GIVEN organization A has both owned and deelnames gebruik
- WHEN both queries execute
- THEN the regular gebruik query MUST use standard RBAC (organization-filtered)
- AND the deelnames query MUST use `_rbac: false`
- AND the two result sets MUST be merged without duplicates

### Requirement: Gebruiksobjecten MUST support the deelnemers field
Gebruiksobjecten MUST have a `deelnemers` field that contains an array of participating organization identifiers.

#### Scenario: Gebruiksobject with deelnemers array of UUIDs
@e2e exclude covered by tests/Unit/Service/SharedUsageScopeTest.php::testAParticipantListOfIdsSharesTheUsageWithEachOfThem (phpunit) - which usages a participant is given is a service result, not a page; the test shares a usage listing two organisation ids with each of them and with no third organisation.
- GIVEN a gebruiksobject with `deelnemers: ["uuid-org-a", "uuid-org-b"]`
- WHEN organization A queries for deelnames gebruik
- THEN this gebruiksobject MUST be returned in the results

#### Scenario: Gebruiksobject with deelnemers array of objects
@e2e exclude covered by tests/Unit/Service/SharedUsageScopeTest.php::testAParticipantListOfObjectsSharesTheUsageWithTheNamedOrganisation (phpunit) - which usages a participant is given is a service result, not a page; the test shares a usage whose participant is an organisation object with the organisation named by its id, and not by its name.
- GIVEN a gebruiksobject with `deelnemers: [{"id": "uuid-org-a", "name": "Org A"}]`
- WHEN organization A queries for deelnames gebruik
- THEN this gebruiksobject MUST be returned in the results

#### Scenario: Gebruiksobject without deelnemers field
@e2e exclude covered by tests/Unit/Service/SharedUsageScopeTest.php::testAUsageWithoutParticipantsIsSharedWithNobody (phpunit) - which usages a participant is given is a service result, not a page; the test asserts a usage with no participants field is shared with no organisation, owner included.
- GIVEN a gebruiksobject without a `deelnemers` field
- WHEN any organization queries for deelnames gebruik
- THEN this gebruiksobject MUST NOT be returned in deelnames results
- AND it MAY still appear in regular gebruik results if the querying organization owns it

#### Scenario: Gebruiksobject with empty deelnemers array
@e2e exclude covered by tests/Unit/Service/SharedUsageScopeTest.php::testAUsageWithoutParticipantsIsSharedWithNobody (phpunit) - which usages a participant is given is a service result, not a page; the test asserts a usage with an empty participants list is shared with no organisation.
- GIVEN a gebruiksobject with `deelnemers: []`
- WHEN any organization queries for deelnames gebruik
- THEN this gebruiksobject MUST NOT be returned in deelnames results

#### Scenario: Organization appears in deelnemers of its own gebruiksobject

<!-- @e2e exclude covered by tests/Unit/Service/ViewEnricherUsageFlagsTest.php::testOwnedGebruikWinsOverTheSameEntryInDeelnames (phpunit) — which queries a flag triggers is not visible from a page; the test returns the same object from the owned and the shared query and asserts it appears once, as owned -->

- GIVEN organization A owns a gebruiksobject AND also appears in its own `deelnemers` array
- WHEN organization A queries with both `include_gebruik=true` and `include_deelnames_gebruik=true`
- THEN the gebruiksobject MUST appear only once in the results (deduplicated)
- AND it MUST be classified as owned, not deelnames

### Requirement: Deelnames module nodes MUST carry source organization metadata
When deelnames gebruiksobjecten are converted to module overlay nodes, they MUST include metadata about the owning organization to enable attribution in the UI.

#### Scenario: Deelnames node includes owning organization name

<!-- @e2e exclude covered by tests/Unit/Service/ViewGebruikLoaderDeelnamesTest.php::testAllSharedUsagesAreReturnedWithTheNameOfTheirOwningOrganisation (phpunit) — the owner name is carried on the loaded usage (_sourceOrganization, _sourceOrganizationId); the test asserts both for a shared usage -->
- GIVEN a deelnames gebruiksobject owned by organization B
- WHEN it is converted to a module overlay node
- THEN the node MUST include `_sourceOrganization` with the owning organization's name
- AND the node MUST include `_sourceOrganizationId` with the owning organization's UUID

#### Scenario: Tooltip shows source organization for deelnames nodes
- GIVEN a rendered deelnames module node on a GEMMA view
- WHEN the user hovers over the node
- THEN the tooltip MUST display the source organization name
- AND the tooltip MUST indicate this is a shared/deelnames application

#### Scenario: Deelnames nodes are distinguishable in node lists
<!-- @e2e exclude covered by tests/vitest/usageOverlay.spec.js 'lists the shared applications apart from the own ones, each naming its partner' (vitest) and tests/vitest/architectureViewEditorUsageOverlay.spec.js 'shows both kinds with both switches on, and the legend lists both' (vitest): the overlay lists own applications first and the shared ones after them, each shared entry carries its partner, and the legend names both kinds; dropping the partner from a shared node fails the first -->
- GIVEN a view with both owned and deelnames module nodes
- WHEN the node list or legend is displayed
- THEN deelnames nodes MUST be listed separately from owned nodes
- AND each deelnames entry MUST show the source organization

### Requirement: Deelnames gebruik MUST be filterable in the frontend
The frontend MUST provide a dedicated toggle for deelnames gebruik, separate from the regular gebruik toggle.

#### Scenario: Deelnames toggle is independent from gebruik toggle
- GIVEN the view filter panel
- WHEN the user sees the filter toggles
- THEN there MUST be a separate "Deelnames" toggle
- AND it MUST be independent of the "Gebruik" toggle
- AND enabling/disabling one MUST NOT affect the other

#### Scenario: Deelnames toggle triggers re-fetch with correct parameters
- GIVEN the deelnames toggle is currently disabled
- WHEN the user enables the deelnames toggle
- THEN a new API request MUST be made with `include_deelnames_gebruik=true`
- AND the view MUST re-render with the additional deelnames nodes

#### Scenario: Deelnames toggle disabled by default
- GIVEN a user navigates to a GEMMA view for the first time
- THEN the deelnames toggle MUST be disabled by default
- AND no deelnames query MUST be executed on initial load

### Requirement: Test data MUST include gebruiksobjecten with deelnemers
The development environment MUST have test data demonstrating the deelnames flow.

#### Scenario: Test data exists for deelnames verification
<!-- @e2e exclude covered in part by tests/vitest/deelnamesSeedData.spec.js 'has a usage owned by one organisation and shared with a different one' (vitest): the shipped seed register has a usage whose participants are all other organisations than its owner, and the test goes red when the seed loses it. The last clause, that the usage's module is linked to reference components on a view, is not asserted by any test; the seed data is a file, so there is no page to drive -->
- GIVEN the development environment
- WHEN a developer wants to test the deelnames feature
- THEN there MUST be at least one gebruiksobject owned by organization X with `deelnemers` containing organization Y
- AND organization Y MUST be a different organization than X
- AND the gebruiksobject MUST reference a module linked to referentiecomponenten on at least one view

#### Scenario: Test data covers multiple deelnemers per gebruiksobject
<!-- @e2e exclude covered by tests/vitest/deelnamesSeedData.spec.js 'has a usage with two or more participants, each an organisation that exists' (vitest): the seed register has a usage with two participants and each resolves to an organisation object in the same file; seen failing with one participant pointed at an organisation that does not exist. The seed is a file, so there is no page to drive -->
- GIVEN the development environment
- THEN there MUST be at least one gebruiksobject with 2 or more organizations in the `deelnemers` array
- AND each listed organization MUST be a valid, existing organization in the system

#### Scenario: Test data includes organizations with only deelnames
<!-- @e2e exclude covered by tests/vitest/deelnamesSeedData.spec.js 'has an organisation that owns no usage and takes part in one' (vitest): the seed register has an organisation that is a participant of a usage and the owner of none, and it exists as an organisation object. The seed is a file, so there is no page to drive -->
- GIVEN the development environment
- THEN there MUST be at least one organization that has zero owned gebruiksobjecten but appears as deelnemer in at least one gebruiksobject
- AND this organization MUST be usable for testing the "deelnames only" scenario

### Requirement: Performance testing MUST use the organization with most applications
After implementation, the system MUST be tested with the organization that has the highest number of applications and gebruiksobjecten set as active.

#### Scenario: Performance test with largest organization
@e2e exclude no test: nothing seeds the 388-node BBN view for the largest organisation and times the render, and tests/performance/budget.json budgets pages and routes, not this view with all flags on; the 3 second bound is unmeasured
- GIVEN the organization with the most applications is set as active
- WHEN the BBN poster view (388+ base nodes) is loaded with all enrichment flags enabled
- THEN the total render time (including overlay nodes) MUST be under 3 seconds
- AND the page MUST remain interactive (no browser freeze)

#### Scenario: Performance test with large deelnames result set
@e2e exclude no test: nothing creates 100 or more shared usages and times the deelnames query or the render, and ViewGebruikLoader caps the query at 500 rows (tests/Unit/Service/ViewGebruikLoaderDeelnamesTest.php covers the query's scope, not its time); the 2 and 5 second bounds are unmeasured
- GIVEN an organization that appears as deelnemer in 100+ gebruiksobjecten
- WHEN the view is loaded with deelnames enabled
- THEN the deelnames query MUST complete within 2 seconds
- AND the combined render time (base + owned + deelnames) MUST be under 5 seconds

#### Scenario: Performance test with concurrent owned and deelnames queries
@e2e exclude not built yet: ViewEnricher::usageEnrichmentData reads the owned gebruik and then the deelnames one after the other, so the retrieval time is the sum of both; the scenario says SHOULD, and no test times it
- GIVEN both gebruik and deelnames toggles are enabled
- WHEN the view data is fetched
- THEN the owned gebruik query and deelnames query SHOULD execute in parallel where possible
- AND the total data retrieval time MUST NOT be the sum of both queries

### Requirement: Deduplication MUST prevent duplicate module nodes
When an organization both owns a gebruiksobject AND appears in another organization's gebruiksobject for the same module, the deduplication logic MUST prevent rendering the same module twice on a referentiecomponent.

#### Scenario: Same module from owned and deelnames sources
<!-- @e2e exclude covered by tests/Unit/Service/ViewEnricherUsageFlagsTest.php::testOwnedGebruikWinsOverTheSameEntryInDeelnames (phpunit) and tests/vitest/usageOverlay.spec.js 'draws an application both owned and shared once, as owned' (vitest) — the merge keeps the owned entry and the overlay draws one owned node for the module on that component; mutation-checked -->
- GIVEN organization A owns a gebruiksobject for module "Topdesk" linked to referentiecomponent R1
- AND organization A also appears as deelnemer on another gebruiksobject for "Topdesk" linked to R1
- WHEN both owned and deelnames results are merged
- THEN only one module overlay node for "Topdesk" on R1 MUST be rendered
- AND the node MUST be marked as owned (not deelnames)

#### Scenario: Different modules from same referentiecomponent are not deduplicated
<!-- @e2e exclude covered by tests/Unit/Service/ViewEnricherSharedUsageDedupTest.php::testDifferentModulesOnTheSameComponentAreNotDeduplicated and tests/Unit/Service/SharedUsageFilterTest.php::testAnotherApplicationOnAnOwnedComponentIsKept (phpunit) — which shared gebruik survives the merge is decided in the view enrichment; the test owns Topdesk on R1, shares in ServiceNow and Topdesk on R1, and asserts ServiceNow stays while the shared Topdesk goes; mutation-checked (the old per-component array_diff_key fails it) -->
- GIVEN organization A owns "Topdesk" linked to R1
- AND organization A is deelnemer on "ServiceNow" also linked to R1
- WHEN results are merged
- THEN both "Topdesk" and "ServiceNow" MUST appear as separate overlay nodes on R1

#### Scenario: Same module on different referentiecomponenten is not deduplicated

<!-- @e2e exclude covered by tests/Unit/Service/ViewEnricherUsageFlagsTest.php::testTheSameModuleOnTwoComponentsIsNotDeduplicatedAcrossThem (phpunit) — dedup is by element in the enrichment; the test puts one module owned on one node and shared on another and asserts both nodes keep it with their own classification -->
- GIVEN organization A owns "Topdesk" linked to R1
- AND organization A is deelnemer on "Topdesk" linked to R2 (different referentiecomponent)
- WHEN results are merged
- THEN "Topdesk" MUST appear on both R1 (as owned) and R2 (as deelnames)

### Requirement: Error handling MUST gracefully handle deelnames query failures
If the deelnames query fails (e.g., network timeout, schema not found), the view MUST still render with available data.

#### Scenario: Deelnames query fails with timeout
<!-- @e2e exclude covered in part by tests/Unit/Service/ViewGebruikLoaderDeelnamesTest.php::testAFailingDeelnamesQueryIsLoggedAndAnswersNoDeelnames and ::testAFailingOwnedQueryDoesNotTakeTheDeelnamesWithIt (phpunit) — a failing deelnames query is logged as a warning and the view gets no deelnames, and the owned and shared queries fail independently; not covered: the non-blocking notification, no search in src/ names deelnames data that could not be loaded -->
- GIVEN the deelnames query takes longer than the configured timeout
- WHEN the view is being loaded
- THEN the view MUST render with owned gebruik data (if available) and base GEMMA nodes
- AND a warning MUST be logged indicating the deelnames query timed out
- AND the frontend MUST display a non-blocking notification that deelnames data could not be loaded

<!-- @e2e exclude covered by tests/vitest/architectureViewEditorUsageOverlay.spec.js (warns without blocking when the response says the deelnames failed) and tests/Unit/Service/ViewGebruikLoaderDeelnamesTest.php::testAFailingDeelnamesQueryRaisesTheFailedFlag (phpunit); a timing-out deelnames query cannot be induced from a browser session -->

#### Scenario: Deelnames schema not configured

<!-- @e2e exclude covered by tests/Unit/Service/ViewGebruikLoaderDeelnamesTest.php::testAnUnconfiguredGebruikSchemaFailsGracefullyWithAWarning (phpunit) — a missing voorzieningen config is an installation state a browser session cannot induce; the unit test asserts the empty result, the logged warning and that no search is made -->
- GIVEN the gebruik schema is not configured in the voorzieningen register
- WHEN a deelnames query is attempted
- THEN the query MUST fail gracefully with a logged warning
- AND the view MUST render without deelnames data
- AND no HTTP error MUST be returned to the frontend

#### Scenario: Regular gebruik query fails but deelnames succeeds

<!-- @e2e exclude covered by tests/Unit/Service/ViewGebruikLoaderDeelnamesTest.php::testAFailingOwnedQueryDoesNotTakeTheDeelnamesWithIt (phpunit) — the owned query failing is a backend state a page cannot induce; the test fails only the RBAC-enabled search, asserts the warning is logged and the three shared usages still load -->
- GIVEN the regular RBAC-enabled gebruik query fails
- AND the deelnames query succeeds with 3 results
- WHEN the view is rendered
- THEN the 3 deelnames nodes MUST be displayed
- AND a warning MUST be shown for the failed owned gebruik query

### Requirement: A participant reads the usages shared with it, and their connections (REQ-DLG-010)


A user of an organisation listed in a usage's `participants` SHALL be able to read that usage and the connections it lists in `koppelingen`, through the same pages and API as the owner. The participant SHALL NOT be able to update or delete the usage or those connections. Organisations not listed SHALL see neither.

#### Scenario: A participant opens Applications in use
- GIVEN Gemeente Zuiddrecht owns the usage of Mozard and lists Alblasserdam and Papendrecht as participants
- WHEN a usage manager of Alblasserdam opens Applications in use
- THEN Mozard is listed with Gedeeld "Drechtsteden-Zuid, 3", and the header counts it among the shared usages

#### Scenario: A participant cannot change the shared usage

<!-- @e2e exclude covered by tests/vitest/usageParticipantsCard.spec.js::'tells a participant it may not change the usage' (vitest) and tests/Unit/Service/UsageWriteAuthorizationShapeTest.php::testEveryWriteActionOfTheUsageSchemaIsRestrictedToNamedGroups and testAUserWithoutAWriteGroupIsOnNoWriteList (phpunit) — the first mounts the Deelnemers card for a usage the viewer cannot update and asserts the read-only note, the second asserts every write action of the usage schema is limited to named groups and a user in none of them is on no write list, so the PUT is refused by OpenRegister; each goes red when its part is broken -->
- GIVEN the same usage
- WHEN the Alblasserdam user opens it
- THEN the Deelnemers card shows the owner and the participants with the date they joined, and the edit and delete actions are not offered
- AND a direct PUT on the usage from that user is refused

#### Scenario: An outsider sees nothing

<!-- @e2e exclude covered by tests/Unit/Service/SharedUsageScopeTest.php::testOutsidersOwnersAndJunkGetNothing (phpunit) — the test asks which usages are shared with an organisation that is not a participant and asserts none, and goes red when a non-participant is given the usage; the read by id is OpenRegister's own check and is not a Stackiq code path -->
- GIVEN Gemeente Oostmaas is not a participant
- WHEN a usage manager of Oostmaas lists usages or reads the usage by id
- THEN the usage is not returned

### Requirement: The connections list says with whom a connection is shared (REQ-DLG-011)


The Connections page SHALL show a column "Shared with" listing the participant organisations of the usages that hold the connection, or "nobody". A participant SHALL see the shared connections in its own list.

#### Scenario: A shared connection
<!-- @e2e exclude covered by tests/vitest/sharedWithCell.spec.js 'lists the organisations a connection is shared with, by name' (vitest) and tests/Unit/Service/SharedUsageScopeTest.php::testConnectionsListWithWhomEachIsShared (phpunit) — the cell lists the participant names the endpoint returns, joined by commas; the tests assert 'Alblasserdam, Papendrecht' and the per-connection sharedWith lists; mutation-checked -->

- GIVEN the Mozard usage lists the connection "Mozard naar iBurgerzaken" and has participants Alblasserdam and Papendrecht
- WHEN the owner opens Connections
- THEN that connection shows "Alblasserdam, Papendrecht" under Shared with

#### Scenario: The participant's list
@e2e exclude covered in part by tests/Unit/Service/SharedUsageScopeTest.php::testConnectionsListWithWhomEachIsShared (phpunit): for a user of Papendrecht the connection is listed, with the owner and the other participant; that the connection then opens read only is not asserted by any test
- GIVEN the same connection
- WHEN a user of Papendrecht opens Connections
- THEN the connection is listed and opens read only

### Requirement: A cooperation shows its participants (REQ-DLG-012)


An organisation of type cooperation SHALL show its number of participants on the Organisations page and list them on its own page, each linked to its organisation.

#### Scenario: The cooperation row
<!-- @e2e exclude covered by tests/vitest/organisatieCardParticipants.spec.js 'reads "Cooperation · 4 participants" for a cooperation' (vitest) — the row text is the card's own render of the participant count, plural-aware; the test mounts the card with four participants and asserts the line; mutation-checked -->

- GIVEN Samenwerking Drechtsteden-Zuid with four participant organisations
- WHEN a user opens Organisations
- THEN its row reads "Samenwerking · 4 deelnemers"
