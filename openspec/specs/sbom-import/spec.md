# sbom-import Specification

## Purpose
TBD - created by archiving change sbom-import. Update Purpose after archive.
## Requirements
### Requirement: CycloneDX SBOM files are parsed into a normalized component list

`SbomParserService` SHALL parse a CycloneDX JSON document whose
`bomFormat` equals `CycloneDX` and whose `specVersion` is `1.5` or `1.6` into
a list of component records (`name`, `version`, `purl`, `licenses`, optional
`hashes`, optional `type`, `bomRef`) from the document's `components[]`
array. The parser SHALL be a pure service with no dependency on
OpenRegister's `ObjectService` or any HTTP client, so it is unit-testable
against fixture files alone.

#### Scenario: A valid CycloneDX 1.6 document parses into components
<!-- @e2e exclude covered by tests/Unit/Service/SbomParserNormalisationGoldenTest.php::testCycloneDxComponentsNormalise (phpunit) — the parser is a class without dependencies, so it cannot reach OpenRegister or the network; the test parses a recorded document and asserts every component field, and goes red when a field such as the purl is no longer read -->
- **WHEN** `SbomParserService::parse()` is called with a well-formed
  CycloneDX 1.6 JSON document containing three `components[]` entries with
  `name`, `version`, `purl`, and `licenses`
- **THEN** it returns three component records with those fields populated
- **AND** no OpenRegister call and no HTTP call occurs during parsing

#### Scenario: An unsupported bomFormat or specVersion is rejected
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/Unit/Service/SbomParserNormalisationGoldenTest.php::testUnsupportedDocumentsAreRefused (phpunit) — the refusal is the parser's own exception with the offending format and version in its message; the test asserts each message and goes red when an unsupported specVersion is accepted -->
- **WHEN** `SbomParserService::parse()` is called with a JSON document whose
  `bomFormat` is not `CycloneDX`, or whose `specVersion` is not `1.5` or
  `1.6`
- **THEN** the parser throws an `UnsupportedSbomFormatException` naming the
  offending format/version
- **AND** no partial component list is returned

### Requirement: Uploaded SBOM files are bounded in size and JSON-only

The SBOM upload endpoint SHALL reject any upload exceeding the configured
maximum file size (default 10 MB) and any upload that is not valid JSON,
before invoking the parser, and SHALL require admin group membership or
manage-ACL on the target `moduleVersie`'s parent `module`.

#### Scenario: An oversized file is rejected before parsing
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/Unit/Controller/SbomControllerTest.php::testOversizedUploadRejectedBeforeImport (phpunit) — an upload reported one byte over 10 MB gets a 400 with error FILE_TOO_LARGE, and the import service (which runs the parser and writes the components) is never called; the test goes red when the size check moves after the import or the limit is raised -->

- **WHEN** a user uploads an SBOM file larger than the configured maximum
- **THEN** the endpoint responds with an error before `SbomParserService` is
  invoked
- **AND** no `sbomComponent` objects are created or replaced

#### Scenario: A non-JSON file is rejected
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/Unit/Controller/SbomControllerTest.php::testNonJsonUploadRejected (phpunit) — a non-JSON upload gets a 400 with error INVALID_JSON and the JSON parse error in its message, and the import service is never called, so the version's previous components are not replaced; the test goes red when the JSON check is skipped -->

- **WHEN** a user uploads a file that is not valid JSON
- **THEN** the endpoint responds with a 400 error identifying the problem
- **AND** the previous component set for the target `moduleVersie`, if any,
  is left unchanged

#### Scenario: Import requires admin or manage-ACL
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/Unit/Controller/SbomControllerTest.php::testImportRefusesCallerWithNoManageRole and ::testImportRefusesManageGroupWithoutModuleAcl (phpunit) — a caller outside every manage group, and a manage-group member without access to the version's module, both get a 403 and the import service is never called; ::testManageGroupWithModuleAclIsAuthorized shows the allowed case, so the tests go red when either check is dropped -->

- **WHEN** a user without admin group membership and without manage-ACL on
  the target version's module attempts to import an SBOM
- **THEN** the endpoint responds with a 403 error
- **AND** no component objects are created

### Requirement: Imported components persist as OpenRegister objects scoped to a moduleVersie

Each parsed component SHALL persist as an `sbomComponent` OpenRegister object
with a required `moduleVersie` relation, `name`, and the parsed `version`,
`purl`, and `licenses` fields; optional `hashes`, `type`, and `bomRef` SHALL
be stored when present in the source SBOM. No app-local database table SHALL
be introduced (ADR-001).

#### Scenario: A parsed component persists with its moduleVersie relation

@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/Unit/SbomImportServiceTest.php::testImportCreatesOneComponentPerParsedEntry and ::testSavedComponentsCarryVersionPurlTypeBomRefAndHashes (phpunit): an import saves one sbomComponent per parsed entry, each with the target version's moduleVersion, its name, licenses, version, purl, type, bom-ref and hashes; tests/Unit/Service/SbomRegisterShapeTest.php::testSbomComponentIsRegisteredInVoorzieningen asserts the schema carries the relation. The tests go red when the saved purl or version is dropped -->

- **WHEN** an SBOM import for a given `moduleVersie` completes
- **THEN** each parsed component exists as an `sbomComponent` object whose
  `moduleVersie` relation resolves to that version
- **AND** its `name`, `version`, `purl`, and `licenses` match the source SBOM

### Requirement: Re-import replaces the previous component set and is soft-delete aware

The app SHALL replace a `moduleVersie`'s previously imported component set
when a new SBOM is imported for that same version: the previous non-deleted
`sbomComponent` objects for that version SHALL be soft-deleted, and the newly
parsed set SHALL then be created. Already-trashed rows from a prior replace
SHALL NOT be re-processed or double-counted. A failed import SHALL leave the
version with no component set rather than a mixed old/new set.

#### Scenario: A second import replaces the first
<!-- @e2e exclude covered by tests/Unit/Service/SbomImportGoldenTest.php::testImportMatchesTheRecording 'cyclonedx 1.6, previous set' (phpunit) — the recording shows the previous sbomComponent objects deleted before the new set is saved against the same moduleVersion, so the Components tab (a related-objects list on moduleVersion) holds only the new set -->

- **WHEN** a `moduleVersie` already has an imported component set and a user
  imports a new SBOM for the same version
- **THEN** the previously imported `sbomComponent` objects are soft-deleted
- **AND** only the components from the new SBOM appear on the version's
  Components tab afterwards

#### Scenario: A prior replace's trashed rows are not reprocessed
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/Unit/SbomImportServiceTest.php::testAThirdImportDeletesOnlyTheLiveSecondSet (phpunit): the replace asks for the live rows of the version alone and deletes exactly those, so a first cycle's trashed uuids are never named again; the test goes red when the search starts asking for trashed rows -->

- **WHEN** a `moduleVersie` has already had one replace cycle (its first
  component set is soft-deleted, its second is live)
- **AND** a third import runs for the same version
- **THEN** only the live (second) component set is soft-deleted before the
  third set is created
- **AND** the count of soft-deleted `sbomComponent` objects from the first
  cycle does not change

### Requirement: Large imports run in bounded batches with progress reporting

`SbomImportService` SHALL persist and soft-delete `sbomComponent` objects in
bounded batches rather than a single unbounded bulk call. For imports whose
parsed component count exceeds 50, the service SHALL start a
`progress-tracking` operation, update it per batch, and complete it when the
import finishes, exposing the operation id in the import response.

#### Scenario: A large SBOM import reports incremental progress
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/Unit/Service/SbomImportGoldenTest.php::testImportMatchesTheRecording 'large set, progress tracked' (phpunit) — an import of 60 components starts a progress operation, returns its id, updates the progress after the batch and completes the operation with the created count; the test goes red when the 50-component threshold is raised. The recording holds one batch of 60, so the increasing values over several batches stay with ProgressTracker's own tests -->

- **WHEN** an uploaded SBOM parses into more than 50 components
- **THEN** the import response includes an operation id
- **AND** `getProgress(operationId)` returns increasing `processed_items`
  values while the import is in flight
- **AND** the operation reaches `phase = completed` with `percentage = 100`
  when the import finishes

#### Scenario: A small SBOM import completes without a progress operation
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/Unit/Service/SbomImportGoldenTest.php::testImportMatchesTheRecording 'threshold set, not tracked' (phpunit) — an import of exactly 50 components starts no progress operation, returns a null operation id and the final component count in the response; the test goes red when the threshold comparison counts 50 as large -->

- **WHEN** an uploaded SBOM parses into 50 or fewer components
- **THEN** the import completes synchronously
- **AND** the response includes the final component count without requiring
  a progress poll

### Requirement: The module-version detail page shows imported components with summary counts

The `ModuleversieDetail` manifest page SHALL gain a Components tab showing
the imported `sbomComponent` list (name, version, purl, licenses) and summary
counts: total component count, distinct license count, and matched-
vulnerability count (per the matching requirement below).

#### Scenario: The Components tab reflects an import

@e2e tests/e2e/sbom-import.spec.ts
- **WHEN** a user opens the Components tab of a `moduleVersie` that has an
  imported SBOM
- **THEN** the component list shows each component's name, version, purl,
  and licenses
- **AND** the summary counts show the total component count and the count of
  distinct licenses across those components

#### Scenario: A version with no imported SBOM shows an empty state

@e2e tests/e2e/sbom-import.spec.ts
- **WHEN** a user opens the Components tab of a `moduleVersie` with no
  imported component set
- **THEN** the tab shows an empty state with an upload control
- **AND** no summary counts are shown as non-zero

### Requirement: Components are matched against existing kwetsbaarheden without external calls

For each `sbomComponent`, the app SHALL compute (at render time, never
persisted) matches against the existing `kwetsbaarheid` register using two
bounded local strategies: a confirmed match by exact CVE id when the source
SBOM carries CycloneDX VEX vulnerability data, compared against
`kwetsbaarheid.cveCode`; and a possible match by case-insensitive
name/purl-package comparison against `kwetsbaarheid.naam`, scoped to
`kwetsbaarheid` records whose `modules` already reference the version's
parent `module`. No matched-vulnerability reference SHALL be written back to
either the `sbomComponent` or `kwetsbaarheid` schema, and no HTTP request to
an external vulnerability feed (OSV.dev, NVD, or otherwise) SHALL be made by
the import or matching path.

#### Scenario: A component with VEX-declared CVE data gets a confirmed match
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/vitest/sbomVulnerabilityMatch.spec.js confirmedMatches 'matches by exact CVE id (case-insensitive)' (vitest) — a component whose VEX CVE id equals a kwetsbaarheid cveCode is matched as confirmed from the two records alone, nothing stored on the component; the test goes red when the CVE comparison is removed -->

- **WHEN** an uploaded CycloneDX document's `vulnerabilities[]` block
  references a component by `bom-ref` with `id` equal to an existing
  `kwetsbaarheid.cveCode`
- **THEN** that component's Components-tab row shows a confirmed match to
  that `kwetsbaarheid`
- **AND** the match is computed at render time, not stored on the
  `sbomComponent` object

#### Scenario: A component name matching a module-scoped vulnerability gets a possible match
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/vitest/sbomVulnerabilityMatch.spec.js possibleMatches 'matches a module-scoped kwetsbaarheid by name substring' and 'matches the name case-insensitively after trimming' (vitest) — a name contained in the kwetsbaarheid name is a possible match, kept apart from a confirmed one; both go red when the name comparison is removed -->

- **WHEN** a `kwetsbaarheid` record's `modules` includes the parent `module`
  of an imported `moduleVersie`, and one of that version's `sbomComponent`
  names case-insensitively matches (or is contained in) the
  `kwetsbaarheid.naam`
- **THEN** that component's Components-tab row shows a possible match,
  visually distinguished from a confirmed match

#### Scenario: A name match outside the module's own vulnerabilities is not surfaced
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/vitest/sbomVulnerabilityMatch.spec.js possibleMatches 'excludes a same-name kwetsbaarheid NOT linked to the module' (vitest) — a kwetsbaarheid not linked to the parent module never surfaces whatever its name; the test goes red when the module scope is dropped -->

- **WHEN** a `kwetsbaarheid` record's `modules` does NOT include the parent
  `module` of an imported `moduleVersie`, even if a component name would
  textually match that `kwetsbaarheid.naam`
- **THEN** no possible match is shown for that pairing

#### Scenario: Editing a vulnerability changes the match with no re-import
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/vitest/sbomVulnerabilityMatch.spec.js matchComponents 're-computes on edited kwetsbaarheid data with no re-import' (vitest) — the same component list gives no match before and one match after the cveCode is edited, because matches are computed on each render; the test goes red when a match is read from stored data -->

- **WHEN** a `kwetsbaarheid`'s `cveCode` or `naam` is edited after an SBOM
  has already been imported for an affected version
- **THEN** the Components tab's matches reflect the edited `kwetsbaarheid`
  data the next time it is rendered, with no re-import of the SBOM required

#### Scenario: No outbound HTTP call is made during matching
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/vitest/sbomVulnerabilityMatch.spec.js 'the module source contains no fetch/axios/XHR call' and 'match functions return synchronously' (vitest) — matching is a pure computation over the local records; the first test goes red when a fetch call is added to the matcher -->

- **WHEN** the Components tab computes matches for a version's component
  list
- **THEN** the computation reads only the local `sbomComponent` and
  `kwetsbaarheid` OpenRegister data
- **AND** no HTTP request is issued to any external vulnerability or
  advisory service

### Requirement: moduleVersie records SBOM import provenance

The `moduleVersie` schema SHALL gain three optional fields —
`sbomLastImportedAt` (date-time), `sbomFormat` (`cyclonedx-json` |
`spdx-json`), and `sbomFileName` (string) — populated on each successful
import. Existing `moduleVersie` objects SHALL remain valid with these fields
unset.

#### Scenario: A successful import records provenance on the version

@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/Unit/SbomImportServiceTest.php::testImportRecordsProvenanceAndCarriesExistingFieldsForward (phpunit): a successful import saves sbomFormat, sbomFileName and a sbomLastImportedAt on the moduleVersie and keeps its other fields; SbomObjectStoreTest::testRecordProvenance asserts the stored timestamp is a string -->

- **WHEN** an SBOM import for a `moduleVersie` completes successfully
- **THEN** that version's `sbomLastImportedAt`, `sbomFormat`, and
  `sbomFileName` are set to the import's timestamp, format, and source file
  name

#### Scenario: Existing versions are unaffected by the schema addition
@e2e tests/e2e/sbom-import.spec.ts
<!-- @e2e exclude covered by tests/Unit/Service/SbomRegisterShapeTest.php::testSbomProvenanceIsOptional (phpunit) — a register definition is a file, and existing objects load unchanged exactly when the new fields are not required; the test asserts that and goes red when a provenance field becomes required -->
- **WHEN** the updated register definition is imported over existing data
- **THEN** existing `moduleVersie` objects without the new fields load and
  save unchanged

### Requirement: SPDX 2.x JSON files are parsed into the same component list

Stackiq SHALL accept an SBOM in SPDX 2.x JSON next to CycloneDX JSON. The SPDX parser SHALL produce the same component fields, name, version, purl and licences, and SHALL reject an `spdxVersion` outside `SPDX-2.*`. XML and tag-value files SHALL be refused.

#### Scenario: A supplier uploads an SPDX file
<!-- @e2e exclude covered by tests/Unit/Service/SbomImportGoldenTest.php::testImportMatchesTheRecording 'spdx 2.3' (phpunit) — each package of an SPDX 2.3 document is saved as one sbomComponent object carrying name, version and purl on the module version the Components tab lists -->

- **GIVEN** a module version and an SPDX 2.3 JSON document with three packages
- **WHEN** the supplier uploads it on the version's Components tab
- **THEN** the tab lists three components with name, version and purl

#### Scenario: An unsupported SPDX version is refused
<!-- @e2e exclude covered by tests/Unit/Service/SbomImportGoldenTest.php::testImportMatchesTheRecording 'unsupported spdx version' (phpunit) and tests/Unit/Controller/SbomControllerGoldenTest.php 'import, unsupported format' (phpunit) — SPDX-3.0 escapes as UnsupportedSbomFormatException naming the version, with no object call recorded -->

- **GIVEN** a JSON document with `spdxVersion` `SPDX-3.0`
- **WHEN** it is uploaded
- **THEN** the upload is refused with a message naming the version
- **AND** no component is saved

## Notes

### SPDX 2.x is a second parser entry point, not a second requirement

`SbomParserService` exposes two explicit entry points rather than one
auto-detecting `parse()`: `parse()` for CycloneDX and `parseSpdx()` for SPDX
2.x JSON. Both normalise to the same component DTO shape
(`name`/`version`/`purl`/`licenses`); SPDX carries no VEX-equivalent block in
this app's scope, so `parseSpdx()` always returns an empty `vulnerabilities`
list and no component can arrive with a confirmed CVE match through that path.
`spdxVersion` values outside `SPDX-2.*` are rejected with
`UnsupportedSbomFormatException`, mirroring the CycloneDX `bomFormat` /
`specVersion` rejection above.

This is recorded as a note rather than as a Requirement because the SPDX path
has unit coverage (`tests/Unit/SbomParserServiceTest.php`) but no browser-level
proof; promoting it to a Requirement means writing the Scenarios and the
Playwright test that assert them, which is follow-up work rather than something
to declare satisfied here.
