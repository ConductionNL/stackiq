---
capability: portal-contribution
status: implemented
built_by: openspec/changes/archive/2026-10-07-portal-contribution
---

# portal-contribution Specification

**Status**: implemented
**Scope**: stackiq
**OpenSpec changes**:
- [portal-contribution](../../changes/archive/2026-10-07-portal-contribution/) _(archived 2026-10-07)_ — ADR-046 provider class with `vendor-org` + `participant-org` organisatie-scoped read manifests, `via` one-hop joins, field whitelists, unit tests (kind: code)

## Purpose

Software Catalog contributes read surfaces to portaliq, the shared external
portal for people without Nextcloud accounts (hydra ADR-046, contribution
contract v2.1). The contribution is one plain, dependency-free provider class
(`OCA\Stackiq\Portal\PortalContributionProvider`, duck-typed by FQCN —
inert without portaliq) that declares, for the `vendor-org` (software supplier)
and `participant-org` (municipality/collaboration) audiences, the OpenRegister
collections a portal subject may read — each scoped to the subject's own
`organisatie` UUID (claim `organisationId`) and field-projected so no other
organisation's data leaks. Adopting it lets the catalog retire its managed-NC-
account provisioning for external contactpersonen and its anonymous public API
sprawl (see the change's design.md).

## Requirements

Detailed requirements (REQ-PORT-001 … REQ-PORT-004) are defined in the active
change's delta spec —
[`openspec/changes/portal-contribution/specs/portal-contribution/spec.md`](../../changes/portal-contribution/specs/portal-contribution/spec.md)
— and are merged here by `openspec sync` when the change is archived. The
umbrella requirement below anchors the capability until then.

### Requirement: Software Catalog ships the ADR-046 read contribution (REQ-PORT-000)

The app MUST serve its entire portal contribution through the single artefact
this capability owns: the plain, dependency-free
`OCA\Stackiq\Portal\PortalContributionProvider` class (duck-typed by
FQCN, inert without portaliq). Every declared collection MUST be scoped to the
subject's `organisatie` UUID (directly or via a single one-hop join) and
field-projected to exclude staff-only and counterparty-organisation columns. No
other portal logic, UI, or dependency may exist in stackiq, and no
create or endpoint action ships in this wave.

#### Scenario: Contribution surface is exactly the provider class

- GIVEN a stackiq checkout at this capability's `in-progress` (or later) status
- WHEN portaliq's registry (contract v2) discovers and duck-types the provider
- THEN the whole contribution resolves from `lib/Portal/PortalContributionProvider.php`
- AND removing that file removes the contribution without affecting any other app behaviour
- @e2e exclude backend-only contract surface with no stackiq UI; the portal renders inside portaliq — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Provider is a plain, dependency-free class (REQ-PORT-001)

The app MUST ship `OCA\Stackiq\Portal\PortalContributionProvider` as a
plain PHP class: no imports from portaliq, no `implements` clause, no `info.xml`
dependency on portaliq, and no constructor dependencies. Portaliq discovers it by
convention FQCN and duck-types it via `method_exists` (never `instanceof`), so
without portaliq installed the class MUST be inert and MUST NOT change any app
behaviour (ADR-046 amendment A1).

#### Scenario: Provider constructs standalone

- GIVEN a PHP runtime where portaliq is not installed and no portaliq class is autoloadable
- WHEN `new PortalContributionProvider()` is called
- THEN the class instantiates without error
- AND it declares no `implements` clause and no `use` of any portaliq symbol
- @e2e exclude backend-only contract class with no stackiq UI surface; the portal renders inside portaliq — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Provider declares both v2 and v1 audience methods (REQ-PORT-002)

The provider MUST implement `getAudiences(): array` returning
`['vendor-org', 'participant-org']` (contract v2, preferred by the registry) AND
`getAudience(): string` returning `'vendor-org'` (v1 fallback), so it works
against both registry generations (ADR-046 amendment A2). The two audiences exist
because the same `gebruik` object is scoped by a different property for each side.

#### Scenario: Audience methods agree

- GIVEN a constructed provider
- WHEN `getAudiences()` and `getAudience()` are called
- THEN `getAudiences()` returns exactly `['vendor-org', 'participant-org']`
- AND `getAudience()` returns `'vendor-org'`
- AND the primary audience is a member of the audiences list
- @e2e exclude backend-only contract methods with no stackiq UI surface — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Contribution is a declarative, organisatie-scoped read manifest (REQ-PORT-003)

`getContribution(array $subject): ?array` MUST return `null` unless
`$subject['audience']` is `'vendor-org'` or `'participant-org'`. For a served
audience it MUST return a declarative manifest labelled `'Stackiq'` with
READ `collections` scoped by the subject's organisation UUID (each collection
carrying `scopeClaim: organisationId`), an `actions` list that is empty for
`participant-org` and holds the claimed-usage row actions of REQ-PORT-006 for
`vendor-org`, and an empty `notifications` list. The manifest MUST be pure data:
no callbacks, no service calls; all subject identity (subjectRef, audience,
organisation, trust) is server-derived by portaliq and MUST NOT be echoed back or
trusted from the client.

For `vendor-org` the collections MUST be, in order: `vendorDiensten`
(schema `catalogService`, scopeField `provider`); `vendorGebruik` (schema `usage`,
scopeField `provider`, `rowActions` `acceptClaimedUsage` and `declineClaimedUsage`);
`vendorContracts` (schema `catalogContract`, `via: service`, scopeField `provider`,
`minTrust: substantial`); `vendorCompliancy` (schema `compliancy`, `via: module`,
scopeField `provider`).

For `participant-org` the collections MUST be, in order: `participantGebruik`
(schema `usage`, scopeField `consumer`); `participantContracts`
(schema `catalogContract`, `via: usage`, scopeField `consumer`, `minTrust: substantial`).

#### Scenario: Vendor subject receives the vendor manifest

- GIVEN a subject array whose `audience` is `'vendor-org'` with a subjectRef, organisation and trust level
- WHEN `getContribution($subject)` is called
- THEN it returns a manifest labelled `'Stackiq'` whose collections are exactly `vendorDiensten`, `vendorGebruik`, `vendorContracts`, `vendorCompliancy`
- AND `vendorContracts` declares `via: service`, scopeField `provider`, and `minTrust: substantial`
- AND `vendorCompliancy` declares `via: module` and scopeField `provider`
- AND `actions` holds exactly `acceptClaimedUsage` and `declineClaimedUsage`, and `notifications` is empty
- @e2e exclude manifest is consumed and rendered by portaliq, not by any stackiq UI — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

#### Scenario: Participant subject receives the participant manifest

- GIVEN a subject array whose `audience` is `'participant-org'`
- WHEN `getContribution($subject)` is called
- THEN it returns a manifest whose collections are exactly `participantGebruik` (scopeField `consumer`) and `participantContracts` (`via: usage`, scopeField `consumer`)
- AND `actions` and `notifications` are both empty
- @e2e exclude manifest consumed by portaliq, no stackiq UI surface — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

#### Scenario: Unserved audience receives null

- GIVEN a subject array whose `audience` is `'client'` (or any unserved value, or absent)
- WHEN `getContribution($subject)` is called
- THEN it returns `null`
- @e2e exclude backend-only fail-closed filter with no stackiq UI surface — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Reads are field-projected to prevent cross-organisation leakage (REQ-PORT-004)

Every collection MUST declare a `fields` whitelist that omits staff-only columns
(at least `gebruik.interneAantekening` and `contract.opmerkingen`) and the
counterparty organisation's contactpersoon (`contract.contactpersoonGebruiker`
on the vendor side; `contract.contactpersoonAanbieder` on the participant side).
Every declared `scopeField` and every projected `fields` entry MUST correspond to
a real property of the register schema it is declared against (for `via`
collections, the `via` property MUST exist on the collection schema and the
`scopeField` MUST exist on the schema the `via` property references). `kwetsbaarheid`
MUST NOT appear as a collection (its organisatie link is an array-membership,
multi-hop path).

#### Scenario: Register-drift pin — every scope and projected field exists on its schema

- GIVEN the shipped `lib/Settings/softwarecatalogus_register.json`
- WHEN each collection across both audiences is checked against it
- THEN every direct collection's `scopeField` is a property of its schema
- AND every `via` collection's `via` property exists on its schema and its `scopeField` exists on the referenced schema
- AND every projected `fields` entry is a property of its collection's schema
- @e2e exclude declarative manifest ↔ register-config invariant with no UI surface — covered by the register-drift PHPUnit test (tests/Unit/Portal/PortalContributionProviderTest.php)

#### Scenario: Staff-only and counterparty columns are never projected

- GIVEN the vendor-org and participant-org manifests
- WHEN their collection `fields` whitelists are inspected
- THEN neither `gebruik` projection contains `interneAantekening`
- AND neither `contract` projection contains `opmerkingen`
- AND the vendor `contract` projection omits `contactpersoonGebruiker` while the participant `contract` projection omits `contactpersoonAanbieder`
- AND no collection uses schema `kwetsbaarheid`
- @e2e exclude backend-only data-minimisation invariant with no UI surface — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: REQ-PORT-005 Stackiq offers the published applications as a public record list

The portal contribution SHALL declare a public record list `softwareCatalogue` on every audience it serves, naming the provider methods `publicCatalogue` and `publicCatalogueEntry`. `publicCatalogue()` SHALL return the published applications as `{id, title, subtitle}`, the subtitle naming the supplier and the licence, bounded at 500. `publicCatalogueEntry(id)` SHALL return the application as `{title, subtitle, summary, columns, rows}` with its reference components as rows, and SHALL return null for an application that is not published. An application is published when its publication date is set and not in the future and its depublication date is empty or in the future.

#### Scenario: A visitor finds a published application
@e2e exclude The list is read by portaliq without a session; tests/Unit/Service/PublicCatalogueRecordsTest.php asserts the entries and the record, and portaliq's site test places the block.

- **GIVEN** OpenZaak, published yesterday by Conduction with licence EUPL-1.2 and the reference component Zaakregistratiecomponent
- **WHEN** portaliq asks stackiq for the `softwareCatalogue` list and then for OpenZaak's record
- **THEN** the list holds OpenZaak with the subtitle "Conduction · EUPL-1.2"
- **AND** the record names Zaakregistratiecomponent in its rows

#### Scenario: An unpublished application stays out
@e2e exclude A publication rule; tests/Unit/Service/PublicCatalogueRecordsTest.php asserts that drafts, future publications and depublished applications are left out and that their record is null.

- **GIVEN** an application without a publication date and one depublished last week
- **WHEN** portaliq asks for the list or for either record
- **THEN** neither is in the list and both records are null

### Requirement: A supplier answers a claimed usage from the portal (REQ-PORT-006)

The `vendor-org` manifest SHALL declare the endpoint row actions `acceptClaimedUsage` and
`declineClaimedUsage` (`type: endpoint-forward`, method `POST`, `rowField: usageId`, endpoints
`/apps/stackiq/api/portal/claimed-usage/accept` and `/decline`), and `vendorGebruik` SHALL list both
in `rowActions`. The endpoints SHALL answer 401, and record nothing, without a valid `X-Portal-Subject`
assertion signed with portaliq's `jwt_signing_secret`, and 403 for a subject whose audience is not
`vendor-org`. They SHALL take the user from the assertion's `sub`, never from the request body. The
answer SHALL be recorded only when that user is a member of the usage's `provider` organisation in
OpenRegister and another organisation owns the usage; the check SHALL run before the write. It SHALL
be recorded as on the organisation page (REQ-010): `providerResponse` `accepted` or `declined`, the
date, and the answering user, without deleting the usage. A usage that is not found SHALL answer 404,
a refused answer 403, a missing `usageId` 400.

#### Scenario: A Centric contact accepts a claim on the portal
@e2e exclude server-to-server receiver; the portal button is portaliq's row action. Covered by tests/Unit/Controller/PortalClaimedUsageControllerTest.php::testTheAssertedUserAnswersTheForwardedUsage and tests/Unit/Service/ClaimedUsagePortalAnswerTest.php::testAMemberOfTheProviderAnswers
- GIVEN Gemeente Zuiddrecht registered that it uses Suite4Gemeenten of Centric, and Carla is a member of Centric
- WHEN Carla chooses "Accept claim" on that row in the supplier portal
- THEN the usage records `providerResponse: accepted` by `carla`, and stays Zuiddrecht's record

#### Scenario: Someone outside the provider cannot answer
@e2e exclude a forged forward needs a second organisation's portal session; covered by tests/Unit/Service/ClaimedUsagePortalAnswerTest.php::testAnyoneElseIsRefusedBeforeAWrite
- GIVEN a portal subject who is not a member of the usage's provider, or a usage the provider owns itself
- WHEN the answer is forwarded
- THEN the answer is 403 and nothing is written

#### Scenario: A call without portaliq's assertion
@e2e exclude an API-level refusal; covered by tests/Unit/Controller/PortalClaimedUsageControllerTest.php::testWithoutAValidAssertionNothingIsAnswered
- GIVEN no assertion, a forged, expired or session token
- WHEN the endpoint is called
- THEN the answer is 401, the attempt is throttled, and nothing is answered

### Requirement: A client opens one environment on its own page

The client contribution SHALL declare a list page for every client collection, with the
collection's id and label, so every route the portal synthesised before keeps resolving,
and a record page `environment` that is not in the menu, reads one row of
`clientEnvironments`, and uses its `host` as the page heading. The environment list SHALL
NOT carry an inline detail block, so a chosen row opens on the record page.
Under the facts, the record page SHALL show the environment's next maintenance window,
its latest three back-ups and its latest five changes, each read from its own collection
and limited to rows whose `environment` is the open record, with every field labelled in
the client's words. Above them it SHALL show the environment's availability over the last
30 days, read from `clientEnvironmentAvailability` rows of the open record and drawn with
the portal's `availability` display: the figure, one mark per day and each incident.

#### Scenario: The environment list keeps its route

<!-- @e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testClientPagesKeepTheListRoutesAndAddTheEnvironmentPage (phpunit) — the portal reads the manifest through the provider; the test asserts the clientEnvironments page with the label My environments and a page for every other client collection with its table block -->

- **GIVEN** a signed-in client of organisation `org-1`
- **WHEN** the portal reads stackiq's contribution
- **THEN** it holds a page `clientEnvironments` with the label "My environments"
- **AND** a page for every other client collection, each with its table and detail block

#### Scenario: An environment opens on its own page

<!-- @e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testClientPagesKeepTheListRoutesAndAddTheEnvironmentPage (phpunit) — the portal renders the page from the manifest; the test asserts the environment page opens a record of clientEnvironments headed by its host field -->

- **GIVEN** the client's environment list
- **WHEN** the client chooses the environment `zuiddrecht.commonground.nu`
- **THEN** the portal opens the page `environment` for that row
- **AND** its heading reads `zuiddrecht.commonground.nu`

#### Scenario: The environment page shows its maintenance, back-ups and changes

<!-- @e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testClientPagesKeepTheListRoutesAndAddTheEnvironmentPage (phpunit) and ::testEnvironmentCardsReadInTheClientsWords (phpunit) — the portal renders the blocks from the manifest; the tests assert the three record-scoped list blocks, their limits and Dutch labels -->

- **GIVEN** the environment `zuiddrecht.conduction.cloud` with a planned maintenance window,
  four back-up runs and five changes
- **WHEN** the client opens its page
- **THEN** under the facts it shows "Onderhoudsvenster" with the planned window
- **AND** "Back-ups" with the latest three runs, each with what it was and when it finished
- **AND** "Laatste wijzigingen" with the latest five changes and their date

#### Scenario: The environment page shows its availability over 30 days

<!-- @e2e exclude covered by tests/Unit/Portal/PortalContributionProviderTest.php::testClientPagesKeepTheListRoutesAndAddTheEnvironmentPage (phpunit) — the portal draws the block; the test asserts the record-scoped availability block, its display and period -->

- **GIVEN** the environment `zuiddrecht.conduction.cloud` with one availability row per day
- **WHEN** the client opens its page
- **THEN** it shows "Beschikbaarheid, laatste 30 dagen" with the figure over those days
- **AND** one mark per day, and each incident with its date and duration

## Notes

- Discovery is pull-based from portaliq (`method_exists`, never `instanceof`);
  stackiq registers nothing in `lib/AppInfo/Application.php`.
- `scopeClaim`, `via`, `minTrust` and `fields` are contract-v2.1 fields;
  portaliq's reader currently scopes on `scopeField` alone, so `via` collections
  fail closed until portaliq lands one-hop joins.
- Related ADRs: hydra ADR-046 (+ amendments A1–A7), ADR-022, ADR-005.
