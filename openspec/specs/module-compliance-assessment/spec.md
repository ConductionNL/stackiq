---
status: done
---

# module-compliance-assessment Specification

## Purpose
Manages module compliance against GEMMA standard versions: compliancy records link a module to a standaardversie with optional evidence, a subscriber pipeline derives each module's standards set from those records, and a filter-first compliance matrix distinguishes verified from claimed support. It also lets the catalog be filtered by supported standard, reports an organisation's coverage across its in-use applications, and links new evidence via NC Files while keeping legacy base64 evidence readable.
## Requirements
### Requirement: Compliance records link modules to standard versions with evidence

A compliance assertion SHALL be a `compliancy` object linking one
`module` to exactly one of: a `standaardversie` (a GEMMA `element` with
`gemmaType=standaardversie`) or a `bioMaatregel` (a BIO 2.0 measure
catalog entry), optionally carrying evidence: the legacy `bewijs` file,
a `bewijsReferentie` NC Files reference (new, optional), or a `url`. The
`standaardversie` relation SHALL be the canonical key for standards
compliance views and the `bioMaatregel` relation SHALL be the canonical
key for BIO measure compliance views; the `standaardGemma` string SHALL
be used only as a fallback for standards records whose relation is
unresolved, and such records SHALL be marked unresolved rather than
merged silently. A record that carries both a `standaardversie` and a
`bioMaatregel` relation SHALL be treated as a data-quality issue and
flagged rather than matched to either column.

#### Scenario: Supplier records compliance with evidence

@e2e exclude Pre-existing functionality unchanged by bio-compliance-assessment; no live Nextcloud instance available in this implementing session to add e2e coverage retroactively (see docs/features/bio-compliance-assessment.md).

- **WHEN** a user creates a compliancy record linking a module to a standard version and attaches evidence via an NC Files reference
- **THEN** the record is stored in the register with the module and standaardversie relations and the evidence link
- **AND** the module's detail view lists the standard as supported with the evidence accessible

#### Scenario: Unresolved standard reference is flagged

@e2e exclude Legacy-data rendering edge; covered by unit tests on the matrix data mapper.

- **WHEN** a compliancy record has only a `standaardGemma` string and no resolved `standaardversie` relation
- **THEN** compliance views show the record as unresolved instead of matching it to a standard column

#### Scenario: Supplier records BIO measure compliance with evidence

@e2e exclude No live Nextcloud instance available in this implementing session to drive Playwright without touching the shared dev environment (see docs/features/bio-compliance-assessment.md); the `bioMaatregel` relation renders through KompliantieDetail's existing generic data widget (no `include` list — every compliancy property renders, same as the pre-existing `standaardversie` field), no bespoke Vue code.

- **WHEN** a user creates a compliancy record linking a module to a `bioMaatregel` and attaches evidence via an NC Files reference or URL
- **THEN** the record is stored in the register with the module and `bioMaatregel` relations and the evidence link
- **AND** the module's detail view lists the BIO measure as supported with the evidence accessible

#### Scenario: A record with both relations set is flagged, not matched

@e2e exclude Data-transform logic (partitionCompliancy's conflicted-record branch), not a UI event; covered by unit tests on the matrix data mapper (tests/vitest/complianceMatrix.spec.js — "flags a record with both standaardversie and bioMaatregel set as conflicted"), matching the existing "Unresolved standard reference is flagged" scenario's exclusion in this same spec.

- **WHEN** a compliancy record has both a `standaardversie` and a `bioMaatregel` relation populated
- **THEN** compliance views flag the record as a data-quality issue
- **AND** the record is not counted toward either the standards matrix or the BIO measure matrix

### Requirement: Module standards are derived by the compliance subscriber

The compliance subscriber pipeline SHALL derive module standards from
compliancy records. On module create/update events the existing
`ModuleComplianceSubscriber`/`ModuleComplianceService` pipeline collects the
`standaardversie` UUIDs of all compliancy objects linked to the module and
synchronises the module's `standaarden` array to exactly that set. The module
SHALL be re-saved only when the derived set differs from the stored one (loop
guard). All compliance views SHALL treat `module.standaarden` as derived data
— the compliancy records are the source of truth.

#### Scenario: Adding a compliancy record updates the module's standards

@e2e exclude Event-subscriber pipeline; covered by PHPUnit: ModuleComplianceServiceUpdateFlowTest::testChangedStandardVersionsAreSavedOnTheModule (and ModuleComplianceServiceTest::testExtractDeduplicates for exactly once).

- **WHEN** a compliancy record linking a module to a new standard version is created and the module is subsequently updated
- **THEN** the module's `standaarden` array contains that standard version's UUID exactly once

#### Scenario: Unchanged standards do not trigger a re-save

@e2e exclude Idempotency/loop guard; covered by PHPUnit: ModuleComplianceServiceUpdateFlowTest::testAnUnchangedSetIsNotSaved (same set, other order, duplicates: no save).

- **WHEN** the subscriber processes a module whose derived standards set equals the stored `standaarden`
- **THEN** the module is not saved again
- **AND** no further module-update event is emitted by the sync

### Requirement: Compliance matrix distinguishes verified from claimed

The app SHALL provide a compliance matrix view of modules × standard
versions or BIO measures — column source selected by the user — in
which every cell shows one of three states: **verified** (a compliancy
record with evidence — `bewijs`, `bewijsReferentie`, or `url`),
**claimed** (a compliancy record without any evidence), or **none**. The
verified and claimed states SHALL be visually distinct, and a verified
or claimed cell SHALL open the underlying compliancy record with its
evidence. The matrix SHALL be filter-first: the user selects a column
source (standard versions or BIO measures) and the specific columns
(and optionally a module subset or organisation scope) before cells
render; the selection SHALL be encoded in the page URL so a comparison
is shareable.

#### Scenario: Matrix renders the three cell states
@e2e exclude covered by tests/vitest/complianceMatrixViewDom.spec.js 'renders verified, claimed and none cells for the selected standard' (vitest: a verified, a claimed and an unknown cell render with their own class and label); seen failing with the verified state mapped to claimed

- **WHEN** a user selects standards in the matrix view covering modules with evidenced, unevidenced, and absent compliance records
- **THEN** the corresponding cells render as verified, claimed, and none respectively, with verified and claimed visually distinct

#### Scenario: Cell opens the evidence

@e2e exclude Pre-existing functionality unchanged by bio-compliance-assessment; no live Nextcloud instance available in this implementing session to add e2e coverage retroactively (see docs/features/bio-compliance-assessment.md).

- **WHEN** a user activates a verified cell
- **THEN** the underlying compliancy record is shown with its evidence link or file
- **AND** an NC Files-referenced evidence document opens via Nextcloud Files

#### Scenario: Matrix selection is shareable
@e2e exclude covered by tests/vitest/complianceMatrixSelectionUrl.spec.js 'restores every part' and tests/vitest/complianceMatrixViewDom.spec.js 'renders verified, claimed and none cells for the selected standard' (vitest: a URL naming standards, BIO measures, column source and organisation restores that selection, and the matrix renders the named standard without re-picking); seen failing with the standards restore removed

- **WHEN** a user opens a matrix URL containing an encoded standards/module selection
- **THEN** the matrix renders that same selection without re-picking filters

#### Scenario: Matrix renders BIO measure columns
<!-- @e2e exclude covered by tests/vitest/complianceMatrix.spec.js::renders the three cell states for a BIO-measure matrix, same as the standards matrix, tests/vitest/complianceMatrixViewDom.spec.js::switches to the BIO scope from its radio and writes it to the URL and tests/vitest/complianceMatrixSelectionUrl.spec.js::writes the whole selection (vitest): evidenced, unevidenced and absent records render as verified, claimed and none in the BIO columns, and the scope and the selection are written to the page URL; the tests go red when a state is mixed up or the URL stops carrying the selection -->

- **WHEN** a user switches the matrix's column source to BIO measures and selects one or more `bioMaatregel` entries covering modules with evidenced, unevidenced, and absent compliance records
- **THEN** the corresponding cells render as verified, claimed, and none respectively, using the same visual states as the standards matrix
- **AND** the BIO-measure selection is encoded in the page URL so it is shareable

### Requirement: Catalog can be filtered by supported standard

Module listings and catalog search SHALL offer a filter by supported
standard version, returning modules that have a compliancy record for the
selected standard(s). The filter results SHALL indicate per module whether
support is verified or claimed.

#### Scenario: Buyer shortlists modules by standard
<!-- @e2e exclude covered by tests/Unit/Service/FacetServiceTest.php (phpunit: the standard facet counts and filters modules by the standards they carry) tests/vitest/supportStateCell.spec.js (vitest: each compliance claim of the standard reads Verified, Claimed or Does not meet, as the matrix does), tests/vitest/moduleSupportStates.spec.js (vitest: the support state per module for the filtered standard versions) and tests/vitest/supportColumn.spec.js (vitest: the filtered module catalogue gains a Support column and each module row reads Verified or Claimed) -->

- **WHEN** a user filters the module catalog on a selected standard version
- **THEN** only modules with a compliancy record for that standard are listed
- **AND** each result indicates verified or claimed support

### Requirement: Organisation compliance coverage is reportable

For a selected organisation and standard version(s), the app SHALL report
coverage over the organisation's in-use applications (gebruiken → modules):
per application, whether the module's support for the standard is verified,
claimed, or absent. Applications whose module has no compliance data SHALL
be listed as such — never omitted.

#### Scenario: Organisation sees its compliance posture for a standard
<!-- @e2e exclude covered by tests/vitest/complianceMatrix.spec.js 'lists every gebruik including applications with no compliance data' (vitest) — buildOrganisationCoverage lists every in-use application with verified / claimed / none, none included -->

- **WHEN** a user selects their organisation and a standard version in the coverage view
- **THEN** every in-use application is listed with verified / claimed / none for that standard
- **AND** applications without any compliance data are visibly listed as having none

### Requirement: New evidence is linked via NC Files, legacy evidence stays readable

The `compliancy` schema SHALL gain an optional `bewijsReferentie` NC Files
reference; the UI SHALL offer NC Files linking for new or edited evidence
(link, don't store). Existing base64 `bewijs` content SHALL remain readable
and downloadable; no automated migration of stored evidence SHALL occur in
this change.

#### Scenario: Legacy base64 evidence remains accessible

- **WHEN** a user opens a compliancy record that carries legacy base64 `bewijs` content
- **THEN** the evidence can be viewed or downloaded as before
- **AND** editing the record offers NC Files linking without destroying the legacy evidence

<!-- @e2e exclude partly covered by tests/Unit/Service/ComplianceVerificationTest.php::testLegacyBase64EvidenceStaysEvidenceWhenAnNcFilesReferenceIsAdded (phpunit): legacy base64 evidence still counts as evidence after an NC Files reference is added and clears no verification. The edit form (md-compliance formIncludeFields lists url and evidenceReference, not evidence) is not rendered in a test yet -->

### Requirement: Standards are browsable on their own page with their compliance claims

Stackiq SHALL list the GEMMA standards imported with the ArchiMate model on a Standards page. Each standard SHALL open a page that lists the compliance claims made against it.

#### Scenario: A buyer browses the standards
@e2e tests/e2e/workflows/standards-pages.spec.ts

- **GIVEN** an imported GEMMA model with the standard StUF-ZKN
- **WHEN** a municipal buyer opens Standards
- **THEN** the list shows StUF-ZKN with its theme and status

#### Scenario: A standard lists its claims
@e2e tests/e2e/workflows/standards-pages.spec.ts

- **GIVEN** two applications with a compliance claim on StUF-ZKN
- **WHEN** the buyer opens StUF-ZKN
- **THEN** the page lists both claims with their application

### Requirement: An admin updates the standards of every application in one action

Stackiq SHALL offer a Nextcloud admin one action that sets each application's standards from its compliance records. Only a Nextcloud admin SHALL run it.

#### Scenario: An admin syncs the standards
<!-- @e2e exclude covered by tests/Unit/Service/ModuleComplianceBulkSyncGoldenTest.php::testBulkSyncMatchesTheRecording (phpunit), tests/Unit/Controller/SettingsControllerGeneralEndpointsTest.php::testBulkSyncStandardsReturnsResults (phpunit) and tests/vitest/bulkSyncDialogDom.spec.js 'renders the results and the module table after a sync' (vitest) — the service adds each compliance record's standard to its module's list, the endpoint returns the counts, the dialog shows Modules updated -->

- **GIVEN** three applications whose compliance records name standards their `standaarden` list lacks
- **WHEN** a Nextcloud admin runs Sync standards in the settings
- **THEN** each application's standards list holds the standards of its compliance records
- **AND** the dialog reports how many applications changed

#### Scenario: A non-admin is refused
<!-- @e2e exclude covered by tests/Unit/Controller/SettingsControllerGeneralEndpointsTest.php::testBulkSyncStandardsRefusesNonAdmin (phpunit) — POST /api/bulk-sync-standards answers 403 for a non-admin and never reaches the compliance service, so nothing changes -->

- **GIVEN** a signed-in user who is not a Nextcloud admin
- **WHEN** they call the bulk sync endpoint
- **THEN** stackiq answers 403 and changes nothing

### Requirement: A claim reads verified only after a reviewer outside the supplier checks it (REQ-CLR-022)

Attaching evidence SHALL leave a compliance claim claimed. A user with review rights who is not of the supplier's organisation SHALL mark it verified. The matrix SHALL then show the claim as verified, with who verified it and when. Changing the evidence SHALL return the claim to claimed.

#### Scenario: A supplier's own evidence stays claimed until a reviewer verifies it
@e2e tests/e2e/workflows/compliance-matrix.spec.ts

- **GIVEN** a supplier attaches its own test report to a compliance claim
- **WHEN** a user opens the compliance matrix
- **THEN** the cell reads claimed, not verified
- **AND** after a reviewer of another organisation chooses Mark as verified, the cell reads verified with the reviewer's name and the date
