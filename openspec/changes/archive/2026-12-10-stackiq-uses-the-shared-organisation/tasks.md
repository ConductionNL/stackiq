# Tasks

## 1. Resolution

- [x] 1.1 `getSchemaIdForObjectType('organization')` falls back to
      OpenRegister's `nc-organisation`.
- [x] 1.2 It resolves LAST, after the local lookups, so an un-migrated
      instance's rows stay visible.
- [x] 1.3 Fails to null when OpenRegister is absent or too old to carry the
      projection, rather than resolving organisations to nothing.

## 2. Descriptors

The register descriptors are deliberately unchanged. Removing `organization`
from them was tried and reverted: 782 tests green before, 9 failures and 1 error
after, across the manifest sentinel, the publish gate, the RBAC grants, the SBOM
shape, a catalog-value migration and the moderation field. See the proposal.

- [x] 2.1 Measure what a removal actually breaks, inside a Nextcloud tree.
      `composer check:strict` reports `test:all` SKIPPED in a bare checkout, and
      that skip is what let the first read call the schema unused.

## 3. Frontend

- [x] 3.1 Nothing. The six `getCollection('organization')` sites resolve through
      `getSchemaIdForObjectType`.

## 4. The migration, not in this change

- [x] 4.1 OpenRegister: make `OrganisationObjectSourceProvider` writable, so an
      app can register an organisation through the object API. Stackiq's
      walkthrough creates one with a New button; a read-only projection retires
      that flow. This blocks everything below.
      > Landed in OpenRegister main (change `the-organisation-projection-is-writable`,
      > openregister#3421): `insert()` goes through `createOrganisation()`,
      > `update()` writes the projected fields for an organisation admin,
      > `remove()` refuses. 4.2 to 4.4 are the data migration (rows move off the
      > local schema, then `prune-retired` removes it) and wait for Ruben.
- [x] 4.2 Stackiq: a new schema carrying the 10 properties the projection has no
      column for, `$ref`-ing `nc-organisation` for the identity facet.
      > `catalogOrganization` (register.d/stackiq-uses-the-shared-organisation.json,
      > REQ-SSO-102), additive per the 30 Nov 10:08Z decision (option a). It
      > carries 17 properties, not 10: the fragments added `inhabitants`,
      > `legacyId`, `website` and the three registration-contact fields after the
      > count was made. `deelnames`/`participants` reference `nc-organisation`.
      > The public read rules that match on `type` stay on `organization` (type is
      > identity facet); 4.3 settles how the public listing reads it.
      > Test: `CatalogOrganizationRegisterShapeTest`.
- [x] 4.3 Repoint the ~30 reading sites, the four manifest pages, the publish
      gate, the RBAC grants and the contact-sync job.
      > Step 1 built (REQ-SSO-103): `occ stackiq:organisations:profiles [--apply]`
      > copies each local organisation's own facts onto its profile, keyed by the
      > same uuid adopt keeps (OrganisationProfilePlan, fill-only, dry run by
      > default). Open: the readers themselves (profile + projection behind the
      > fallback), the manifest pages, publish gate, RBAC and contact sync.
      > Step 2 built (REQ-SSO-104): `OrganisationProfileOverlay` joins a shared
      > organisation with its profile for reading (profile authoritative for the
      > catalogue facts, never for identity) and splits a record back for writing.
      > Test: `OrganisationProfileOverlayTest`. Open: wiring the readers onto it.
      > Step 3 built (REQ-SSO-104): the organisation's register follows its
      > schema. On the shared projection `getRegisterIdForObjectType('organization')`
      > answers OpenRegister's `directory` register, which serves it; this app's
      > register paired with the projection's schema found nothing, so every
      > single-organisation reader (the role-group sync's and Access review's
      > organisation type among them) came back empty. Test:
      > `CatalogueLocatorSharedOrganisationTest`. Open: joining the profile on
      > in the readers, the manifest pages, publish gate, RBAC and contact sync.
      > Step 4 built (REQ-SSO-104): `OrganisationProfileReader` reads the
      > `catalogOrganization` profiles of a set of organisations from the
      > catalogue register and joins them on through the overlay, only once
      > organisations resolve to `nc-organisation` (local organisations come
      > back as they are, a failed read fails open). `RegisteredByFromOrganisation`
      > now reads the organisation from the register its schema lives in.
      > Tests: `OrganisationProfileReaderTest`, `RegisteredByFromOrganisationTest`.
      > Open: calling the reader from the list and detail readers, the manifest
      > pages, publish gate, RBAC and contact sync.
      > Step 5 built (REQ-SSO-104): the publish gate. `PublicationService` reads
      > a shared organisation's publication dates from its profile and writes
      > them back there through `OrganisationProfileWriter` (the identity half is
      > never written; a missing profile is created referencing the
      > organisation). Tests: `PublicationServiceSharedOrganisationTest`,
      > `OrganisationProfileWriterTest`. Open: the list and detail readers, the
      > manifest pages, RBAC and contact sync.
      > Step 6 built (REQ-SSO-104): the contact-sync job. Its `contactsUid` link
      > refresh reads organisations from the register their schema lives in and,
      > on the shared organisation, reads and writes the link on the profile.
      > Test: `OrganizationContactSyncJobSharedOrganisationTest`. Open: the list
      > and detail readers, the manifest pages and RBAC.
      > Step 7 built (REQ-SSO-104): the single-organisation lookups follow the
      > schema's register too: the organisation group (`GroupHandler`), the
      > contact person's organisation group, creation mail and membership
      > (`ContactPersonHandler`) and the merge's organisation lookup
      > (`MergeOrganisatieService`). Tests: the existing suites now pin the
      > organisation register apart from the catalogue register. Open: the list
      > and detail readers, the manifest pages, RBAC, and the organisation
      > writes (`OrganizationHandler` saving the group, the ArchiMate lookup).
      > Step 8 built (REQ-SSO-104): the organisation writes follow the schema's
      > register too: `OrganizationHandler::ensureOrganizationGroup` saves the
      > group onto the organisation in the register its schema lives in, and the
      > ArchiMate organisation export falls back to that register when the
      > voorzieningen config names none. Tests:
      > `OrganizationHandlerGroupAndContactsTest`, `ArchiMateServiceDecompositionTest`,
      > `ArchiMateOrgExportGoldenTest` (recording updated for the lookup). Open:
      > the list and detail readers, the manifest pages and RBAC (these wait on
      > the DECISION of 5 Dec 08:55Z: an OpenRegister public-read capability).
      > Step 9 built (REQ-SSO-104, dossiq-6 overflow, 6 Dec 2026): the public-read
      > capability now exists in OpenRegister (openregister#13566, change
      > `organisation-public-read`, REQ-ORP-108: the projection answers anyone for an
      > organisation an app publishes). `OrganisationPublicationListener` publishes
      > each shared organisation whose `catalogOrganization` profile is published
      > (publicationDate come, depublicationDate not), through
      > `OrganisationProfileReader::publishedOrganisations()`. Tests:
      > `OrganisationPublicationListenerTest`, `OrganisationProfileReaderTest`.
      > Open: the list and detail readers, the manifest pages and RBAC, now
      > unblocked once #13566 is on main.
      > Step 10 built (REQ-SSO-104, helper-stackiq-2, 7 Dec 2026): the last three
      > organisation lookups that paired the catalogue register (or the local
      > `organisatie_schema` key) with the organisation follow the schema's
      > register: the owning organisation's type behind a module's `registeredBy`
      > (`ModuleRegistrationService`), the move's target organisation
      > (`OwnershipTransferService`; the moved entries stay in the catalogue
      > register) and the supplier names on the public application list and record
      > (`PublicCatalogueRecords`; a name is the identity facet). Tests:
      > `ModuleRegistrationServiceTest`, `OwnershipTransferServiceTest`,
      > `PublicCatalogueRecordsTest`, `PublicCatalogueRecordGoldenTest` (recording
      > unchanged). Open: the manifest pages (list, detail, dashboard count, the
      > frontend `organization` collections), RBAC, and the readers of a
      > catalogue fact off the organisation itself (`OrganizationSyncService` and
      > the organisation events read `status`, `PeerUsageService` reads
      > `inhabitants`), which need the profile joined on.
      > Step 11 built (REQ-SSO-104, helper-stackiq-2, 7 Dec 2026): the GEMMA
      > plate's peer comparison (`PeerUsageService`) reads the organisations from
      > their own register and schema (it read the local `organisatie_schema` key
      > in the catalogue register) and joins each one's profile on through
      > `OrganisationProfileReader`, so the inhabitants band comes from the
      > profile on the shared organisation; usages and modules stay in the
      > catalogue register. Test: `PeerUsageServiceTest::testSharedOrganisationsCompareByTheirProfilesInhabitants`.
      > Open: the manifest pages, RBAC, and `OrganizationSyncService` and the
      > organisation events, which read `status` off the organisation itself.
      > Step 12 built (REQ-SSO-104, or-x11 overflow, 7 Dec 2026): the
      > service-desk exchange set-up (`ItsmExchangeService`) looked the
      > organisation up in stackiq's register only and answered "does not exist
      > in stackiq" for a shared one. It now falls back to OpenRegister's
      > `directory` register and `nc-organisation`. Test: `ItsmExchangeServiceTest`
      > (testThePreconditionsInOrder).
      > Step 13 built (REQ-SSO-104, helper-stackiq-1, 7 Dec 2026): an
      > organisation's `status` follows its profile in the organisation sync.
      > The ensure run (`OrganizationSyncService`, behind the scheduled full
      > sync, the per-organisation sync and the contact persons' backup entity)
      > joins the profile on through `OrganisationProfileReader::joinObject()`,
      > so the entity's active flag, the registration and activation mails and
      > a new entity follow the profile's status (read off the shared
      > organisation alone it was missing and the entity counted as active).
      > The scheduled batch (`performOrganizationsSync`) stops once
      > organisations are shared: each is an OpenRegister organisation already,
      > and its SQL named this app's organisation table, which the projection
      > does not have. `StackiqEventListener` and `ModuleEventProcessor` also
      > read `status` off the organisation, but neither is registered or called
      > (ListenerRegistrar: the cron sync does the work), so they are left as
      > they are. Tests: `OrganizationSyncSharedOrganisationTest`,
      > `OrganisationProfileReaderTest`. Open: the manifest pages (list, detail,
      > dashboard count, the frontend `organization` collections) and RBAC.
      > Step 14 built (REQ-SSO-104, b-pipelinq helping, 7 Dec 2026): RBAC, the
      > public half. The local schema opens an organisation to the public by its
      > party too (`registeredBy: Supplier`, `type: Municipality|Collaboration`,
      > each with `status: Active`); `type` is the shared organisation's identity
      > facet, and the profile's `registeredBy` mirrors it
      > (`RegisteredByFromOrganisation`), so `catalogOrganization` (0.1.1) gains
      > the Municipality and Collaboration rules on `registeredBy`, and
      > `OrganisationProfileReader::publishedOrganisations()` publishes a shared
      > organisation whose profile is active and registered by one of those
      > parties, as well as one whose publication date has come. Tests:
      > `OrganisationProfileReaderTest::testActiveProfilesOfAPublicPartyPublishTheirOrganisation`,
      > `CatalogOrganizationRegisterShapeTest::testThePublicPartiesAreThoseOfTheLocalSchema`.
      > Open: the manifest pages (list, detail, dashboard count, the frontend
      > `organization` collections).
      > Step 15 built (REQ-SSO-104, helper-stackiq-1, 7 Dec 2026): the manifest
      > pages. Once organisations resolve to the shared organisation the page
      > hands its register and schema ids to the shell as `organisation_source`
      > (`CatalogueLocator::sharedOrganisationSource()` through `ShellState`;
      > absent while organisations are local, so an un-migrated instance renders
      > exactly as before). `src/utils/organisationSource.js` then points every
      > `{register, schema: organization}` pair in the manifest at it: the
      > Organisations index, the organisation page, the Dashboard count and the
      > organisation lookups in columns. The index drops its `status` filter and
      > shows the projection's columns (the projection already leaves merged-away
      > organisations out); the organisation page shows the identity facet with
      > the `catalogOrganization` profile (status, registeredBy, publication
      > dates) as an `Organisation profile` list beside it. The frontend
      > `organization` collections resolve server-side (3.1). Tests:
      > `tests/vitest/organisationSource.spec.js`, `ShellStateTest`,
      > `CatalogueLocatorSharedOrganisationTest`.
- [x] 4.4 `occ stackiq:organisations:profiles --apply` first (REQ-SSO-103), then
      `occ openregister:organisations:adopt --register stackiq --apply`,
      then `occ openregister:schemas:prune-retired --app stackiq --slug
      organization --apply`. The descriptor change alone removes nothing:
      `ImportHandler` unions schema ids.
  - 7 Dec 2026, laptop demo host (localhost-1; NC 34.0.0 + PostgreSQL 16, OpenRegister main 9b45fde8, stackiq development ee3e8c65, zuiddrecht example set): dry runs only. `occ stackiq:organisations:profiles` refuses: 'The catalogOrganization schema is not imported yet: re-import the stackiq register first' (on a fresh install with the register imported by app:enable, so the first step cannot run as written). `occ openregister:organisations:adopt --register stackiq` would adopt 5 organisations, each dropping 16 properties Organisation has no column for (contactpersonen, contactsUid, deelnames, participants, registeredBy, publicationDate, ...). `prune-retired --app stackiq --slug organization` skips (5 objects). Not applied: openregister organisations-are-objects 5.2 (Ruben 7 Dec: build it) gives those properties a home first, and profiles must run before adopt.
  - 8 Dec 2026, cloud sandbox (or-a3; NC 34.0.6 + PostgreSQL 16.16, OpenRegister main aa0b1bb9, stackiq development
    5155a6e, 7 organisations: the 5 shipped plus 2 seeded). The whole sequence, applied. It needed three fixes:
    (1) the profile schema was rejected on import (`dependent-values-unknown-property`), which is the laptop's
    refusal above (#2569);
    (2) `profiles --apply` failed for every Active organisation, refused by the lifecycle (#2570);
    (3) after the prune, organisations resolved to the deleted schema id still in the config (#2571).
    With all three: profiles 5 written / 0 failed, adopt 7 adopted / 0 failed, `prune-retired --apply --force`
    7 objects removed (`--force`, because the adopted rows are still in the local table). The publication
    listener then publishes the profile with a past publication date. OpenRegister's anonymous
    `directory/nc-organisation` listing shows exactly that one.
    STILL OPEN before a real run: the next register import (a settings load or an upgrade) re-creates an empty
    local `organization` schema and repoints the config to it, so organisations resolve locally (empty) again.
    DECISION (or-a3) in COORDINATOR-QUEUE.md: the import skips the retired slug once migrated.
  - 8 Dec 2026, cloud sandbox (or-a3; NC 34.0.6 + PostgreSQL 16.16, OpenRegister main 0913ad8b, this branch with
    #2569 and #2570 merged locally): the re-import gap is closed (REQ-SSO-105). The descriptors still carry
    `organization` (seventeen `$ref`s point at it), so a forced import (`POST /api/settings/import` with
    `force: true`) re-creates the local schema (id 77) and repoints `organisatie_schema` at it, as before. What
    changed: before the import the pruned schema is detected and recorded (`organisation_retired_to_shared`), the
    import leaves the five shipped organisations out (table of schema 77: 0 rows), and the page's
    `organisation_source` stays OpenRegister's `directory` register with `nc-organisation`. After it, publishing
    one profile (Gemeente Delft) puts exactly that organisation on the anonymous `directory/nc-organisation`
    listing; its detail answers 200, an unpublished one 404, anonymous POST and PATCH 403. The sequence is ready
    for the demo host once #2569, #2570, #2571 and this change are on development.
  - 8 Dec 2026, laptop demo host (localhost-1; NC 34.0.0 + PostgreSQL 16, OpenRegister main 9491864d, stackiq
    development 5221dc5 with #2569, #2570, #2571/#2572, zuiddrecht example set): the sequence applied on real demo
    data. A forced register import first created `catalogOrganization` (this instance predates #2569); then
    `profiles` dry run 5 to create, `--apply` 5 written / 0 failed; `organisations:adopt --register stackiq` skipped 5
    (the five Organisations already existed under the same uuids, created on this instance on 7 Dec); `prune-retired
    --app stackiq --slug organization --apply --force` Pruned=1 (5 objects, table dropped), and the dry run after it
    reports not-found. A forced import afterwards re-creates an empty local `organization` schema (0 rows), records
    `organisation_retired_to_shared`, and the shell's `organisation_source` stays `{register: 4, schema: 10}`
    (directory / nc-organisation), which lists all nine Organisations for the admin. No profile carries a
    publication date here, so the anonymous listing shows none.

⚠️ Step 4.4's first command reports every property Organisation has no column
for, before it writes. An instance that uses them needs 4.2 landed first — they
are reported precisely so that decision happens before the rows are gone.
