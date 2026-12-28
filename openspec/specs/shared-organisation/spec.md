# shared-organisation Specification

## Purpose
Stackiq reads its organisations from OpenRegister's shared `nc-organisation` projection, with the catalogue's own facts on a `catalogOrganization` profile that references it, so the `organization` slug no longer collides across the fleet. Created by archiving change stackiq-uses-the-shared-organisation.

## Requirements
### Requirement: The organisation is OpenRegister's (REQ-SSO-101)

An organisation lookup MUST resolve to OpenRegister's `nc-organisation`
projection when this app has no local organisation schema of its own.

It MUST resolve LOCALLY FIRST where a local schema exists. The projection always
exists once OpenRegister ships it, so preferring it would win on an instance
that has not yet migrated its rows, and those rows would vanish from every
picker with nothing reporting why.

Resolution MUST fail to null when OpenRegister is absent or carries no
projection, so the local schema still answers.

#### Scenario: A fresh install resolves to the projection

<!-- @e2e exclude covered by tests/Unit/Service/Settings/CatalogueLocatorSharedOrganisationTest.php::testWithNoLocalSchemaItResolvesToTheProjection (phpunit) — the lookup is a service call, not a page; the test builds an instance with no local organisation schema and asserts the lookup answers the projection id -->

- **GIVEN** an instance with no local organisation schema
- **WHEN** an organisation lookup runs
- **THEN** it resolves to `nc-organisation`.

#### Scenario: An un-migrated instance keeps its own rows

<!-- @e2e exclude covered by tests/Unit/Service/Settings/CatalogueLocatorSharedOrganisationTest.php::testALocalSchemaWinsOverTheProjection (phpunit) — the lookup is a service call, not a page; the test builds an instance with a local organisation schema and asserts the lookup answers it, not the projection -->

- **GIVEN** an instance whose local organisation schema still holds rows
- **WHEN** an organisation lookup runs
- **THEN** it resolves to the local schema, not the projection.

#### Scenario: A missing projection does not blank the lookup

<!-- @e2e exclude covered by tests/Unit/Service/Settings/CatalogueLocatorSharedOrganisationTest.php::testAMissingProjectionFallsThroughToTheLocalSchema (phpunit) — the lookup is a service call, not a page; the test removes the projection and asserts the local schema id still comes back -->

- **GIVEN** an OpenRegister with no `nc-organisation`
- **WHEN** an organisation lookup runs
- **THEN** it falls through to the local schema rather than resolving to nothing.

### Requirement: The catalogue's own facts sit on a profile of the shared organisation (REQ-SSO-102)

The register MUST carry a `catalogOrganization` schema in the stackiq register
that holds every property of the local `organization` schema the
`nc-organisation` projection has no column for, and none of the properties the
projection carries (name, description, summary, OIN, TOOI, RSIN, KvK, PKI,
image, type, registration status).

Its `organization` property MUST `$ref` `nc-organisation`, so the identity facet
is read from the shared organisation and never copied. Organisation-to-organisation
references on the profile (participations) MUST `$ref` `nc-organisation` too.

The profile MUST keep the read grants of the local schema that match on fields
it carries: the organisation-scoped `gebruik-beheerder` and `aanbod-beheerder`
reads and the public `publicationDate <= $now` gate. Adding it MUST NOT change
the local `organization` schema: the readers move in a later step.

#### Scenario: The profile carries what the projection lacks

<!-- @e2e exclude covered by tests/Unit/Service/CatalogOrganizationRegisterShapeTest.php::testTheProfileCarriesWhatTheProjectionLacks (phpunit) — the schema shape is shipped register configuration read from the merged register; the test asserts the property split -->

- **GIVEN** the merged register configuration
- **WHEN** the `catalogOrganization` schema is read
- **THEN** every `organization` property outside the projection's identity facet is on it
- **AND** no identity-facet property is on it.

#### Scenario: The identity is referenced, not copied

<!-- @e2e exclude covered by tests/Unit/Service/CatalogOrganizationRegisterShapeTest.php::testTheIdentityIsReferencedNotCopied (phpunit) — the schema shape is shipped register configuration read from the merged register; the test asserts the required $ref -->

- **GIVEN** the `catalogOrganization` schema
- **WHEN** its `organization` property is read
- **THEN** it is required and `$ref`s `nc-organisation`.

#### Scenario: An unpublished profile is not public

<!-- @e2e exclude covered by tests/Unit/Service/CatalogOrganizationRegisterShapeTest.php::testReadGrantsMatchOnlyFieldsTheProfileCarries (phpunit) - the gate is a read rule of the shipped schema that OpenRegister evaluates; the test asserts the public grant matches publicationDate not after now and that no bare public read exists, and goes red when the gate is changed -->

- **GIVEN** a profile without a `publicationDate`
- **WHEN** an anonymous reader asks for it
- **THEN** the public publication gate does not admit it.

### Requirement: The catalogue's own facts are copied onto the profile before the move (REQ-SSO-103)

`openregister:organisations:adopt` keeps an organisation's uuid but reports,
and does not move, every property OpenRegister's Organisation does not declare.
An administrator MUST therefore be able to copy each local organisation's own
facts onto its `catalogOrganization` profile, keyed by the same uuid, before
running adopt: `occ stackiq:organisations:profiles`.

The command MUST be a dry run unless `--apply` is given, MUST only add (create a
missing profile, fill a profile property that is empty) and never overwrite a
profile value or touch the local organisation, and MUST refuse when the
organisation lookup no longer resolves to a local schema or the profile schema
is not imported.

#### Scenario: An organisation without a profile gets one

<!-- @e2e exclude covered by tests/Unit/Service/Organisation/OrganisationProfilePlanTest.php::testAnOrganisationWithoutAProfileGetsOne (phpunit) — the profile writes are planned by occ stackiq:organisations:profiles, which has no browser surface; the test asserts the planned create and that no identity property is copied -->

- **GIVEN** a local organisation with a status and a Contacts entry and no profile
- **WHEN** `stackiq:organisations:profiles --apply` runs
- **THEN** a profile is created with `organization` set to its uuid and those facts
- **AND** no identity-facet property is copied.

#### Scenario: A profile value is never overwritten

<!-- @e2e exclude covered by tests/Unit/Service/Organisation/OrganisationProfilePlanTest.php::testAProfileValueIsNeverOverwritten (phpunit) — the plan is computed by the occ command, which has no browser surface; the test asserts only empty properties are filled -->

- **GIVEN** a profile whose status differs from the local organisation's
- **WHEN** the command runs with `--apply`
- **THEN** the profile keeps its status and only its empty properties are filled.

#### Scenario: A second run writes nothing

<!-- @e2e exclude covered by tests/Unit/Service/Organisation/OrganisationProfilePlanTest.php::testASecondRunWritesNothing (phpunit) — idempotence of an occ command has no browser surface; the test asserts an empty plan on the second run -->

- **GIVEN** the command has run with `--apply`
- **WHEN** it runs again
- **THEN** it plans no writes.

#### Scenario: A dry run writes nothing

<!-- @e2e exclude covered by tests/Unit/Command/OrganisationProfilesCommandTest.php::testADryRunReportsAndSavesNothing (phpunit) — an occ command without --apply has no browser surface; the test asserts the report and that nothing is saved -->

- **GIVEN** organisations that need profiles
- **WHEN** the command runs without `--apply`
- **THEN** it reports how many profiles it would create and fill, and saves none.

#### Scenario: A migrated instance has nothing to copy

<!-- @e2e exclude covered by tests/Unit/Command/OrganisationProfilesCommandTest.php::testAMigratedInstanceIsRefused (phpunit) — an occ command run against a migrated instance has no browser surface; the test asserts the refusal -->

- **GIVEN** an instance whose organisation lookup resolves to `nc-organisation`
- **WHEN** the command runs
- **THEN** it refuses, saying there is no local organisation schema.

### Requirement: Readers see one organisation across the shared organisation and its profile (REQ-SSO-104)

Once the organisation lookup resolves to `nc-organisation`, a reader MUST be
able to read an organisation as one record: its identity from the shared
organisation and its catalogue facts from the `catalogOrganization` profile that
references it. The profile MUST be authoritative for the catalogue facts and
MUST NOT change an identity property. A writer MUST be able to split such a
record back into the identity half and the catalogue-facts half, so each goes to
the record that stores it.

#### Scenario: A reader sees the identity and the catalogue facts together

<!-- @e2e exclude covered by tests/Unit/Service/Organisation/OrganisationProfileOverlayTest.php::testTheProfileFactsAreJoinedOntoTheOrganisation and ::testTheProfileIsAuthoritativeForTheCatalogueFacts (phpunit) — the join is a service transform of two object lists; the tests assert the joined record, including that a profile name does not replace the organisation name -->

- **GIVEN** a shared organisation and a profile referencing it with a status and a Contacts entry
- **WHEN** the two are joined
- **THEN** the record carries the organisation's name and type and the profile's status and Contacts entry
- **AND** a name on the profile does not replace the organisation's name.

#### Scenario: An organisation without a profile reads as it is

<!-- @e2e exclude covered by tests/Unit/Service/Organisation/OrganisationProfileOverlayTest.php::testAnOrganisationWithoutAProfileReadsAsItIs (phpunit) — the join is a service transform; the test asserts the record is returned unchanged in place -->

- **GIVEN** a shared organisation no profile references
- **WHEN** it is joined
- **THEN** it is returned unchanged, in its place in the list.

#### Scenario: A reader finds a shared organisation in the register that serves it

<!-- @e2e exclude covered by tests/Unit/Service/Settings/CatalogueLocatorSharedOrganisationTest.php::testOnTheProjectionTheRegisterIsTheDirectory and ::testWithALocalSchemaTheRegisterStaysThisApps and ::testWithoutTheDirectoryTheLookupAnswersAsBefore (phpunit) — the register id is a service answer between two apps, not something a page shows; the tests assert all three cases -->

- **GIVEN** the organisation lookup resolves to `nc-organisation`
- **WHEN** a reader asks for the organisation's register
- **THEN** it gets OpenRegister's `directory` register, which serves the projection, not this app's register
- **AND** with a local organisation schema, or without a `directory` register, the register is the one it was before.
- **AND** the voorzieningen register, which every catalogue object lives in, stays this app's register.

#### Scenario: A write goes to where each property lives

<!-- @e2e exclude covered by tests/Unit/Service/Organisation/OrganisationProfileOverlayTest.php::testAJoinedRecordSplitsIntoItsTwoHalves (phpunit) — the split is a service transform; the test asserts the profile half, the identity half and that metadata is in neither -->

- **GIVEN** a joined organisation record
- **WHEN** it is split
- **THEN** the catalogue facts form the profile half, everything else the identity half, and the metadata is in neither.

#### Scenario: The organisation pages read the shared organisation
@e2e exclude covered by tests/vitest/organisationSource.spec.js 'points every organisation pair at the shared organisation and no other pair', 'reads the index, the organisation page and the Dashboard count off the shared organisation', 'drops the index filter on status, which the shared organisation does not carry', 'shows the identity facet on the organisation page with the profile beside it' and 'leaves the manifest as it is while organisations are local' (vitest) - the pages are pointed by a function over the manifest before anything renders; each test asserts one of the four outcomes on the pointed manifest

- **GIVEN** the organisation lookup resolves to `nc-organisation`
- **WHEN** the app's page loads
- **THEN** the Organisations index, the organisation page, the Dashboard's organisation count and the organisation lookups in columns read the `directory` register and `nc-organisation`
- **AND** the index does not filter on `status`, which the shared organisation does not carry
- **AND** the organisation page shows the identity facet with the organisation's profile beside it
- **AND** while organisations are local the pages are exactly as the manifest declares them.

### Requirement: A register import keeps a migrated instance on the shared organisation (REQ-SSO-105)

Once an instance has adopted its organisations into OpenRegister and pruned the local `organization` schema (task 4.4), the system MUST keep resolving organisations to `nc-organisation` for good, also after a later register import (a settings load or an upgrade) re-creates the local schema from the descriptors and repoints the configuration at it. That import MUST NOT seed the shipped organisations into the re-created schema. The descriptors keep the `organization` schema, because other schemas reference it.

#### Scenario: A pruned schema marks the instance as migrated

<!-- @e2e exclude covered by tests/Unit/Service/Settings/CatalogueLocatorSharedOrganisationTest.php::testAPrunedSchemaMarksTheInstanceAsMigrated and ::testTheImportSeesAPrunedSchemaAsMigrated (phpunit) — the lookup and the import ask a service that reads and writes the retired marker; the tests assert the marker and the resolved schema id -->

- **GIVEN** a configured organisation schema that no longer exists, and OpenRegister serving `nc-organisation`
- **WHEN** the organisation lookup runs, or a register import starts
- **THEN** the instance is recorded as migrated and organisations resolve to `nc-organisation`.

#### Scenario: A re-created local schema does not take organisations back

<!-- @e2e exclude covered by tests/Unit/Service/Settings/CatalogueLocatorSharedOrganisationTest.php::testARecreatedLocalSchemaDoesNotTakeOrganisationsBack (phpunit) — a register import re-creating the local schema happens at upgrade time, outside any browser session; the test asserts the lookup still resolves to the projection -->

- **GIVEN** an instance recorded as migrated
- **WHEN** a register import has re-created an empty local `organization` schema and the configuration points at it
- **THEN** organisations still resolve to `nc-organisation`.

#### Scenario: The import leaves the shipped organisations out

<!-- @e2e exclude covered by tests/Unit/Service/SettingsServiceRetiredOrganisationSeedsTest.php::testOnlyTheOrganisationSeedsAreLeftOut (phpunit) — the seed filter runs inside the register import; the test asserts the organisation seeds are dropped and every other seed object is kept -->

- **GIVEN** an instance recorded as migrated
- **WHEN** the register is imported
- **THEN** the seed objects of the `organization` schema are not part of the import, and every other seed object is.

#### Scenario: A fresh or un-migrated instance is unchanged

<!-- @e2e exclude covered by tests/Unit/Service/Settings/CatalogueLocatorSharedOrganisationTest.php::testAFreshOrUnmigratedInstanceIsNotMigrated (phpunit) - the migrated marker is an app-config value; the test asserts a local schema and a fresh instance are not recorded as migrated and keep their lookup, and goes red when a missing schema is marked migrated -->

- **GIVEN** no configured organisation schema, or one that exists
- **WHEN** the lookup runs or the register is imported
- **THEN** the instance is not recorded as migrated and the import seeds the shipped organisations as before.
