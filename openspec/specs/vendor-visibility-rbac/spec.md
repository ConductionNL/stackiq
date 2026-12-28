# vendor-visibility-rbac Specification

## Purpose
TBD - created by archiving change vendor-visibility-rbac. Update Purpose after archive.
## Requirements
### Requirement: Every RBAC-bypassing gebruik/koppeling/contract read MUST evaluate its deny check before issuing the bypass query (REQ-001)

Any code path that queries OpenRegister with `_rbac: false` and/or `_multitenancy: false` for a `gebruik`, `koppeling`, or `contract` object MUST first resolve the caller's role and the caller's organisation's relationship to the target object(s), and MUST return the deny result (the standard empty-result envelope) without issuing the bypass query when that resolution fails. A custom-scope veto evaluated after a default-open grant path has already executed MUST NOT exist anywhere in this surface.

#### Scenario: Deny check short-circuits before the bypass query is built
@e2e exclude A service guard; tests/Unit/Service/AangebodenGebruikServiceTest.php::testGetKoppelingenGebruikByUuidDeniesNonOwner asserts a caller of another organisation gets the empty envelope and searchObjectsPaginated is never invoked.
- GIVEN a caller whose role/relationship resolution fails the visibility matrix for a given gebruik object
- WHEN the controller processes the request
- THEN the deny branch MUST return before `ObjectService::searchObjectsPaginated` (or `searchObjects`/`find`) is invoked with `_rbac: false`
- AND no cross-organisation query MUST be issued to OpenRegister as a result of this request

#### Scenario: Exception during resolution fails closed, not open
@e2e exclude A service guard; tests/Unit/Service/AangebodenGebruikServiceTest.php::testGetKoppelingenGebruikByUuidFailsClosedWhenTheOwnershipLookupThrows asserts a throwing ownership lookup returns the empty envelope and issues no bypass search, and ::testAFailingOrganisationResolutionFailsClosed asserts the same when resolving the active organisation throws.
- GIVEN role/relationship resolution throws an exception (e.g. OpenRegister's `OrganisationService` is unavailable)
- WHEN a gebruik, koppeling, or contract read is requested
- THEN the response MUST be the standard empty-result envelope or a 5xx error
- AND the response MUST NOT contain any object data from an organisation other than the caller's own

### Requirement: `aanbod-beheerder` (vendor) reads of gebruik/koppeling objects MUST be scoped to the vendor's own offered products (REQ-002)

An authenticated user whose only relevant group membership is `aanbod-beheerder`, and who is not `admin` or `ambtenaar`, MUST see only gebruik and koppeling objects where their active organisation is the `aanbieder` (offering party), never another organisation's applicatielandschap as a whole. `AangebodenGebruikService::getKoppelingenGebruikByUuid()` keeps its ownership check for this. The HTTP reads that applied it (`GET /api/gebruik`, `GET /api/koppelingen-gebruik/{uuid}`) are removed: only the retired tilburg-woo-ui SPA called them.

#### Scenario: Vendor is denied a cross-organisation applicatielandschap read
@e2e exclude A service guard; tests/Unit/Service/AangebodenGebruikServiceTest.php::testGetKoppelingenGebruikByUuidDeniesNonOwner asserts vendor V reading the uuid of municipality G gets an empty result and no search runs.
- GIVEN a user in the `aanbod-beheerder` group whose active organisation is vendor V
- WHEN the koppelingen and gebruik of a UUID that identifies a different organisation (e.g. municipality G, which V neither owns nor offers to) are read through `getKoppelingenGebruikByUuid()`
- THEN the result MUST be the empty-result envelope
- AND no gebruik or koppeling object belonging to organisation G MUST be present in it

### Requirement: `gebruik-beheerder` reads of gebruik objects MUST be scoped to the caller's own organisation (REQ-003)

An authenticated user whose group membership includes `gebruik-beheerder` but not `admin` or `ambtenaar` MUST see only gebruik objects owned by, or explicitly shared with (afnemer/deelnemer), their own active organisation, never another organisation's gebruik data, on every app-level read that bypasses OpenRegister's RBAC, such as an organisation report. The former `GET /api/gebruik`, which applied this scope, is removed: only the retired tilburg-woo-ui SPA called it.

#### Scenario: Municipality user is denied another municipality's report
<!-- @e2e exclude covered by tests/Unit/Controller/PortfolioReportControllerTest.php::testCrossOrganisationRequestIsDeniedBeforeQuery (phpunit) and tests/Unit/Service/OrganisationReportAccessTest.php::testMayRead (phpunit) — the refusal is the shared report access check, not a screen; a gebruik-beheerder of municipality A asking for municipality B gets a 403 before any report query runs, and the access cases refuse another organisation; mutation-checked (matching any set organisation instead of the requested one fails the access case) -->
<!-- @e2e exclude covered by tests/Unit/Service/OrganisationReportAccessTest.php::testMayRead ('another organisation' case) and tests/Unit/Controller/PortfolioReportControllerTest.php::testCrossOrganisationRequestIsDeniedBeforeQuery (phpunit): the refusal is the shared access check behind the report endpoints, answered 403 before any report query is built; not a screen -->
- GIVEN a user in the `gebruik-beheerder` group whose active organisation is municipality A
- WHEN the user asks for a report of municipality B
- THEN the read MUST be refused and no gebruik data of B MUST be returned

#### Scenario: ambtenaar retains the unrestricted read
<!-- @e2e exclude covered by tests/Unit/Service/OrganisationReportAccessTest.php::testMayRead (phpunit) — which organisations a report may be read for is the shared access check behind the report endpoints, not a screen; the cases give an ambtenaar, with and without gebruik-beheerder and with another active organisation, read access to zuiddrecht; mutation-checked (dropping the ambtenaar branch fails them) -->
- GIVEN a user in the `ambtenaar` group (with or without `gebruik-beheerder`)
- WHEN the user asks for any organisation's report
- THEN the read MUST NOT be organisation-restricted

### Requirement: Deelname and afnemer relationship reads remain unaffected (REQ-005)

The relationship-based reads MUST stay as they are: an organisation MUST continue to see gebruik/koppeling objects where it is the `afnemer` (`AangebodenGebruikService::getGebruiksWhereAfnemer`) or a `deelnemer` (`getGebruiksWhereDeelnemers`, per `deelnames-gebruik`), scoped to its own active organisation UUID. These reads are served by the MCP tools; their HTTP routes (`GET /api/aangeboden-gebruik/afnemer` and `/deelnemers`) are removed.

#### Scenario: Own organisation's afnemer view is preserved
@e2e exclude A service read; tests/Unit/Service/AangebodenGebruikServiceTest.php::testGetGebruiksWhereAfnemerReturnsEveryRecordOfferedToTheOrg asserts three offered records come back through getGebruiksWhereAfnemer.
- GIVEN an authenticated user whose active organisation A is the afnemer on 3 offered gebruik records
- WHEN the afnemer usages are read through `getGebruiksWhereAfnemer()`
- THEN all 3 records MUST be returned

#### Scenario: Own organisation's deelnemer view is preserved
@e2e exclude A service read; tests/Unit/Service/AangebodenGebruikServiceTest.php::testGetGebruiksWhereDeelnemersReturnsBothRecordsOwnedByOthers asserts both records owned by other organisations come back through getGebruiksWhereDeelnemers.
- GIVEN an authenticated user whose active organisation A appears in the `deelnemers` array of 2 gebruiksobjecten owned by other organisations
- WHEN the deelnemer usages are read through `getGebruiksWhereDeelnemers()`
- THEN both records MUST be returned

### Requirement: Contracts MUST be readable only by the owning organisation and admins (REQ-006)

Because contract CRUD runs entirely through the OpenRegister object store (ADR-022, `contract-administration`), contract read visibility MUST be governed by the `contract` schema's RBAC read rule. A contract MUST be readable only by users whose active organisation is the contract's owning organisation (`_organisation`), plus the `admin` group and the app's super-user group `software-catalog-admins`. Every other role granted a contract read, `ambtenaar` included, MUST be match-scoped to the caller's own organisation via the schema's `_organisation` field. An unscoped grant or a `crossOrganisation` grant for any role other than `admin` and `software-catalog-admins` is a spec violation. A custom endpoint that reads a contract with RBAC or multitenancy switched off MUST check the owning organisation before it reads.

#### Scenario: Vendor cannot read another organisation's contract
@e2e exclude The denial is OpenRegister's schema read rule; tests/Unit/Settings/ContractReadDecisionTest.php::testAVendorCannotReadAnotherOrganisationsContract evaluates the shipped catalogContract read rule for the caller's groups and organisation, and goes red when a role loses its organisation match.
- GIVEN a contract owned by municipality A, and a user in the `aanbod-beheerder` group whose active organisation is vendor V
- WHEN the user attempts to read the contract via the OpenRegister object API
- THEN the read MUST be denied (empty/404, governed by the schema RBAC rule)
- AND V MUST NOT receive any field of the contract object

#### Scenario: The owning organisation and admins read the contract
@e2e exclude The denial is OpenRegister's schema read rule; tests/Unit/Settings/ContractReadDecisionTest.php::testTheOwningOrganisationAndAdminsReadTheContract evaluates the shipped catalogContract read rule for the caller's groups and organisation, and goes red when a role loses its organisation match.
- GIVEN a contract owned by municipality A
- WHEN a user whose active organisation is A, or a user in the `admin` group, reads the contract
- THEN the read MUST succeed

#### Scenario: A civil servant of another organisation cannot read the contract
@e2e exclude The denial is OpenRegister's schema read rule; tests/Unit/Settings/ContractReadDecisionTest.php::testACivilServantReadsOnlyTheirOwnOrganisationsContract evaluates the shipped catalogContract read rule for the caller's groups and organisation, and goes red when a role loses its organisation match.
- GIVEN a contract owned by organisation A, and a user in the `ambtenaar` group, not `admin`, not `software-catalog-admins`, whose active organisation is B
- WHEN the user lists contracts or reads this contract via the OpenRegister object API
- THEN the contract MUST NOT be in the list and the read MUST be denied, empty result or 404
- AND B MUST NOT receive any field of the contract object

#### Scenario: A civil servant of the owning organisation reads the contract
@e2e exclude The denial is OpenRegister's schema read rule; tests/Unit/Settings/ContractReadDecisionTest.php::testACivilServantReadsOnlyTheirOwnOrganisationsContract evaluates the shipped catalogContract read rule for the caller's groups and organisation, and goes red when a role loses its organisation match.
- GIVEN a contract owned by organisation A, and a user in the `ambtenaar` group whose active organisation is A
- WHEN the user reads the contract
- THEN the read MUST succeed

#### Scenario: Municipality-side role cannot read another organisation's contract
@e2e exclude The denial is OpenRegister's schema read rule; tests/Unit/Settings/ContractReadDecisionTest.php::testAMunicipalitySideRoleCannotReadAnotherOrganisationsContract evaluates the shipped catalogContract read rule for the caller's groups and organisation, and goes red when a role loses its organisation match.
- GIVEN a contract owned by organisation A, and a user in the `gebruik-beheerder` group, not `admin`, not `software-catalog-admins`, whose active organisation is B, not A
- WHEN the user attempts to read the contract via the OpenRegister object API
- THEN the read MUST be denied, empty result or 404, governed by the schema RBAC rule
- AND B MUST NOT receive any field of the contract object

#### Scenario: software-catalog-admins retains unrestricted contract read access
@e2e exclude The denial is OpenRegister's schema read rule; tests/Unit/Settings/ContractReadDecisionTest.php::testTheCatalogueAdminsReadAnyContract evaluates the shipped catalogContract read rule for the caller's groups and organisation, and goes red when a role loses its organisation match.
- GIVEN a contract owned by any organisation
- WHEN a user in the `software-catalog-admins` group reads the contract via the OpenRegister object API
- THEN the read MUST succeed regardless of the user's active organisation

#### Scenario: A custom endpoint checks the owner before an unscoped read
<!-- @e2e exclude covered by tests/Unit/Controller/ContractApprovalControllerTest.php::testSubmitRefusesUnauthorizedCaller and tests/Unit/Service/ContractSubmitAuthorisationTest.php::testEveryoneElseIsRefused (phpunit) — the order of the guard and the unscoped read is server-side, not a screen; the contract-approval submit endpoint (the app endpoint that reads a contract with _rbac/_multitenancy false) answers 403 to a non-admin of another organisation and never calls submitForApproval, and the owner check reads only the contract's _organisation and refuses other organisations, blank organisations and unloadable contracts; mutation-checked (dropping the controller guard fails it) -->
- GIVEN an app endpoint that reads a contract with `_rbac: false` or `_multitenancy: false`
- WHEN a user whose active organisation is not the contract's owner, and who is not an admin, calls it
- THEN the endpoint MUST refuse before the unscoped read is issued

### Requirement: Every route touching gebruik, koppeling, or contract objects MUST have a documented, tested authorization posture (REQ-007)

Every entry in `appinfo/routes.php` whose controller method reads a `gebruik`, `koppeling`, or `contract` OpenRegister object MUST be enumerated with its current authorization guard (auth annotation, role check, relationship check, or "denied by OR schema RBAC") and MUST be covered by at least one automated test exercising both an allowed and a denied case, so future additions to this route surface cannot silently reintroduce a leak.

#### Scenario: Audit table covers every gebruik/koppeling/contract route

<!-- @e2e exclude covered by tests/Unit/Controller/VendorVisibilityRouteAuditTest.php::testEveryTouchingRouteIsInTheAuditTable (phpunit) — the audit is a repository document, not a page; the test enumerates the gebruik/koppeling/contract routes from appinfo/routes.php and fails on any route without a row in docs/security/vendor-visibility-rbac.md -->
- GIVEN `appinfo/routes.php`
- WHEN the routes touching the `gebruik`, `koppeling`, and `contract` schemas are enumerated (by controller/method cross-reference)
- THEN each route MUST appear in the audit with its documented authorization posture
- AND no such route MUST be left undocumented

#### Scenario: Undocumented or unguarded route fails review

<!-- @e2e exclude covered by tests/Unit/Controller/VendorVisibilityRouteAuditTest.php::testEveryTouchingRouteIsInTheAuditTable (phpunit) — review is CI, not a page; a new gebruik/koppeling/contract route without an audit row turns this unit test red, and testEveryNamedTestExists fails on a row whose covering test does not exist -->
- GIVEN a route added to `appinfo/routes.php` after this capability lands that reads a gebruik, koppeling, or contract object
- WHEN it lacks both a documented authorization posture and a covering test
- THEN it MUST be treated as a spec violation of this requirement and blocked at review

### Requirement: `gebruik`, `koppeling`, and `organisatie` schema-level RBAC reads MUST deny cross-organisation access for `gebruik-beheerder` (REQ-008)

The `gebruik`, `koppeling`, and `organisatie` schemas' OpenRegister `authorization.read` rules MUST NOT grant `gebruik-beheerder` an unscoped (bare) read. Any `gebruik-beheerder` read of these schemas issued through OpenRegister's standard, RBAC-enabled object API (i.e. any read that does not bypass RBAC with `_rbac: false`) MUST be denied unless the caller's active organisation matches the object's `_organisation` field, or — for `gebruik` specifically — the object's `afnemer` field. This closes the gap identified in this change's `context-brief.md`: `koppeling` and `organisatie` have no app-local controller, so a read of either schema through the generic OpenRegister object API was gated solely by this schema config, and the bare `gebruik-beheerder` grant let any `gebruik-beheerder` read every other organisation's koppelingen and organisaties. This requirement is a schema-level, defense-in-depth complement to REQ-003's existing app-level `gebruik` scoping — it does not replace or alter REQ-003, REQ-005, or the `deelnames-gebruik` capability. `gebruik.deelnemers` (array-membership sharing) is explicitly and deliberately NOT expressible as a schema-RBAC match condition today (OpenRegister's `OperatorEvaluator` has no array-contains operator) and remains an accepted residual enforced only by the app-level `deelnames-gebruik` path per REQ-005 — this MUST NOT be silently treated as covered by this requirement.

#### Scenario: gebruik-beheerder is denied another organisation's koppeling via the generic object API
@e2e exclude The denial is OpenRegister's schema read rule; tests/Unit/Settings/SchemaReadDecisionTest.php::testAConnectionOfAnotherOrganisationIsDenied evaluates the shipped read rules for a gebruik-beheerder of another organisation, and goes red when the organisation match is dropped.
- GIVEN a koppeling object owned by (`_organisation`) organisation B
- AND a user in the `gebruik-beheerder` group whose active organisation is A, not B
- WHEN the user reads the koppeling via OpenRegister's standard object API, not the app's `_rbac:false` bypass
- THEN the read MUST be denied, empty result or 404, governed by the schema RBAC rule
- AND no field of B's koppeling object MUST be returned

#### Scenario: gebruik-beheerder is denied another organisation's non-public organisatie record via the generic object API
@e2e exclude The denial is OpenRegister's schema read rule; tests/Unit/Settings/SchemaReadDecisionTest.php::testANonPublicOrganisationOfAnotherOrganisationIsDenied evaluates the shipped read rules for a gebruik-beheerder of another organisation, and goes red when the organisation match is dropped.
- GIVEN an organisatie object owned by (`_organisation`) organisation B that does not satisfy any of the schema's public match rules, for example its status is not Actief
- AND a user in the `gebruik-beheerder` group whose active organisation is A, not B
- WHEN the user reads the organisatie object via OpenRegister's standard object API
- THEN the read MUST be denied
- AND no field of B's organisatie object MUST be returned

#### Scenario: gebruik-beheerder is denied another organisation's gebruik record via the generic object API
@e2e exclude The denial is OpenRegister's schema read rule; tests/Unit/Settings/SchemaReadDecisionTest.php::testAUsageOfAnotherOrganisationIsDenied evaluates the shipped read rules for a gebruik-beheerder of another organisation, and goes red when the organisation match is dropped.
- GIVEN a gebruik object owned by (`_organisation`) organisation B with afnemer also organisation B
- AND a user in the `gebruik-beheerder` group whose active organisation is A, not B
- WHEN the user reads the gebruik object via OpenRegister's standard object API
- THEN the read MUST be denied
- AND no field of B's gebruik object MUST be returned

#### Scenario: gebruik-beheerder retains read access to their own organisation's koppeling, organisatie, and gebruik records
@e2e exclude The denial is OpenRegister's schema read rule; tests/Unit/Settings/SchemaReadDecisionTest.php::testTheOwnOrganisationsRecordsAreRead evaluates the shipped read rules for a gebruik-beheerder of another organisation, and goes red when the organisation match is dropped.
- GIVEN a koppeling, an organisatie, and a gebruik object each owned by (`_organisation`) organisation A
- WHEN a user in the `gebruik-beheerder` group whose active organisation is A reads each object via OpenRegister's standard object API
- THEN all three reads MUST succeed

#### Scenario: gebruik-beheerder retains read access to a gebruik record where their organisation is the afnemer but not the owner
@e2e exclude The denial is OpenRegister's schema read rule; tests/Unit/Settings/SchemaReadDecisionTest.php::testAUsageWhereTheOrganisationIsTheConsumerIsRead evaluates the shipped read rules for a gebruik-beheerder of another organisation, and goes red when the organisation match is dropped.
- GIVEN a gebruik object owned by (`_organisation`) organisation B with afnemer set to organisation A
- WHEN a user in the `gebruik-beheerder` group whose active organisation is A reads the gebruik object via OpenRegister's standard object API
- THEN the read MUST succeed

