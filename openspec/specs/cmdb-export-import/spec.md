---
capability: cmdb-export-import
status: in-progress
built_by: openspec/changes/archive/2026-10-05-cmdb-export-import
---

# cmdb-export-import Specification

**Status**: in-progress
**Scope**: stackiq
**OpenSpec changes**:
- [cmdb-export-import](../../changes/archive/2026-10-05-cmdb-export-import/) _(archived 2026-10-05)_ — admin uploads a TOPdesk CMDB export (xlsx); stackiq upserts modules, vendor organisations, usages and owner contact persons for one municipality from the two CMDB sheets, matched on APPID, mapped by OpenRegister migration packs (kind: code)
- [cmdb-import-mapping-view](../../changes/archive/2026-11-20-cmdb-import-mapping-view/) _(archived 2026-11-20)_ — the four sheet packs are seeded into OpenRegister's migration-pack store, where an administrator edits them, and the import runs what is stored there (shipped files as seed and fallback, fail-closed on an invalid pack); `GET /api/settings/cmdb-import/mapping` answers, without writing, per pack its source and a link to its editor (kind: code)
- [cmdb-import-archive-reconciliation](../../changes/cmdb-import-archive-reconciliation/) — a re-import archives the applications that moved to the sheet "Gearchiveerde Applicaties" and soft-deletes the ones on no sheet, revives the ones that return, with `missingRecords: keep | archive` (default archive) and an "Archived" quick filter (kind: code)

## Purpose

A Nextcloud admin imports a TOPdesk CMDB export (xlsx) into stackiq for one
municipality. Every application row becomes, or updates, a `module` with its
manufacturer `organization`, a `usage` that links it to the municipality, and
`contactPerson` objects for its owners, all stored as OpenRegister objects
(ADR-001). The mapping is declarative JSON executed by OpenRegister's mapping
engine (ADR-031), so a newer export can be imported again without duplicates,
and OpenCatalogi and Portaliq can show the result (Jira WOO-586).

## Requirements

REQ-CMDB-000 is the umbrella requirement; REQ-CMDB-001 … REQ-CMDB-014 and REQ-CMDB-020 … REQ-CMDB-022 detail it.

### Requirement: Stackiq imports a TOPdesk CMDB export into OpenRegister objects (REQ-CMDB-000)

Stackiq MUST offer Nextcloud admins, and not the groups delegated stackiq's
admin settings, one import path for a TOPdesk CMDB export
(xlsx) that writes only OpenRegister objects in the `stackiq` register
(`module`, `organization`, `usage`, `contactPerson`), with no app-local table,
and that matches rows on the TOPdesk APPID so that a repeated import
creates no duplicates.

#### Scenario: A repeated import adds no objects
<!-- @e2e exclude covered by tests/Unit/Service/CmdbExportImportServiceTest.php::testReimportingTheSameExportChangesNothing (phpunit): importing the same export a second time creates 0 objects, reports every row unchanged, makes no save call and leaves the object count of every type and the single municipality as they were; the test goes red when the match no longer finds the first import's objects -->

- GIVEN a TOPdesk export imported once for a municipality
- WHEN the same export is imported again for that municipality
- THEN the number of `module`, `organization`, `usage` and `contactPerson` objects SHALL be unchanged

### Requirement: The import endpoint SHALL accept only a bounded xlsx upload from a Nextcloud admin (REQ-CMDB-001)

`POST /api/cmdb-import` SHALL be reachable only by Nextcloud admins and SHALL require Nextcloud's CSRF token. The endpoint SHALL NOT carry `#[AuthorizedAdminSetting]`, `#[NoAdminRequired]` or `#[NoCSRFRequired]`: the import reads and writes with RBAC and multitenancy off, for any municipality, so a group an admin delegated stackiq's admin settings to SHALL NOT be admitted. It SHALL reject the upload before any parsing when the file is larger than the configured maximum (default 10 MB), when its name does not end in `.xlsx`, or when its content is not a ZIP package containing `xl/workbook.xml`. Macro-enabled (`.xlsm`), legacy (`.xls`) and CSV files SHALL be rejected. No object SHALL be written in any of these cases.

#### Scenario: A file that is not xlsx is rejected
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts

- **GIVEN** a Nextcloud admin on the CMDB import section
- **WHEN** they upload `applications.csv`, or a file named `export.xlsx` whose content is plain text
- **THEN** the endpoint SHALL answer 400 with error `NOT_XLSX`
- **AND** no `module`, `organization`, `usage` or `contactPerson` object SHALL be created or changed

#### Scenario: An oversized file is rejected before it is read
@e2e exclude Building a file over 10 MB in the browser adds nothing over the unit test; tests/Unit/Controller/CmdbImportControllerTest.php asserts 413 FILE_TOO_LARGE and that the reader is never called.

- **GIVEN** an xlsx upload of 10 MB plus one byte
- **WHEN** a Nextcloud admin posts it to `POST /api/cmdb-import`
- **THEN** the endpoint SHALL answer 413 with error `FILE_TOO_LARGE`
- **AND** the workbook reader SHALL NOT be invoked

#### Scenario: A user who is not a Nextcloud admin cannot import
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts asserts 403 on both routes for a signed-in user who is not an admin. tests/Unit/Controller/CmdbImportControllerTest.php (testBothRoutesAreForNextcloudAdminsOnly, testNeitherRouteDeclaresAnExemption) asserts both routes carry no attribute, declare `@auth admin-only` with a reason, and declare neither `AuthorizedAdminSetting` nor any exemption, and the Newman collection asserts 403 for a software-catalog-admins member.

- **GIVEN** a signed-in user who is not a Nextcloud admin, for example a member of `software-catalog-admins`, or of a group an admin delegated stackiq's admin settings to
- **WHEN** they post an export to `POST /api/cmdb-import`
- **THEN** Nextcloud SHALL answer 403
- **AND** no object SHALL be written

#### Scenario: A request without a CSRF token is refused
@e2e exclude CSRF is enforced by Nextcloud's middleware; the Newman collection posts without a requesttoken and asserts 412.

- **GIVEN** a Nextcloud admin session
- **WHEN** a request to `POST /api/cmdb-import` arrives without a valid `requesttoken` header or parameter
- **THEN** Nextcloud SHALL refuse it with 412
- **AND** no object SHALL be written

### Requirement: The workbook SHALL be read as stored data, without evaluating formulas or following links (REQ-CMDB-002)

The reader SHALL open the workbook with PhpSpreadsheet's Xlsx reader in read-data-only mode, SHALL load only the sheets named in the import profile, and SHALL read each cell's stored value. For a formula cell it SHALL use the value cached in the file and SHALL NOT evaluate the formula. It SHALL NOT contact external data connections, linked workbooks or URLs found in the file. A formula cell without a cached value SHALL be read as empty and SHALL add a row warning naming the column; it SHALL NOT fail the row or the import. A formula whose cached value is the number 0 (Excel's result for a reference to an empty cell) SHALL be read as empty. It SHALL stop with 422 `TOO_MANY_ROWS` when a source sheet holds more data rows than the profile's limit (default 10,000). Before PhpSpreadsheet parses any part, the reader SHALL stop with 413 `WORKBOOK_TOO_LARGE` when the unpacked sizes of the package's parts add up to more than the profile's `maxUncompressedBytes` (default 50 MB, `details.maxUncompressedBytes`), when a part it may parse unpacks to more than `maxPartBytes` (default 10 MB, `details.maxPartBytes`, `details.part`, `details.size` and, for a sheet, `details.sheet`; a sheet that is not a source sheet MAY unpack to more, as long as no other relationship in the package may name its part, and the reader SHALL then read a copy of the package in which that part is an empty worksheet, so no target resolves to its text), when the shared-strings table holds more `<si>` entries, each `<r>` run inside an entry or inside a cell's inline string (`<is>`) counted as one more, than `maxSharedStrings` (default 200,000, `details.maxSharedStrings`), counted with a streaming reader without building the table and whatever its `count` attributes claim, or when the shared-string text the cells reference adds up to more than `maxReferencedStringBytes` (default 64 MB, `details.maxReferencedStringBytes`), each entry counted once per referencing cell and weighed by its text and its runs. PhpSpreadsheet builds the shared-strings table and each loaded sheet's XML tree whole before a read filter applies, so these bounds, not the read filter, keep a small file that unpacks to far more from exhausting the server's memory.

#### Scenario: A formula cell yields its cached value and is not evaluated
@e2e exclude Reader behaviour; tests/Unit/Service/Cmdb/CmdbWorkbookReaderTest.php reads a fixture whose source sheet has a formula cell and asserts the cached value is returned and the calculation engine is never invoked.

- **GIVEN** a CMDB sheet where column "Applicatie Naam" in row 2 holds a formula with a cached value `Rekenmodel`
- **WHEN** the workbook is read
- **THEN** the row SHALL carry `Applicatie Naam = Rekenmodel`
- **AND** the formula SHALL NOT be evaluated

#### Scenario: A formula without a cached value is read as empty with a warning
@e2e exclude Reader and service behaviour; tests/Unit/Service/Cmdb/CmdbWorkbookReaderTest.php reads a fixture whose "Roepnaam" formula has no cached value, and tests/Unit/Service/CmdbExportImportServiceTest.php asserts the row warning.

- **GIVEN** a CMDB sheet where column "Roepnaam" in row 2 holds a formula without a cached value
- **WHEN** the workbook is imported
- **THEN** the row SHALL be imported with an empty "Roepnaam"
- **AND** the row's report entry SHALL carry the warning `Column "Roepnaam": formula without a cached value, read as empty`

#### Scenario: An external data connection in the workbook is never contacted
@e2e exclude Network isolation; tests/Unit/Service/Cmdb/CmdbWorkbookReaderTest.php reads a fixture that declares an external connection, with a reader that has no HTTP client, and asserts the read succeeds.

- **GIVEN** an export that contains `xl/connections.xml` with an external data connection
- **WHEN** the workbook is read
- **THEN** no network request SHALL be made
- **AND** the source sheets SHALL be read normally

#### Scenario: A workbook that unpacks beyond the limit is refused before it is parsed
@e2e exclude A browser upload adds nothing over the reader test; tests/Unit/Service/Cmdb/CmdbWorkbookReaderTest.php testAWorkbookThatUnpacksBeyondTheLimitIsRefusedBeforeParsing builds a package under the limit whose sheet unpacks beyond it and asserts 413 WORKBOOK_TOO_LARGE with the limit, before PhpSpreadsheet is reached, and tests/Unit/Controller/CmdbImportControllerTest.php asserts the status and the translated message.

- **GIVEN** an xlsx package of a few kilobytes whose sheet XML unpacks to more than `maxUncompressedBytes`
- **WHEN** a Nextcloud admin uploads it
- **THEN** the endpoint SHALL answer 413 with error `WORKBOOK_TOO_LARGE` and `details.maxUncompressedBytes` set to the limit
- **AND** no sheet SHALL be parsed and no object SHALL be written

#### Scenario: A workbook with an oversized part or shared-strings table is refused before it is parsed
@e2e exclude A browser upload adds nothing over the reader test; tests/Unit/Service/Cmdb/CmdbWorkbookReaderTest.php testAPartBeyondThePartLimitIsRefusedBeforeLoading builds a package under `maxUncompressedBytes` whose shared-strings part, and one whose sheet part, unpacks beyond `maxPartBytes`, and testASharedStringsTableBeyondTheLimitIsRefusedBeforeLoading builds one with more `<si>` entries than `maxSharedStrings` while its `uniqueCount` claims 1; both assert WORKBOOK_TOO_LARGE with the limit and that PhpSpreadsheet loaded nothing.

- **GIVEN** an xlsx package under `maxUncompressedBytes` whose `xl/sharedStrings.xml` unpacks to more than `maxPartBytes`, or holds more entries than `maxSharedStrings`
- **WHEN** a Nextcloud admin uploads it
- **THEN** the endpoint SHALL answer 413 with error `WORKBOOK_TOO_LARGE`, and `details` SHALL name the limit (and for a part, the part)
- **AND** no sheet SHALL be loaded and no object SHALL be written

#### Scenario: A sheet the import does not read may be larger than the part limit
@e2e exclude A browser upload adds nothing over the reader test; tests/Unit/Service/Cmdb/CmdbWorkbookReaderTest.php testAnUnreadSheetBeyondThePartLimitDoesNotStopTheImport reads a package whose unread sheet unpacks beyond `maxPartBytes`, testAnUnreadSheetPartThatMayBeParsedKeepsThePartLimit asserts WORKBOOK_TOO_LARGE when anything else may name that part (the shared-strings relationship, a source sheet, another case, the name without its first character, a worksheet relationship no sheet refers to), and testACraftedPackageNeverReadsABlankedPart asserts that five crafted packages whose targets resolve to that part another way never read its text.

- **GIVEN** a TOPdesk export whose sheet "Relatie APP oplosgroepen" unpacks to more than `maxPartBytes`, while the source sheets stay under it
- **WHEN** a Nextcloud admin imports it
- **THEN** the source sheets SHALL be read as usual, from a copy of the package in which that sheet's part is an empty worksheet
- **AND** when another relationship in the package may name that sheet's part, the endpoint SHALL answer 413 with error `WORKBOOK_TOO_LARGE` before any sheet is loaded

#### Scenario: One shared string referenced by many cells is refused before it is parsed
@e2e exclude A browser upload adds nothing over the reader test; tests/Unit/Service/Cmdb/CmdbWorkbookReaderTest.php testOneSharedStringReferencedByManyCellsIsRefusedBeforeLoading builds a small package whose cells all reference one rich-text string of 500 runs, and one whose cells all reference one 20,000-character string, and asserts WORKBOOK_TOO_LARGE with the limit and that PhpSpreadsheet loaded nothing; testSharedStringsWithinTheReferenceLimitAreRead reads one under the limit.

- **GIVEN** an xlsx package within every other limit whose cells reference shared strings that together weigh more than `maxReferencedStringBytes`
- **WHEN** a Nextcloud admin uploads it
- **THEN** the endpoint SHALL answer 413 with error `WORKBOOK_TOO_LARGE` and `details.maxReferencedStringBytes`
- **AND** no sheet SHALL be loaded and no object SHALL be written

### Requirement: Columns SHALL be resolved by header name, and a missing required column SHALL stop the import with 422 (REQ-CMDB-003)

The source sheets SHALL be the CMDB sheets "Onbeh Applicaties CMDB" and "Beheerde Applicaties CMDB"; the "Invoer" sheets SHALL NOT be read. The reader SHALL take the first row of each source sheet as headers and SHALL match them to the profile's column names per sheet, case-insensitively, after trimming whitespace and dropping a trailing `:` or `⚡`. Column order SHALL NOT matter. When a present source sheet lacks a column the profile marks as required (`APPID`, `Applicatie Naam`), the endpoint SHALL answer 422 with error `MISSING_COLUMN`, naming the column and the sheet, before any object is written. When neither source sheet exists, the endpoint SHALL answer 422 with error `NO_SOURCE_SHEET`, naming both expected sheets. A missing optional column SHALL produce one import-level warning and no row error, except for a column the profile lists as absent on that sheet (`Nickname` on "Onbeh Applicaties CMDB").

#### Scenario: A missing required column is named in the 422 response
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts

- **GIVEN** an export whose sheet "Beheerde Applicaties CMDB" has no column "APPID"
- **WHEN** a Nextcloud admin uploads it
- **THEN** the endpoint SHALL answer 422 with error `MISSING_COLUMN`, column `APPID` and sheet `Beheerde Applicaties CMDB`
- **AND** the section SHALL show that column and sheet name to the admin
- **AND** no object SHALL be written

#### Scenario: Columns in a different order map the same
@e2e exclude Reader behaviour; tests/Unit/Service/Cmdb/CmdbWorkbookReaderTest.php reads a fixture with shuffled columns and asserts identical rows.

- **GIVEN** an export where "Applicatie Naam" comes before "APPID" and the header reads `Vendor⚡`
- **WHEN** the workbook is read
- **THEN** every row SHALL carry the same values under the profile's column names as in the original order

#### Scenario: A workbook without either source sheet is refused
@e2e exclude Same error path as the missing column; tests/Unit/Service/Cmdb/CmdbWorkbookReaderTest.php asserts NO_SOURCE_SHEET naming both sheets.

- **GIVEN** an xlsx that contains only a sheet "Blad1"
- **WHEN** a Nextcloud admin uploads it
- **THEN** the endpoint SHALL answer 422 with error `NO_SOURCE_SHEET` naming "Onbeh Applicaties CMDB" and "Beheerde Applicaties CMDB"

### Requirement: Every import SHALL have exactly one consuming municipality, chosen by the admin (REQ-CMDB-004)

The request SHALL carry either `municipalityUuid`, the uuid of an existing stackiq `organization` of type `Municipality`, or `municipalityName`, a name for a new one. With a name, the service SHALL reuse the one live organisation of type `Municipality` (not `merged`, not `Inactive`) with the same normalised name, or, when there is none, create one through the municipality pack (type `Municipality`, status `Active`) and add an import-level warning saying so. When more than one live organisation of type `Municipality` has that normalised name, it SHALL NOT guess: it SHALL answer 422 `MUNICIPALITY_AMBIGUOUS` with their uuids in `details.matches`, and SHALL write nothing. It SHALL answer 422 `MUNICIPALITY_REQUIRED` when neither is given, and 422 `MUNICIPALITY_INVALID` when the uuid does not resolve to an organisation of type `Municipality`, or resolves to a merged one. The section SHALL offer only live organisations of type `Municipality` (not `merged`, not `Inactive`, not without a type), SHALL tell municipalities with the same name apart in the list, and SHALL send a typed name as `municipalityName`, so the server applies the rules above; only an option picked from the list SHALL be sent as `municipalityUuid`. Every `usage` and `contactPerson` the import writes SHALL reference that organisation.

#### Scenario: The admin picks an existing municipality
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts

- **GIVEN** an organisation "Gemeente Voorbeeldstad" of type `Municipality`
- **WHEN** a Nextcloud admin selects it and imports the anonymised export
- **THEN** both imported usages SHALL have `consumer` = the uuid of "Gemeente Voorbeeldstad"
- **AND** no new organisation of type `Municipality` SHALL be created

#### Scenario: A new municipality is created once from a typed name
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts

- **GIVEN** no organisation named "Gemeente Voorbeeldstad"
- **WHEN** a Nextcloud admin imports with `municipalityName` "Gemeente Voorbeeldstad", and later imports again with the same name
- **THEN** exactly one organisation "Gemeente Voorbeeldstad" of type `Municipality` and status `Active` SHALL exist

#### Scenario: An import without a municipality is refused
@e2e exclude Validation; tests/Unit/Controller/CmdbImportControllerTest.php asserts 422 MUNICIPALITY_REQUIRED, and 422 MUNICIPALITY_INVALID for the uuid of a Supplier organisation.

- **GIVEN** a valid export
- **WHEN** a Nextcloud admin posts it with neither `municipalityUuid` nor `municipalityName`
- **THEN** the endpoint SHALL answer 422 with error `MUNICIPALITY_REQUIRED`
- **AND** no object SHALL be written

#### Scenario: A name that several municipalities share is refused
@e2e exclude Needs two municipalities with the same name in the register; tests/Unit/Service/CmdbExportImportServiceTest.php testAnAmbiguousMunicipalityNameIsRefused seeds "Gemeente Bergen" and "gemeente  bergen" and asserts 422 MUNICIPALITY_AMBIGUOUS naming both uuids with no save, and tests/Unit/Controller/CmdbImportControllerTest.php asserts the status and the translated message.

- **GIVEN** two live organisations of type `Municipality` named `Gemeente Bergen` and `gemeente  bergen`
- **WHEN** a Nextcloud admin imports a valid export with `municipalityName` `Gemeente Bergen`
- **THEN** the endpoint SHALL answer 422 with error `MUNICIPALITY_AMBIGUOUS` and `details.matches` holding both uuids
- **AND** no object SHALL be written, and no third municipality SHALL be created
- **AND** the section SHALL ask the admin to pick the municipality from the list

#### Scenario: The section sends a typed name to the server and lists only live municipalities
<!-- @e2e exclude covered by tests/vitest/CmdbImport.spec.js::posts a typed name that two municipalities share as municipalityName and shows MUNICIPALITY_AMBIGUOUS (vitest) — the chooser lists only the live municipalities with distinct labels, and a typed name posts municipalityName with no municipalityUuid; the test goes red on any other field -->

- **GIVEN** two live municipalities named `Gemeente Bergen`, a merged one and an inactive one
- **WHEN** the admin opens the section and types `gemeente bergen`
- **THEN** the list SHALL offer only the two live ones, with labels that differ
- **AND** the request SHALL carry `municipalityName` and no `municipalityUuid`, and the section SHALL show the `MUNICIPALITY_AMBIGUOUS` message

### Requirement: Field mapping SHALL be declarative and executed by OpenRegister's mapping engine (REQ-CMDB-005)

The service SHALL map each normalised row with OpenRegister's `MigrationPack\MappingEngine::mapRow()`, once per target pack: module, manufacturer, municipality, usage, business owner. The packs and the import profile SHALL ship as JSON under `lib/Settings/cmdb-import/`; the module, manufacturer, usage and business-owner packs SHALL be taken from OpenRegister's migration-pack store when it holds them (REQ-CMDB-021), the shipped files being their seed. Each pack SHALL pass OpenRegister's `PackDefinitionValidator` and the import's rules when the import starts; an invalid pack, or a missing `MappingEngine`, SHALL stop the import with 503 `MAPPING_UNAVAILABLE` before any row is read. Before mapping, the service SHALL convert the cells of the date columns from Excel serial numbers to `Y-m-d`: the profile's date columns and every column a pack maps with a `date` transform. It SHALL turn numeric id cells into strings without a decimal part, SHALL read a value the profile lists as empty for its column (`NB` in "BNN Classificatie"; dates, "End-of-Life Functioneel" included, are kept as the file has them) as empty, and SHALL add the constants of the row's sheet (`Beheer` = `Beheer geregeld: nee` or `ja`). A mapping error on a mapping marked `required` in the module pack SHALL skip the row. In the manufacturer and owner packs it SHALL mean the row has no manufacturer or no such owner, without a warning. A mapping error on any other mapping SHALL drop only that field and add a row warning naming the column and the value. The empty parts of the usage's internal note SHALL be dropped on the separator of the concat mapping that writes it. The reader SHALL keep only the columns that the profile or a pack references, and SHALL discard every other cell when it reads the row.

(Previously: the packs were read from the shipped files only, only the profile's date columns were converted, and the note was split on a fixed ` / `.)

#### Scenario: Excel serial dates are converted before mapping
@e2e exclude Pure transformation; tests/Unit/Service/Cmdb/CmdbRowNormaliserTest.php asserts the conversions below.

- **GIVEN** the "Onbeh" row of the anonymised export with "Datum" = `45111.380322627316` and "Referentie datum wijziging" = `46232.552113113423`, and the "Beheerde" row with "End-of-Life Functioneel" = `53359`
- **WHEN** the rows are normalised
- **THEN** "Datum" SHALL be `2023-07-04`, "Referentie datum wijziging" SHALL be `2026-07-29`, and "End-of-Life Functioneel" SHALL be `2046-02-01`
- **AND** "APPID" `1234` SHALL be the string `"1234"`
- **AND** "BNN Classificatie" `NB` SHALL be empty
- **AND** "End-of-Life Functioneel" `49675` SHALL be `2036-01-01`

#### Scenario: Changing a pack changes the mapping without code
@e2e exclude Configuration behaviour; tests/Unit/Service/CmdbExportImportServiceTest.php imports against an alternate module pack and against an edited stored usage pack.

- **GIVEN** the usage pack in OpenRegister is edited to add a mapping from "In productie sinds" to `startDateInProduction` with a `date` transform, and its note separator is changed to ` | `
- **WHEN** an export is imported whose row has "In productie sinds" = `45111` and "Cluster" = `B10`
- **THEN** the usage SHALL have `startDateInProduction` = `2023-07-04`
- **AND** its `internalAnnotation` SHALL be `Beheer geregeld: ja | B10`
- **AND** no PHP code SHALL have changed

#### Scenario: An unknown status value drops only that field
@e2e exclude Mapping behaviour; tests/Unit/Service/CmdbExportImportServiceTest.php asserts the row outcome and warning.

- **GIVEN** a row whose "Applicatie Status" is `Onbekende status`, which the usage pack's lookup does not contain
- **WHEN** the row is imported
- **THEN** the module and the usage SHALL be saved without a status from the export
- **AND** the row's report entry SHALL carry a warning naming column "Applicatie Status" and value `Onbekende status`

#### Scenario: The classifications map to the stackiq fields
@e2e exclude Mapping behaviour; tests/Unit/Service/CmdbExportImportServiceTest.php imports the fixture and asserts the fields.

- **GIVEN** the "Beheerde" row of the anonymised export with "Applicatiesoort" `Saas`, "BNN Classificatie" `BBN2`, "Classificatie" `Tolereren` and "End-of-Life Functioneel" `53359`
- **WHEN** it is imported
- **THEN** the module SHALL have `applicationType` = `Saas`, `cloudDienstverleningsmodel` = `["SaaS"]` and `bbnLevel` = `BBN2`
- **AND** the usage SHALL have `timeClassification` = `Tolerate` and `startDateOutPhased` = `2046-02-01`
- **AND** the "Onbeh" row's "Applicatiesoort" `Webapplicatie`, which is not a hosting model, SHALL be stored as `applicationType` and SHALL leave `cloudDienstverleningsmodel` empty without a warning
- **AND** "BNN Classificatie" `1`, `2`, `2+` SHALL be `BBN1`, `BBN2`, `BBN2+`

### Requirement: A module SHALL be matched on its TOPdesk APPID, so a re-import updates instead of duplicating (REQ-CMDB-006)

For each row the service SHALL compute `externalKey` = `topdesk:<municipality uuid>:<APPID>` (the APPID is TOPdesk's ICT Applicatienummer; the Applicatie Code, or Middel-ID, can change in TOPdesk and is stored as `externalId` for reference only) and look up a `module` with that `externalKey`. When none exists it SHALL create one. A module found by its `externalKey` SHALL be treated as a match only when it has a usage whose `consumer` is the municipality, or no usage at all; a module that only other organisations use SHALL NOT be changed and SHALL NOT be duplicated, and the row SHALL be skipped with reason `conflict: the application with this import key is used by another organisation, so it is not changed`, whatever `updateExisting` says. `module.externalKey` SHALL carry a property-level rule that lets only Nextcloud admins (group `admin`) create or change it; the import writes it with RBAC off. When a match exists the service SHALL update only the fields the module pack maps and SHALL leave every other field as it is. When the mapped fields equal the stored values it SHALL NOT save the module and SHALL report the row as `unchanged`. With `updateExisting=false` a matched row SHALL be reported as `skipped` with reason `exists`, without changes. A row without an APPID SHALL be skipped with reason `missing APPID`. When an APPID occurs more than once on one sheet, the first occurrence SHALL be imported and every later one SHALL be skipped with reason `duplicate APPID in file`. When an APPID occurs on both sheets, the row of the sheet the profile's `sheetPrecedence` ranks first ("Beheerde Applicaties CMDB") SHALL be imported, whichever sheet the export lists first, and the other row SHALL be skipped with reason `duplicate APPID in file` and a warning naming the APPID and the winning sheet. Before the file is read, the service SHALL check that the `module`, `organization`, `usage` and `contactPerson` schemas declare every property it matches on (for `module`: `externalKey`, `externalId`, `externalNumber`), and that the `module` schema is at least 0.3.8: it declares `applicationType` and `externalKey` carries an `authorization.update` rule for `admin`; when one lacks any, it SHALL answer 503 `SCHEMA_OUTDATED` with `details.schema` and `details.missing`, and SHALL write nothing, because OpenRegister answers a filter on an undeclared property with no rows and every row would be created again.

#### Scenario: Re-importing the same export creates no duplicates
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts

- **GIVEN** the anonymised export was imported once for "Gemeente Voorbeeldstad", which created the modules with APPID `1234` and `2`
- **WHEN** the same export is imported again for the same municipality
- **THEN** the report SHALL show 0 created and 2 unchanged rows
- **AND** the number of modules, organisations, usages and contact persons in the register SHALL be the same as after the first import

#### Scenario: A changed field is updated on re-import
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php imports a row, changes "Applicatie Naam" of APPID 2 to `naamtest124` in the row data, imports again, and asserts one module with the new name.

- **GIVEN** the module with APPID `2` was imported with name `naamtest123`, and an admin has since set its `website`
- **WHEN** a newer export where "Applicatie Naam" for APPID `2` is `naamtest124` is imported
- **THEN** the same module SHALL now have name `naamtest124`
- **AND** its `website` SHALL be unchanged
- **AND** the report SHALL show the row as `updated`

#### Scenario: An APPID that occurs twice in one file is imported once
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php feeds two rows with the same APPID, also across both sheets.

- **GIVEN** an upload where APPID `2` appears in row 2 and row 7 of "Beheerde Applicaties CMDB"
- **WHEN** it is imported
- **THEN** row 2 SHALL be imported
- **AND** row 7 SHALL be reported as `skipped` with reason `duplicate APPID in file`

#### Scenario: A changed Applicatie Code keeps the same module
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php imports APPID 42 with two different codes.

- **GIVEN** the module with APPID `42` was imported with "Applicatie Code" `APP-Oud`
- **WHEN** a newer export has APPID `42` with "Applicatie Code" `App-Nieuw`
- **THEN** the same module SHALL be updated, with `externalId` = `App-Nieuw` and the same `externalKey`

#### Scenario: An import key on another organisation's application is a conflict
@e2e exclude Needs a module of a second organisation carrying the first one's import key, which a browser user cannot set; tests/Unit/Service/CmdbExportImportServiceTest.php testAnImportKeyOnAnotherOrganisationsModuleIsAConflict asserts the row is skipped with the conflict reason under both updateExisting values, the module unchanged and no module or usage created, and testAModuleThisMunicipalityUsesOrNobodyUsesIsUpdated asserts a module the municipality shares with another, or that nobody uses yet, is still updated.

- **GIVEN** a module of "Gemeente Anderstad", used only by that municipality, whose `externalKey` is `topdesk:<uuid of Gemeente Voorbeeldstad>:1`
- **WHEN** a Nextcloud admin imports an export with APPID `1` for "Gemeente Voorbeeldstad"
- **THEN** the row SHALL be `skipped` with reason `conflict: the application with this import key is used by another organisation, so it is not changed`
- **AND** the module of "Gemeente Anderstad" SHALL be unchanged, and no module and no usage SHALL be created
- **AND** a module with that key that "Gemeente Voorbeeldstad" uses, or that no organisation uses yet, SHALL be updated as before

#### Scenario: Only an admin can change the import key
@e2e exclude Property-level write rules are enforced by OpenRegister's PropertyRbacHandler; tests/Unit/Settings/TopdeskCmdbFragmentTest.php testTheMergedModuleIsVersion039WithTheExternalIds asserts the merged module schema gives externalKey the update rule `admin` next to its read rule.

- **GIVEN** a signed-in member of `software-catalog-admins` who is not a Nextcloud admin
- **WHEN** they save a module with a changed `externalKey`
- **THEN** OpenRegister SHALL refuse the save naming `externalKey`
- **AND** the module's `externalKey` SHALL stay as it was, while a Nextcloud admin and the import can still set it

#### Scenario: An APPID on both sheets is imported from the Beheerde sheet
@e2e exclude Needs a workbook with the same APPID on both sheets; tests/Unit/Service/CmdbExportImportServiceTest.php testTheBeheerdeRowWinsOverTheOnbehRow lists the "Onbeh" row first and asserts the "Beheerde" row is created, the other skipped with its reason and warning.

- **GIVEN** an upload where APPID `8` is on row 2 of "Onbeh Applicaties CMDB" as `Onbeheerd` and on row 5 of "Beheerde Applicaties CMDB" as `Beheerd`
- **WHEN** it is imported
- **THEN** one module named `Beheerd` SHALL be created, whose usage note starts with `Beheer geregeld: ja`
- **AND** the "Onbeh" row SHALL be `skipped` with reason `duplicate APPID in file` and the warning `APPID 8 is also on sheet "Beheerde Applicaties CMDB", which wins; this row is not imported`

#### Scenario: An outdated register schema stops the import before it reads the file
@e2e exclude Needs a register whose module schema predates the import's properties; tests/Unit/Service/CmdbExportImportServiceTest.php testAModuleSchemaWithoutTheMatchPropertiesStopsTheImport removes externalKey from the module schema and asserts 503 SCHEMA_OUTDATED naming the schema and the properties, before any search and with no save, and tests/Unit/Controller/CmdbImportControllerTest.php asserts the status and the translated message.

- **GIVEN** an install whose `module` schema does not declare `externalKey`
- **WHEN** a Nextcloud admin imports a valid export
- **THEN** the endpoint SHALL answer 503 with error `SCHEMA_OUTDATED`, `details.schema` = `module` and `details.missing` containing `externalKey`
- **AND** the workbook SHALL NOT be read and no object SHALL be written
- **AND** the section SHALL point the admin to importing the register configuration again

#### Scenario: A module schema from before 0.3.8 stops the import
@e2e exclude Needs a register whose module schema predates 0.3.8; tests/Unit/Service/CmdbExportImportServiceTest.php testAModuleSchemaFromBefore038StopsTheImport removes `applicationType` and the `externalKey` update rule from the module schema, then the rule alone, and asserts SCHEMA_OUTDATED naming each, with no save.

- **GIVEN** an install whose `module` schema declares `externalKey`, `externalId` and `externalNumber`, but not `applicationType`, and whose `externalKey` carries no `authorization.update` rule for `admin`
- **WHEN** a Nextcloud admin imports a valid export
- **THEN** the endpoint SHALL answer 503 with error `SCHEMA_OUTDATED`, `details.schema` = `module` and `details.missing` = `["applicationType", "externalKey.authorization.update"]`
- **AND** no object SHALL be written, so the import never runs while any module editor can still change `externalKey`

### Requirement: A newly created module SHALL get a publicationDate when the admin publishes, and an existing one SHALL keep its own (REQ-CMDB-007)

The request SHALL carry `publish`, `true` by default, parsed like `updateExisting`: `true`, `false`, `1` or `0`, trimmed and in any case; any other value SHALL be refused with 400 `FIELD_INVALID` naming the field and the accepted values, before anything is read or written. With `publish=true`, when the service creates a `module` it SHALL set `publicationDate` to the time the import started, as an ISO 8601 date-time, so OpenCatalogi lists the module, also to anonymous visitors. With `publish=false` it SHALL create the module without a `publicationDate`, so the module is not public until an admin publishes it, and the report summary SHALL count those modules in `unpublished`. When it updates an existing `module` it SHALL NOT change `publicationDate` or `depublicationDate`, whatever `publish` says, also when they are empty. The section SHALL offer the choice as a switch "Publish the applications this import creates", on by default, whose help text says a published application is visible to anyone, including anonymous visitors of OpenCatalogi.

#### Scenario: OpenCatalogi can list an imported application
@e2e exclude Crosses into OpenCatalogi, whose catalogue configuration is outside this change; tests/Unit/Service/CmdbExportImportServiceTest.php asserts publicationDate on created modules, and the manual test plan checks the search in OpenCatalogi.

- **GIVEN** an OpenCatalogi catalogue that includes the stackiq register's `module` schema
- **WHEN** the anonymised export is imported with `publish` left at its default, `true`
- **THEN** each created module SHALL have a `publicationDate` that is not later than the moment the import finished
- **AND** a search in OpenCatalogi for `Aangetekend Mailen` SHALL find the module

#### Scenario: Re-import preserves publicationDate
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testTheFixtureCreatesModulesUsagesAndSuppliers asserts publicationDate on created modules, and testAnUpdateNeverWritesPublicationDate asserts an update leaves it as it was.

- **GIVEN** the module with APPID `1234` was imported with `publicationDate` 2026-10-01T09:00:00+00:00, and the module with APPID `2` was later depublished by an admin
- **WHEN** a newer export is imported that changes both modules' names
- **THEN** the module with APPID `1234` SHALL keep `publicationDate` 2026-10-01T09:00:00+00:00
- **AND** the module with APPID `2` SHALL keep its `depublicationDate` and SHALL NOT get a new `publicationDate`

#### Scenario: An import with publishing off creates unpublished modules
@e2e exclude The outcome is the absence of a field on the stored module; tests/Unit/Service/CmdbExportImportServiceTest.php testPublishDecidesThePublicationDateOfCreatedModulesOnly imports with publish false and asserts no publicationDate on the created modules, the unpublished count, and an updated module's publicationDate unchanged, then with publish true and absent asserts it is set, and tests/vitest/cmdbImport.spec.js asserts the section sends the switch as publish.

- **GIVEN** a module with APPID `1` that was published on 2026-01-01, and an export with APPID `1`, `2` and `3`
- **WHEN** a Nextcloud admin turns off "Publish the applications this import creates" and imports it
- **THEN** the modules for APPID `2` and `3` SHALL be created without a `publicationDate`, so an anonymous OpenCatalogi visitor does not find them
- **AND** the report summary SHALL show `unpublished` = 2
- **AND** the module with APPID `1` SHALL be updated and SHALL keep `publicationDate` 2026-01-01

#### Scenario: An unrecognised publish value is refused
@e2e exclude Validation; tests/Unit/Controller/CmdbImportControllerTest.php testPublishAcceptsOnlyExplicitValues asserts every accepted spelling and 400 FIELD_INVALID for the others with no import, and the Newman collection posts publish=maybe and asserts the 400.

- **GIVEN** a valid export
- **WHEN** an API caller posts it with `publish=maybe`
- **THEN** the endpoint SHALL answer 400 with error `FIELD_INVALID`, `details.field` = `publish` and `details.accepted` = `["true", "false"]`
- **AND** the workbook SHALL NOT be read and no object SHALL be written

### Requirement: A manufacturer SHALL become one supplier organisation, however many rows name it (REQ-CMDB-008)

The service SHALL map "Vendor" (the maker of the software) through the manufacturer pack to an `organization`. It SHALL match names after trimming, collapsing whitespace and ignoring case, first against the organisations it has already resolved during this import, then against existing organisations of type `Municipality`, then of type `Supplier`, and SHALL create one of type `Supplier` only when none matches. A Vendor that is the municipality's own name SHALL therefore reference the municipality, so one municipality is never also a second, Supplier organisation. The imported module's `provider` and the usage's `provider` SHALL reference that organisation. A row with an empty "Vendor" SHALL be imported without a provider. "Leverancier" and "Hostingpartij" SHALL NOT be read. It SHALL resolve the manufacturer only after the module match has decided the row is created or updated, so a row skipped as a conflict or as `exists` creates no organisation.

#### Scenario: Rows with the same manufacturer share one organisation

<!-- @e2e exclude covered by tests/Unit/Service/CmdbExportImportServiceTest.php::testAVendorIsOneSupplier (phpunit) — the import is a service run over an export file with a faked object store; the test imports Fabfrikant in three spellings and asserts one Supplier and the same provider on all three modules, and goes red when names are not normalised -->

- **GIVEN** three rows whose "Vendor" is `Fabfrikant`, `Fabfrikant ` and `FABFRIKANT`
- **WHEN** they are imported
- **THEN** exactly one organisation `Fabfrikant` of type `Supplier` SHALL exist
- **AND** all three modules SHALL have `provider` = its uuid

#### Scenario: A skipped row creates no supplier
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testAnImportKeyOnAnotherOrganisationsModuleIsAConflict and testUpdateExistingFalseSkipsMatches assert the organisation store is unchanged after a conflict row and after an `exists` row with a vendor not seen before.

- **GIVEN** a row whose module is a conflict, or exists while "Update existing records" is off, and whose "Vendor" names no known organisation
- **WHEN** it is imported
- **THEN** the row SHALL be reported as skipped
- **AND** no organisation SHALL be created

#### Scenario: An existing supplier is reused
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testAVendorIsOneSupplier seeds the Supplier "Aangetekend B.V." and asserts that the module of its row gets it as provider and no second supplier is created.

- **GIVEN** an existing organisation `Aangetekend B.V.` of type `Supplier`
- **WHEN** the "Onbeh" row with "Vendor" `Aangetekend B.V.` is imported
- **THEN** no new organisation SHALL be created
- **AND** the module with APPID `1234` SHALL have `provider` = the existing organisation's uuid

#### Scenario: A municipality that builds its own applications stays one organisation

<!-- @e2e exclude covered by tests/Unit/Service/CmdbExportImportServiceTest.php::testAVendorNamedAsTheMunicipalityIsTheMunicipality (phpunit) — the import is a service run over an export file with a faked object store; the test asserts the modules point at the municipality and no organisation is created, and goes red when names are not normalised -->

- **GIVEN** the municipality `Gemeente Voorbeeldstad` and rows whose "Vendor" is `Gemeente Voorbeeldstad`
- **WHEN** they are imported
- **THEN** their modules SHALL have `provider` = the municipality's uuid
- **AND** no organisation of type `Supplier` named `Gemeente Voorbeeldstad` SHALL be created

### Requirement: Each imported application SHALL have one usage that links it to the municipality (REQ-CMDB-009)

For each imported module the service SHALL keep exactly one `usage` with `consumer` = the municipality and `module` = the module, found by those two references and created when missing. The usage pack SHALL map "Applicatie Status" to `status` and "Classificatie" to `timeClassification` through lookups, "End-of-Life Functioneel" to `startDateOutPhased`, and the sheet's `Beheer` constant, "Cluster" and "Applicatie Eigenaar (Afdeling)" to `internalAnnotation`, so the note records whether maintenance is arranged (`Beheer geregeld: nee` for "Onbeh Applicaties CMDB", `ja` for "Beheerde Applicaties CMDB"). Empty parts SHALL be left out of the note. `internalAnnotation` and `timeClassification` SHALL be written only when the usage is created or the field is empty, so a note or TIME classification an admin set in stackiq is never overwritten by a re-import; `status`, `startDateOutPhased`, `provider` and `businessOwner` follow the export on every update. A status that changed in the source SHALL reach the usage: the usage lifecycle SHALL declare, per state, a transition to it from every other state with `authorization` `["admin"]` (fragment `topdesk-cmdb-import.json`, usage 1.5.6), so the import follows TOPdesk while every other user keeps the regular transitions. The section's help text for "Update existing records" SHALL say which fields a re-import overwrites and which it only sets on create.

#### Scenario: The usage records whether maintenance is arranged
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php imports a row from each sheet.

- **GIVEN** a row on "Onbeh Applicaties CMDB" with "Cluster" `H10` and "Applicatie Eigenaar (Afdeling)" `H10 Accounting`
- **WHEN** it is imported
- **THEN** its usage SHALL have `internalAnnotation` = `Beheer geregeld: nee / H10 / H10 Accounting`
- **AND** a row on "Beheerde Applicaties CMDB" without a cluster SHALL get `Beheer geregeld: ja / <department>`

#### Scenario: Portaliq can show the application to the municipality
<!-- @e2e exclude covered in part by tests/Unit/Service/CmdbExportImportServiceTest.php::testTheFixtureCreatesModulesUsagesAndSuppliers (phpunit): every imported module gets a usage whose consumer is the municipality and whose module is the module's uuid, and the names Aangetekend Mailen and naamtest123 are on the saved modules. Not asserted: the Portaliq account seeing them under Software we use, which needs the Portaliq app -->

- **GIVEN** a Portaliq account with claim `stackiq.organisationId` = the uuid of "Gemeente Voorbeeldstad"
- **WHEN** the anonymised export is imported for "Gemeente Voorbeeldstad"
- **THEN** a usage SHALL exist for each imported module with `consumer` = that uuid and `module` = the module's uuid
- **AND** that account SHALL see `Aangetekend Mailen` and `naamtest123` under "Software we use"

#### Scenario: A re-import follows TOPdesk's status and keeps the TIME classification set in stackiq
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testAReimportFollowsTheStatusAndKeepsTheTimeClassificationOfAUsage re-imports two rows and asserts the status follows the export, an edited TIME classification stays, empty ones are filled, and the phase-out date follows the export, and tests/Unit/Service/Cmdb/CmdbImportProfileTest.php asserts the two create-only usage fields.

- **GIVEN** the usage of APPID `1` for "Gemeente Voorbeeldstad" whose status an admin set to `To be phased out` and whose TIME classification to `Migrate`, and the usage of APPID `2` with neither
- **WHEN** a newer export with "Applicatie Status" `In productie`, "Classificatie" `Tolereren` and "End-of-Life Functioneel" `53359` for both is imported
- **THEN** the usage of APPID `1` SHALL get `In production`, SHALL keep `Migrate`, and SHALL get `startDateOutPhased` = `2046-02-01`
- **AND** the usage of APPID `2` SHALL get `In production` and `Tolerate`

#### Scenario: A re-import does not add a second usage
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testReimportingTheSameExportChangesNothing imports twice and asserts unchanged object counts, usages included.

- **GIVEN** the module with APPID `2` already has a usage for "Gemeente Voorbeeldstad"
- **WHEN** a newer export is imported for the same municipality
- **THEN** the module with APPID `2` SHALL still have exactly one usage for "Gemeente Voorbeeldstad"

### Requirement: The owner SHALL become a contact person of the municipality through Nextcloud Contacts, never a user account, and SHALL never be publicly readable (REQ-CMDB-010)

The business owner pack SHALL map "Applicatie Eigenaar (Persoon)" (the display name, which may be a function instead of a person's name) to `name` and "Applicatie Eigenaar (Functie)" (the role) to `role`, and SHALL map the optional columns "Applicatie Eigenaar (E-mail)" to `email` and "Applicatie Eigenaar (Personeelsnummer)" to `employeeNumber`. Those two column names are placeholders until the municipality names the columns of its export; an administrator renames their `source` in OpenRegister's pack editor (REQ-CMDB-021), and the import then reads the renamed columns without a stackiq release. The profile SHALL list the two placeholder columns as absent on both CMDB sheets, so an export without them raises no "optional column not found" warning; after a rename the absent list no longer names them, so an export with the renamed columns on only one CMDB sheet warns for the other. The business-owner pack SHALL map, and set as a default, only `name`, `role`, `email` and `employeeNumber` (extending the list in REQ-CMDB-021). No technical owner SHALL be imported; the functional administrator columns SHALL NOT be read. For the owner the service SHALL resolve a Nextcloud contact through `StackiqContactSyncService`, all in a dedicated address book "Stackiq CMDB owners" of the admin who runs the import (`StackiqContactSyncService::syncToNamedAddressBook()` and `searchNamedAddressBook()`), which is created on first use: when the row has an employee number, by the contact whose UID is `stackiq-cmdb-owner-` followed by the HMAC-SHA256, keyed with a key derived from the instance's `secret`, of the municipality's uuid, `|` and the lower-cased, trimmed number (a number Excel stored as `1234.0`, or with leading zeros as `01234`, counts as `1234`), and otherwise by creating the contact with that UID, without matching another contact on the row's e-mail address, so two namesakes with their own number stay two owners, also with a shared e-mail address, and a renamed owner keeps the contact; the number itself SHALL NOT be stored on the contact, and SHALL NOT be recoverable from the UID without the instance's secret. A value without a digit other than 0 (such as `-`, `0` or `n.v.t.`) SHALL count as no employee number; without an instance secret the number SHALL NOT be used, and a warning SHALL be logged once per import. Without an employee number it SHALL match on the e-mail address when the row has one (any address of the contact), and otherwise on an exact match on the display name, and otherwise create one; neither match SHALL return a contact whose UID carries the `stackiq-cmdb-owner-` prefix, which belongs to an employee number. A new contact SHALL carry the e-mail address when the row has one. It SHALL NOT match a contact in any other address book of the admin, and SHALL NOT add an owner to them. It SHALL then reuse or create one `contactPerson` with that `contactsUid`, `organization` = the municipality and `role` = "Applicatie Eigenaar (Functie)" when given, and SHALL set `usage.businessOwner` to it. An owner first imported by name or e-mail address and later with an employee number gets the employee-number contact and its own `contactPerson`; the usage follows the export (REQ-CMDB-009) and the earlier contact stays in the address book. The import SHALL NOT create Nextcloud user accounts. When Nextcloud Contacts is unavailable, the row SHALL be imported without an owner and SHALL carry a warning. `contactPerson` and `usage` SHALL have no public read rule, so the owner is never readable by an anonymous visitor; a published module SHALL refer to them by relation only.

#### Scenario: The owner becomes the business owner
@e2e exclude Needs a Contacts address book; tests/Unit/Service/CmdbExportImportServiceTest.php asserts the calls to a StackiqContactSyncService test double and the saved contactPerson.

- **GIVEN** the "Onbeh" row with "Applicatie Eigenaar (Persoon)" `Achternaam, Voornaam` and "Applicatie Eigenaar (Functie)" `Afdelingshoofd`, and the "Beheerde" row whose person column holds the function `Teamleider Applicatiebeheer`
- **WHEN** they are imported for "Gemeente Voorbeeldstad"
- **THEN** one `contactPerson` SHALL exist per owner with the resolved `contactsUid`, `organization` = "Gemeente Voorbeeldstad" and the function as `role`
- **AND** each usage SHALL have `businessOwner` = its owner's contact person and no `technicalOwner`
- **AND** no Nextcloud user account SHALL be created

#### Scenario: Imported owners are never readable anonymously
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts

- **GIVEN** the anonymised export was imported, creating contact persons for its owners
- **WHEN** a visitor who is not signed in lists the `contactPerson` and `usage` objects through OpenRegister, or searches OpenCatalogi for an imported application
- **THEN** OpenRegister SHALL return no contact person and no usage
- **AND** the OpenCatalogi search hit SHALL carry no owner name, and its `contactPerson` and `usages` SHALL be empty or ids only

#### Scenario: The same owner on two rows is one contact person
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testTheSameOwnerOnTwoRowsIsOneContactPerson.

- **GIVEN** two rows with the same "Applicatie Eigenaar (Persoon)"
- **WHEN** they are imported
- **THEN** exactly one `contactPerson` for that contact SHALL exist for the municipality, referenced by both usages

#### Scenario: A namesake in the admin's own address book is not linked
@e2e exclude Needs a CardDAV backend with two address books; tests/Unit/Service/CmdbExportImportServiceTest.php testOwnersAreMatchedOnlyInTheOwnersAddressBook asserts a personal contact with the owner's exact name is not linked while a contact in the owners' address book is reused, and tests/Unit/Service/StackiqContactSyncServiceTest.php testAnExistingContactIsMatchedOnlyInTheNamedAddressBook asserts the same for an e-mail address against the contacts manager's address book keys.

- **GIVEN** an admin whose personal address book holds a contact "Voornaam Achternaam", and whose "Stackiq CMDB owners" address book holds "Teamleider Applicatiebeheer"
- **WHEN** they import a row with owner `Achternaam, Voornaam` and a row with owner `Teamleider Applicatiebeheer`
- **THEN** the first owner SHALL get a new contact in "Stackiq CMDB owners", and the personal contact SHALL NOT be linked or changed
- **AND** the second owner SHALL reuse the contact already in "Stackiq CMDB owners"

#### Scenario: A new owner contact goes into the dedicated address book
@e2e exclude Needs a CardDAV backend; tests/Unit/Service/StackiqContactSyncServiceTest.php testNewContactsGoIntoTheNamedAddressBook asserts the "Stackiq CMDB owners" address book is created once and holds every new card, with no other address book written, and tests/Unit/Service/CmdbExportImportServiceTest.php testTheOwnerBecomesTheBusinessOwner asserts the import asks for that address book.

- **GIVEN** an admin with a personal address book and no "Stackiq CMDB owners" address book
- **WHEN** they import a row whose owner has no Nextcloud contact yet
- **THEN** an address book "Stackiq CMDB owners" SHALL be created for that admin and SHALL hold the new contact
- **AND** the admin's personal address book SHALL NOT receive a contact
- **AND** when the address book cannot be created, the row SHALL be imported without an owner and SHALL carry a warning

#### Scenario: Contacts disabled does not block the import
@e2e exclude Environment condition; tests/Unit/Service/CmdbExportImportServiceTest.php sets isAvailable() to false.

- **GIVEN** the Nextcloud Contacts app is disabled
- **WHEN** the anonymised export is imported
- **THEN** both modules and usages SHALL be saved without owners
- **AND** each row with an owner SHALL carry the warning that owners were skipped because Contacts is unavailable

#### Scenario: An owner with an employee number is matched on it, not on the name
@e2e exclude Needs a CardDAV backend; tests/Unit/Service/CmdbExportImportServiceTest.php testAnOwnerWithAnEmployeeNumberIsMatchedOnItNotOnTheName asserts the contacts and contact persons through a StackiqContactSyncService test double, and tests/Unit/Service/StackiqContactSyncServiceTest.php testANewContactTakesTheGivenUid asserts the card is created with the given UID.

- **GIVEN** two rows whose owner is `Achternaam, Voornaam`, with employee numbers `1001` and `2002`
- **WHEN** they are imported for "Gemeente Voorbeeldstad"
- **THEN** two contacts and two `contactPerson` objects SHALL exist, and the UID of the first SHALL be the one derived from `1001` and the municipality, without the number in it
- **AND** when a later export names the owner of `1001` `Nieuwenaam, Voornaam` with the number stored as `1001.0`, the usage SHALL keep that same contact person

#### Scenario: A shared e-mail address does not merge owners with their own employee number
@e2e exclude Needs a CardDAV backend; tests/Unit/Service/CmdbExportImportServiceTest.php testASharedEmailAddressDoesNotMergeOwnersWithTheirOwnNumber asserts two contacts, and tests/Unit/Service/StackiqContactSyncServiceTest.php testAGivenUidIsNotOverriddenByAnEmailMatch asserts the given UID wins over an e-mail match.

- **GIVEN** two rows whose owner is `Achternaam, Voornaam`, both with e-mail address `team@example.org`, with employee numbers `1001` and `2002`
- **WHEN** the export is imported
- **THEN** two contacts SHALL exist, with the UIDs derived from `1001` and `2002`, and two `contactPerson` objects

#### Scenario: An owner without an employee number never takes an employee-number contact
@e2e exclude Needs a CardDAV backend; tests/Unit/Service/CmdbExportImportServiceTest.php testAnOwnerWithoutANumberNeverTakesANumberContact covers it.

- **GIVEN** a row with owner `Achternaam, Voornaam`, e-mail address `team@example.org` and employee number `1001`
- **AND** a row with another owner and the same e-mail address, and a row with owner `Achternaam, Voornaam`, both without an employee number
- **WHEN** the export is imported
- **THEN** three contacts and three `contactPerson` objects SHALL exist

#### Scenario: A placeholder in the employee number column is no employee number
@e2e exclude Needs a CardDAV backend; tests/Unit/Service/CmdbExportImportServiceTest.php testAPlaceholderInTheNumberColumnIsNoEmployeeNumber and tests/Unit/Service/Cmdb/CmdbOwnerIdentityTest.php testAValueWithoutANumberGivesNoUid cover it.

- **GIVEN** two rows with different owners whose employee number cell holds `-`
- **WHEN** the export is imported
- **THEN** the owners SHALL be matched on their names and two contacts SHALL exist, neither with a UID derived from an employee number

#### Scenario: Without an employee number the e-mail address matches the owner
@e2e exclude Needs a CardDAV backend; tests/Unit/Service/CmdbExportImportServiceTest.php testAnOwnerWithOnlyAnEmailAddressIsMatchedOnIt.

- **GIVEN** the owners' address book holds a contact "Voornaam Achternaam" without an e-mail address
- **WHEN** a row with owner `Achternaam, Voornaam` and e-mail address `v.achternaam@example.org` is imported twice
- **THEN** one new contact with that e-mail address SHALL exist next to the namesake, and one `contactPerson`

#### Scenario: Renamed owner columns are read without a stackiq release
@e2e exclude Needs OpenRegister's pack store; tests/Unit/Service/CmdbExportImportServiceTest.php testRenamedOwnerColumnsInOpenRegisterAreRead uses the fake migration-pack service, and tests/Unit/Service/Cmdb/CmdbImportPackRulesTest.php testTheOwnerPackMayMapAnEmailAddressAndAnEmployeeNumber asserts the renamed pack passes the import's rules.

- **GIVEN** the business-owner pack in OpenRegister maps "E-mailadres eigenaar" to `email` and "Pers.nr. eigenaar" to `employeeNumber`
- **WHEN** a row with those columns is imported
- **THEN** the owner SHALL be matched on the employee number and the new contact SHALL carry the e-mail address
- **AND** the row SHALL carry no warning

### Requirement: Each row SHALL be processed in isolation and reported with its outcome (REQ-CMDB-011)

The service SHALL process every non-empty row in its own error boundary. An exception in one row SHALL mark that row `failed` with the reason and SHALL NOT stop the import or change the outcome of other rows. Rows whose cells are all empty SHALL be ignored and not counted. The response SHALL contain a summary (rows read, created, updated, unchanged, skipped, failed, warnings) and one entry per counted row with sheet, row number, APPID, application name, outcome, reasons, warnings and the uuids of the module and usage. Report entries and log lines SHALL NOT contain owner names, e-mail addresses or other person data. The section SHALL render report values as text, never as HTML.

#### Scenario: Upload with a per-row report
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts

- **GIVEN** a Nextcloud admin, "Gemeente Voorbeeldstad" selected, and the anonymised export
- **WHEN** they start the import and it finishes
- **THEN** the section SHALL show 2 rows read and 2 created
- **AND** the report SHALL list `Onbeh Applicaties CMDB` row 2 APPID `1234` and `Beheerde Applicaties CMDB` row 2 APPID `2`, each with outcome `created` and a link to its module
- **AND** the hundreds of formatted but empty rows in both sheets SHALL NOT appear in the report

#### Scenario: One bad row does not stop the others
@e2e exclude Fault injection; tests/Unit/Service/CmdbExportImportServiceTest.php makes saveObject() throw for one row of three.

- **GIVEN** an export with three rows, where saving the module of the second row fails in OpenRegister
- **WHEN** it is imported
- **THEN** rows 1 and 3 SHALL be `created`
- **AND** row 2 SHALL be `failed` with a reason naming the step that failed
- **AND** the response SHALL be 200 with that summary

#### Scenario: A row without a name is skipped with its reason
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testRowsAreSkippedWithTheirReasons asserts the row is skipped with `missing Applicatie Naam`.

- **GIVEN** a row on "Beheerde Applicaties CMDB" with an APPID but an empty "Applicatie Naam"
- **WHEN** it is imported
- **THEN** it SHALL be `skipped` with reason `missing Applicatie Naam`

### Requirement: Records missing from a newer export SHALL be archived by default or kept on request (REQ-CMDB-012)


The import SHALL accept `missingRecords` with the values `keep` and `archive`; `archive` is the default. With `keep` it SHALL NOT change, archive, depublish or delete a module, usage, organisation or contact person because its APPID is absent from the upload. With `archive` it SHALL reconcile as REQ-CMDB-015 describes. Any other value, including the reserved `mark` and `remove`, SHALL be refused with 422 `MISSING_RECORDS_UNSUPPORTED`, naming both accepted values in `details.accepted`. The accepted values SHALL be declared in the import profile.

(Previously: `keep` was the only accepted value and the default; records missing from a newer export were always left untouched.)

#### Scenario: An application dropped from the export stays when records are kept
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testRecordsMissingFromTheExportStayWhenKept imports two rows, then one with `missingRecords` `keep`, and asserts the other module and usage are unchanged.

- **GIVEN** the modules with APPID `1` and `7` were imported for "Gemeente Voorbeeldstad"
- **WHEN** a newer export that only contains APPID `1` is imported with `missingRecords` `keep`
- **THEN** the module with APPID `7` and its usage SHALL be unchanged

#### Scenario: Without the option a missing application is reconciled
@e2e exclude Validation; tests/Unit/Controller/CmdbImportControllerTest.php testMissingRecordsDefaultsToArchive asserts the service receives `archive` when the field is absent and the sent value otherwise.

- **GIVEN** a valid export
- **WHEN** a Nextcloud admin posts it without `missingRecords`
- **THEN** the import SHALL run with `archive`

#### Scenario: A reserved value is refused
@e2e exclude Validation; tests/Unit/Controller/CmdbImportControllerTest.php testAReservedMissingRecordsValueIsRefused.

- **GIVEN** a valid export
- **WHEN** a Nextcloud admin posts it with `missingRecords=remove`
- **THEN** the endpoint SHALL answer 422 with error `MISSING_RECORDS_UNSUPPORTED` and `details.accepted` `["keep", "archive"]`
- **AND** no object SHALL be written

### Requirement: A running import SHALL report its progress and SHALL stop when cancelled (REQ-CMDB-013)

The import SHALL run as a `ProgressTracker` operation of type `cmdb_import` under the `operationId` the client sends, or under a generated one, returned as `operationId` in the report, when the client's id does not match `cmdb-` plus 8 to 64 letters, digits or hyphens, or belongs to a `cmdb_import` that is still running; it SHALL update the processed row count after every row, readable through the existing `GET /api/progress/{operationId}`. `POST /api/cmdb-import/{operationId}/cancel`, admin-only (like the import, not open to delegated groups) and CSRF-protected, SHALL request cancellation. The service SHALL check for cancellation between rows, SHALL keep the rows already processed, and SHALL return the report with `cancelled: true`. The final report SHALL also be stored with the operation, so it can be read again within the tracker's lifetime. One import SHALL run per register at a time: the import SHALL hold an exclusive lock on its register from before the file is read until it returns or fails, and a second import while the lock is held SHALL be refused with 409 `IMPORT_IN_PROGRESS` before it reads the file or writes anything, because every match is find-then-create and two interleaved runs would each create the same records.

#### Scenario: The admin follows and cancels a running import
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts covers the section: the progress, the cancel request for the page's operation and the cancelled report. A two-row import finishes before a cancel can land between rows, so the server's stop before the next row is asserted by tests/Unit/Service/CmdbExportImportServiceTest.php testACancelStopsBetweenRows (cancel after row 1 of three: one processed row, cancelled true).

- **GIVEN** an import of three rows that is running
- **WHEN** the admin presses Cancel after the first row is done
- **THEN** the service SHALL stop before the second row
- **AND** the report SHALL show 1 processed row and `cancelled: true`
- **AND** the module created for the first row SHALL stay

#### Scenario: A malformed or still-running operation id is replaced
@e2e exclude The page always sends a fresh valid id; tests/Unit/Service/CmdbExportImportServiceTest.php testTheIdOfARunningOperationIsReplaced starts an operation under an id and imports with the same id, and testAnIdWithATrailingNewlineIsRefused imports with "cmdb-12345678\n"; both assert the report's operationId is a new id matching the pattern, and the first that the running operation keeps its owner and progress.

- **GIVEN** a `cmdb_import` operation `cmdb-live-00001` that is still running for another admin
- **WHEN** a Nextcloud admin imports with `operationId` `cmdb-live-00001`, or with `cmdb-12345678` followed by a newline
- **THEN** the import SHALL run under a generated id, and the report's `operationId` SHALL be that id
- **AND** the running operation SHALL keep its owner and its progress

#### Scenario: A second import while one runs is refused
@e2e exclude Two concurrent multipart requests cannot be timed reliably in the browser suite; tests/Unit/Service/CmdbExportImportServiceTest.php testASecondImportWhileOneRunsIsRefused starts a second import from inside the first and asserts 409 IMPORT_IN_PROGRESS with no save while the first runs on, testTheLockIsReleasedWhenTheImportThrows asserts the lock is released after a failure, and tests/Unit/Controller/CmdbImportControllerTest.php asserts the status and the translated message.

- **GIVEN** an import for "Gemeente Voorbeeldstad" that is running
- **WHEN** a second admin starts an import into the same register
- **THEN** the endpoint SHALL answer 409 with error `IMPORT_IN_PROGRESS` to the second admin
- **AND** the second import SHALL write nothing, and the first SHALL run to its end
- **AND** once the first import has returned or failed, a new import SHALL be accepted

### Requirement: The admin settings SHALL offer a CMDB import section (REQ-CMDB-014)


Stackiq's admin settings page SHALL show a section "CMDB import", rendered by the settings page and not registered as an in-app route. The section SHALL let the admin choose an existing municipality or type the name of a new one, choose an `.xlsx` file, choose what happens to applications missing from the export (archive, the default, or keep) with a one-sentence help text that says what each does and the details in the section's information panel, and start the import. While the import runs it SHALL show a progress bar and a Cancel button. Afterwards it SHALL show the summary, including the archived, unarchived, deleted and restored counts when they are not zero, and a report table that can be filtered by outcome, including those four; a reconciliation row SHALL show no row number. The section SHALL also show the mapping the import uses (REQ-CMDB-020), as tables: the export's sheets and columns, and per sheet pack its source, its version, a hint when a newer shipped pack was not applied, and a link "Edit in OpenRegister" when the pack has an `editUrl`; the municipality pack, which maps the import options and no column, SHALL NOT be listed. When the endpoint answers 503 for a stored pack, the error SHALL carry the same link from `details.editUrl`. The section SHALL offer no editing of the mapping itself. The sheet names in its help text SHALL come from that mapping, every sheet it names and in its order, whatever their number, and so SHALL the archive sheet its texts name, with no archive sheet when the profile names none; the shipped names are the fallback until the mapping has loaded or when it cannot be loaded. Every control SHALL have a visible label, and every string SHALL be translatable.

(Previously: the section had no mapping block, and the sheet names in its help text were a constant in the page, which could drift from the profile on the server. This block also carries the missing-applications choice, the four counts and the reconciliation rows of cmdb-import-archive-reconciliation, which modifies REQ-CMDB-014 too (before it, the request always sent `keep`); both changes carry this same block, so archiving them in either order leaves the whole requirement.)

#### Scenario: The admin runs an import from the settings page
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts

- **GIVEN** a Nextcloud admin on stackiq's admin settings page
- **WHEN** they choose "Gemeente Voorbeeldstad", choose the anonymised export and press "Import"
- **THEN** a progress bar SHALL appear while the import runs
- **AND** afterwards the summary and the report table SHALL be shown
- **AND** filtering the table on `created` SHALL show the two imported rows

#### Scenario: The admin chooses to keep missing applications
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts

- **GIVEN** the section
- **WHEN** the admin selects "Keep them as they are" and starts the import
- **THEN** the request SHALL carry `missingRecords=keep`
- **AND** without a choice it SHALL carry `missingRecords=archive`

#### Scenario: The sheet names in the help come from the server
@e2e tests/e2e/spec-coverage/cmdb-import-mapping.spec.ts

- **GIVEN** a Nextcloud admin on stackiq's admin settings page
- **WHEN** the mapping endpoint has answered
- **THEN** the help text under the file control SHALL name the sheets the endpoint returned
- **AND** a profile with one, two or three sheets SHALL give a help text and an info text that name exactly those sheets, with no sheet the profile does not name and no description tied to a sheet's position
- **AND** when the endpoint fails, it SHALL name the shipped sheets and the mapping block SHALL show the error

#### Scenario: The archive sheet in the help comes from the server
<!-- @e2e exclude covered by tests/vitest/CmdbImport.spec.js::names the profile's archive sheet in the info panel, and no archive sheet when the profile names none (vitest): the info text, the too-large hint and the missing-records note name the sheet Archief when the mapping answers it, and name no archive sheet and say the import only archives when it answers null -->

- **GIVEN** the mapping endpoint answers `profile.archiveSheet` `Archief`
- **WHEN** the section renders its information panel and a too-large error
- **THEN** the info text, the paragraph on applications missing from the export and the hint SHALL name the sheet `Archief`
- **AND** when it answers `null`, none of them SHALL name an archive sheet, and the paragraph SHALL say that the import only archives

#### Scenario: The section lists the mapping and links each pack to its editor
@e2e tests/e2e/spec-coverage/cmdb-import-mapping.spec.ts

- **GIVEN** a Nextcloud admin on stackiq's admin settings page
- **WHEN** the mapping block of the "CMDB import" section has loaded
- **THEN** a table of the export SHALL list the sheets read and the match, name, required and date columns, and a table of the packs SHALL show each of the four sheet packs with its source and version and a link "Edit in OpenRegister" to its `editUrl`
- **AND** the municipality pack, which maps the import options and no column, SHALL NOT be listed
- **AND** when the endpoint answers 503 for a stored pack, the error SHALL show a link "Edit in OpenRegister" to its `details.editUrl`
- **AND** the block SHALL hold no input field

#### Scenario: An edited pack whose newer shipped version was not applied says so
<!-- @e2e exclude covered by tests/vitest/cmdbImportMapping.spec.js::marks an edited pack and says a newer shipped version was not applied (vitest) — the edited usage pack says version 1.1.0 was not applied, and the unedited row shows no hint; the test goes red when the hint shows on every row -->

- **GIVEN** the mapping endpoint answers an edited usage pack with `newerShipped` `true` and `shippedVersion` `1.1.0`
- **WHEN** the mapping block renders
- **THEN** the usage row SHALL say that stackiq ships version `1.1.0`, that it was not applied because the pack was edited, and how to use the shipped version
- **AND** a row whose `newerShipped` is `false` SHALL show no such hint

### Requirement: The admin settings SHALL show the mapping the import uses (REQ-CMDB-020)

`GET /api/settings/cmdb-import/mapping` SHALL be reachable only by Nextcloud admins and SHALL require Nextcloud's CSRF token; like the import routes (REQ-CMDB-001) it SHALL NOT carry `#[AuthorizedAdminSetting]`, `#[NoAdminRequired]` or `#[NoCSRFRequired]`. It SHALL load the import profile and every pack through the same loader, store and validator the import uses (REQ-CMDB-021), and SHALL answer 200 with a flat envelope of three keys:

- `profile`: the profile's `id`, `name`, `version`, `sheets` with each sheet's `name`, `constants` and `absentColumns`, `archiveSheet` (the sheet of which the import reads only the APPID column, REQ-CMDB-015, or null when the profile names none or names one of its source sheets), `sheetPrecedence`, `keyColumn`, `nameColumn`, `requiredColumns`, `dateColumns` (the columns the import converts from Excel dates, REQ-CMDB-005), `idColumns`, `emptyValues`, `externalKeyPrefix`, `missingRecords` and `profileFile`;
- `packs`: one entry per target in the order module, manufacturer, municipality, usage, businessOwner, each with `target`, `file`, `id`, `name`, `version`, `description`, `fieldMappings`, the write rules `defaults`, `createOnlyDefaults`, `createOnlyFields` and `neverWritten`, and where the pack comes from: `source` (`openregister` or `file`), `packId` (the OpenRegister row id, or null), `storedVersion` (or null), `shippedVersion`, `edited` (whether the stored pack differs from what stackiq seeded; null when unknown or for a file), `newerShipped` (an edited pack kept a newer shipped pack out), `editable` (false for the municipality pack), `updatePending` (an unedited stored pack that the next import run replaces with the shipped one; then `version`, `fieldMappings`, `defaults` and the other pack fields show the shipped pack and `storedVersion` what OpenRegister holds) and `editUrl` (the absolute link to the pack's editor in OpenRegister, built by Nextcloud's URL generator so an instance that needs `/index.php` gets it, or null when the pack is not stored there or the link cannot be built);
- `openRegisterPacks`: whether OpenRegister's migration-pack store is available.

Each field mapping SHALL carry `source`, `target`, `required` (a boolean) and `transform` as the pack stores it. `createOnlyDefaults` holds values the import sets on create only, `createOnlyFields` the mapped fields written on create or, on an existing object, only when the stored value is empty (a key of `createOnlyDefaults` only when it is also a mapped field), and `neverWritten` the fields the import never writes on an existing object. When the validator is missing, a pack is unreadable, invalid or breaks a rule of the import, or the store that holds the packs is gone, the endpoint SHALL answer 503 `MAPPING_UNAVAILABLE` in the import's error envelope (`success`, `error`, `message`, `details`) with the loader's reason in `details.reason` (its first line, at most 500 characters), and for a pack stored in OpenRegister its slug in `details.pack`, its row id in `details.packId` and the link to its editor in `details.editUrl` (null when the link cannot be built). Reading the mapping SHALL change nothing: it SHALL NOT seed, update or delete a pack in OpenRegister and SHALL NOT write stackiq's app config; a pack the store does not hold yet SHALL be answered from its shipped file (`source` `file`), and an unedited stored pack that a newer shipped pack would replace SHALL be answered as the import will run it, that is as the shipped pack with `updatePending` `true`, without writing anything; a stored pack of which OpenRegister reports no last-saved time is kept by the import and answered as stored. The "CMDB import" section SHALL show, per pack, its source, its version, a hint when a newer shipped pack was not applied, a hint when an update is pending (`updatePending`: the shipped version replaces the stored one at the next import), and a link "Edit in OpenRegister" when the pack has an `editUrl`; when the endpoint answers 503 for a stored pack, the error SHALL carry the same link from `details.editUrl`. Per sheet pack it SHALL also show, as text in accessible tables, the field mappings (`source`, `target`, `required`, the transform's type) and the write rules that have values (`defaults`, `createOnlyDefaults`, `createOnlyFields`, `neverWritten`). It SHALL offer no editing itself.

#### Scenario: An admin reads the mapping the import uses
@e2e tests/e2e/spec-coverage/cmdb-import-packs.spec.ts

- **GIVEN** a Nextcloud admin, with OpenRegister's migration-pack store holding the seeded packs
- **WHEN** they request `GET /api/settings/cmdb-import/mapping`
- **THEN** the endpoint SHALL answer 200 with `profile.sheets` naming "Onbeh Applicaties CMDB" and "Beheerde Applicaties CMDB", `profile.keyColumn` `APPID` and `openRegisterPacks` `true`
- **AND** `packs` SHALL hold five entries with targets module, manufacturer, municipality, usage and businessOwner
- **AND** the module, manufacturer, usage and businessOwner packs SHALL have `source` `openregister`, a `packId` and an `editUrl` ending in `/apps/openregister/migration-packs/<packId>`
- **AND** the municipality pack SHALL have `source` `file`, `editable` `false` and `editUrl` `null`
- **AND** the usage pack SHALL list a mapping from "Applicatie Status" to `status` with a `lookup` transform whose `map` sends "In productie" to "In production"

#### Scenario: A broken stored pack is reported with its name
@e2e tests/e2e/spec-coverage/cmdb-import-packs.spec.ts

- **GIVEN** the usage pack in OpenRegister maps a column to `provider`
- **WHEN** a Nextcloud admin requests the mapping
- **THEN** the endpoint SHALL answer 503 with error `MAPPING_UNAVAILABLE`
- **AND** `details.pack` SHALL be `stackiq-topdesk-usage`, `details.packId` its row id, `details.editUrl` the link to its editor ending in `/apps/openregister/migration-packs/<packId>`, and `details.reason` SHALL name the pack, its id and the broken rule on one line of at most 500 characters

#### Scenario: A user who is not a Nextcloud admin cannot read the mapping
@e2e tests/e2e/spec-coverage/cmdb-import-packs.spec.ts

- **GIVEN** a signed-in user who is not a Nextcloud admin
- **WHEN** they request `GET /api/settings/cmdb-import/mapping`
- **THEN** Nextcloud SHALL answer 403

### Requirement: The import SHALL run the mapping packs stored in OpenRegister (REQ-CMDB-021)

For the module, manufacturer, usage and business-owner targets the import SHALL use the pack stored in OpenRegister's migration-pack store under the shipped pack's slug (`stackiq-topdesk-module`, `stackiq-topdesk-manufacturer`, `stackiq-topdesk-usage`, `stackiq-topdesk-business-owner`), without the `x-stackiq` marker (REQ-CMDB-022). When the store is available and such a pack is missing, the import SHALL first seed it from the shipped file. The municipality pack maps the import options, not a sheet; it SHALL always come from its shipped file. An instance SHALL have one mapping, used for every municipality it imports.

Every pack, stored or shipped, SHALL pass OpenRegister's `PackDefinitionValidator` and the import's own rules, or the import SHALL stop with 503 `MAPPING_UNAVAILABLE` before any row is read, naming the pack (its file, or its OpenRegister slug and row id) and every rule it breaks; it SHALL NOT fall back to the shipped file. The rules are:

- the module pack SHALL map `name`, and SHALL map the profile's key column (`APPID`) to `externalNumber`, both with `required: true`; the manufacturer, municipality and business-owner packs SHALL map `name` with `required: true`;
- a pack SHALL map, and set as a default, only properties of its target schema in the register stackiq ships, fragments included (module; organisation for manufacturer and municipality; usage); every such property is allowed unless a rule below refuses it, so no list of fields is kept in code; the business-owner pack, which writes into no schema, only `name`, `role`, `email` and `employeeNumber` (since cmdb-import-owner-identity);
- no pack SHALL map or default `@self`, `id`, `externalKey`, `provider`, `consumer`, `module`, `businessOwner`, a field the profile lists as never written, a relation or a file (a property whose definition or items carry a `$ref`, an `inversedBy`, a `writeBack`, `format: uuid`, `type: file` or a related object), a property the register hides from forms (`hideOnForm: true`, in the base register or a fragment) or calculates (an `x-openregister-calculations` entry), which other subsystems own (the service desk exchange's `serviceDeskSystem`, `serviceDeskRecordId`, `serviceDeskUrl` and `serviceDeskSyncedAt`, the calculated `suggestedTimeClassification`), a usage's `installedVersion`, `publicationDate`, `depublicationDate`, `registeredBy`, `registrationStatus`, `mergedInto`, `contactsUid`, `pki`, `xml`, an organisation's `status` or a module's `type`;
- the manufacturer and municipality packs SHALL NOT map `type` and SHALL keep the defaults as shipped: `type` `Supplier` and `Municipality`, `status` `Active`, and the manufacturer's `registeredBy` `Supplier`.

OpenRegister's store SHALL count as available only when its pack writes require a CSRF token and lock a built-in pack's slug (the class `OCA\OpenRegister\Exception\BuiltinPackSlugLockedException` exists), and none of the pack controller's write methods (create, update, destroy, import, preview) is opened to non-admins or exempted from the CSRF check (`#[NoAdminRequired]`, `#[PublicPage]`, `#[AuthorizedAdminSetting]` or `#[NoCSRFRequired]`). When OpenRegister's store is not available and no pack was ever stored there, the import SHALL use the shipped files and SHALL add one warning to the report saying so. Once the packs were stored there, a store that is not available SHALL stop the import with 503 `MAPPING_UNAVAILABLE` naming the stored packs. A pack whose stored row now carries another slug SHALL stop the import with 503 naming the row and both slugs; a pack whose row was deleted SHALL be seeded again. The import's 503 message SHALL name the OpenRegister pack and its id when one is at fault.

#### Scenario: An edit in OpenRegister is what the import runs
@e2e tests/e2e/spec-coverage/cmdb-import-packs.spec.ts

- **GIVEN** the usage pack in OpenRegister maps "In productie" to `Planned`
- **WHEN** a row with "Applicatie Status" `In productie` is imported
- **THEN** the usage SHALL have `status` `Planned`
- **AND** the report SHALL carry no warning about the mapping

#### Scenario: A stored pack that writes a field the import manages is refused
@e2e tests/e2e/spec-coverage/cmdb-import-packs.spec.ts

- **GIVEN** the usage pack in OpenRegister maps "Applicatie Status" to `provider`
- **WHEN** an import starts
- **THEN** the import SHALL answer 503 `MAPPING_UNAVAILABLE` before any row is read, with `details.pack` `stackiq-topdesk-usage` and `details.packId` its row id, and SHALL write nothing
- **AND** the mapping endpoint's reason SHALL name `stackiq-topdesk-usage`, its row id and `"provider" is set by the import and cannot be mapped`

#### Scenario: A stored module pack without the required name mapping is refused
@e2e tests/e2e/spec-coverage/cmdb-import-packs.spec.ts

- **GIVEN** the module pack in OpenRegister maps "Applicatie Naam" to `name` without `required: true`
- **WHEN** an import starts
- **THEN** the import SHALL answer 503 `MAPPING_UNAVAILABLE` with `details.pack` `stackiq-topdesk-module`
- **AND** the mapping endpoint's reason SHALL name the pack and `"name" must be mapped as required`

#### Scenario: A deleted pack is seeded again
@e2e tests/e2e/spec-coverage/cmdb-import-packs.spec.ts

- **GIVEN** an administrator deleted the business-owner pack in OpenRegister
- **WHEN** a Nextcloud admin requests the mapping
- **THEN** the business-owner pack SHALL have `source` `openregister`, a new `packId` and `edited` `false`
- **AND** OpenRegister SHALL hold `stackiq-topdesk-business-owner` again as a built-in pack

### Requirement: Stackiq SHALL seed its mapping packs into OpenRegister and keep unedited ones current (REQ-CMDB-022)

On install and on every upgrade, after its register is initialised, stackiq SHALL create each of the four sheet packs that is missing from OpenRegister's migration-pack store as a built-in pack, from the shipped file, never through OpenRegister's import (which overwrites). Each stored definition SHALL carry `x-stackiq` with `shippedVersion` and `shippedHash`: the version of the shipped pack and the sha256 of its canonical JSON (every object's keys sorted, recursively; list order kept). A stored pack whose definition without `x-stackiq` still hashes to its `shippedHash` is unedited: when the shipped pack of the release differs, stackiq SHALL replace it with the shipped pack and a new marker. An edited pack, or one without marker, SHALL NOT be changed; for an edited pack whose marker differs from the shipped pack, the upgrade SHALL warn that the shipped version was not applied, and the mapping endpoint SHALL answer `newerShipped` `true`. Stackiq SHALL record the row id of every pack it stored or found in its app config. Running the step again on an unchanged store SHALL write nothing. Seeding SHALL never throw: without OpenRegister's store, or when the store fails, it SHALL report and leave the instance as it was.

#### Scenario: The four sheet packs are stored in OpenRegister
@e2e tests/e2e/spec-coverage/cmdb-import-packs.spec.ts

- **GIVEN** stackiq is installed next to an OpenRegister with the hardened migration-pack store
- **WHEN** a Nextcloud admin lists OpenRegister's migration packs
- **THEN** the store SHALL hold `stackiq-topdesk-module`, `stackiq-topdesk-manufacturer`, `stackiq-topdesk-usage` and `stackiq-topdesk-business-owner` as built-in packs with the `x-stackiq` marker
- **AND** no municipality pack SHALL be stored

### Requirement: An application missing from the CMDB sheets SHALL be archived when the archive sheet lists it and soft-deleted when no sheet does (REQ-CMDB-015)


With `missingRecords` `archive`, after every row of an import that was not cancelled and did not fail, the import SHALL reconcile, under the register lock it already holds, every `usage` whose `consumer` is the imported municipality together with the `module` it points at, including archived and soft-deleted ones, and only those whose module carries this municipality's import key (`topdesk:<municipality uuid>:<APPID>`). It SHALL read the APPID column of the sheet "Gearchiveerde Applicaties" when the workbook has it, under the same size and row bounds as the CMDB sheets and without reading any other column of it. For an application whose APPID is on neither CMDB sheet: when the archive sheet lists the APPID, the import SHALL archive the usage and then the module through OpenRegister's archive state with a reason that names the import, restoring a soft-deleted one from the trash first; when no sheet lists it, the import SHALL soft-delete the usage and then the module through OpenRegister's trash. When the workbook has no archive sheet, or the sheet has no APPID column, or a row of the sheet holds an APPID formula without a cached value (read as empty, as REQ-CMDB-002 has it for the CMDB sheets, and listed by the reader in `archive.uncachedRows`), the import SHALL archive and SHALL NOT soft-delete, and SHALL add a warning to the report; for an uncached row the warning SHALL name the sheet and the row numbers. The same holds when a row of a CMDB sheet holds an APPID formula without a cached value (the row is skipped as empty, so its application may look absent): the import SHALL archive and SHALL NOT soft-delete, and the warning SHALL name that CMDB sheet and the rows. The same holds when the workbook lacks one of the profile's CMDB sheets while it has another (the reader lists the absent ones in `absentSheets`; a workbook with none of them is refused with `NO_SOURCE_SHEET`): the import SHALL archive and SHALL NOT soft-delete, and the warning SHALL name the missing sheet. When a municipality has more than one module or usage under the same import key (a module deleted by hand next to the one a later import created), the import SHALL reconcile as the application the one it would match, a working one before an archived one and an archived one before one in the trash, and SHALL bring every other usage of that key, and every other module of it that is not in the trash, to the same state, so no stray usage stays visible; it SHALL leave what is in the trash as it is, so a stale duplicate is never restored into the archive. An application that is already in the state the export asks for SHALL be left alone and not reported. The import SHALL NOT touch contact persons, organisations, modules that carry another municipality's import key or no import key, or usages of another organisation. Each application SHALL be reconciled in its own error boundary: a failure SHALL be a `failed` report row naming the step and the exception class, and the other applications SHALL still be reconciled. The reconciliation SHALL report its progress as the phase `reconciling` of the import's operation. A cancel SHALL also be honoured after the last row and before each application of the reconciliation: the import SHALL stop there, SHALL keep what it archived or deleted so far, and SHALL report the run as cancelled. The report SHALL count `archived` and `deleted` in its summary and SHALL list each as a row with the APPID, the application name and both uuids, never person data. When OpenRegister's archive handler or object mapper is not available, an import with `missingRecords` `archive` SHALL be refused with 503 `ARCHIVE_UNAVAILABLE` before the file is read.

#### Scenario: An application that moved to the archive sheet is archived
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts

- **GIVEN** the modules with APPID `1234` and `2` were imported for "Gemeente Voorbeeldstad" with their usages
- **WHEN** an export is imported in which `1234` is only on "Gearchiveerde Applicaties" and `2` is on no sheet
- **THEN** the module and the usage of `1234` SHALL carry OpenRegister's archive state and the report row SHALL be `archived`
- **AND** the module and the usage of `2` SHALL be in OpenRegister's trash and the report row SHALL be `deleted`
- **AND** the Applications page SHALL list `1234` under the quick filter "Archived" and neither under "All"
- **AND** the owner contact person SHALL be unchanged

#### Scenario: Without the archive sheet a missing application is archived, never deleted
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testWithoutTheArchiveSheetMissingApplicationsAreArchivedNotDeleted imports a workbook without the sheet and asserts the archive state, no delete, and the warning naming the sheet.

- **GIVEN** the module with APPID `7` and its usage were imported
- **WHEN** a workbook without "Gearchiveerde Applicaties" that no longer lists `7` is imported
- **THEN** the module and the usage of `7` SHALL be archived and SHALL NOT be deleted
- **AND** the report SHALL carry a warning that the sheet "Gearchiveerde Applicaties" was not found

#### Scenario: A stale duplicate under the same import key is left in the trash
@e2e exclude Data condition from earlier imports; tests/Unit/Service/CmdbExportImportServiceTest.php testAStaleDuplicateIsNeverRestoredByTheReconciliation stores a working and a trashed module and usage for APPID `7`, lists `7` on the archive sheet, and asserts the working pair is archived, no `restore` happens and the trashed pair stays deleted; testEveryOtherUsageOfAKeyFollowsTheApplication asserts the stray and second usages follow.

- **GIVEN** a working module with APPID `7` and its usage, and a module with the same import key in the trash with its own usage
- **WHEN** an export without `7` on the CMDB sheets, with `7` on "Gearchiveerde Applicaties", is imported with `archive`
- **THEN** the working module and usage SHALL be archived
- **AND** the module and the usage in the trash SHALL stay there, and nothing SHALL be restored
- **AND** a working usage that points at the module in the trash, or a second usage of the working module, SHALL be archived as well

#### Scenario: An archive row whose APPID has no cached value never turns an archive into a deletion
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testAnUncachedArchiveRowArchivesInsteadOfDeleting asserts the archive state, no delete, and the warning naming the sheet and the row; tests/Unit/Service/Cmdb/CmdbWorkbookReaderTest.php testAnUncachedArchiveKeyIsListedNotDropped asserts the reader lists the row.

- **GIVEN** the module with APPID `7` and its usage were imported, and the workbook's archive sheet lists `7` in a formula that carries no cached value
- **WHEN** the workbook is imported with `archive` and `7` is on no CMDB sheet
- **THEN** the module and the usage of `7` SHALL be archived and SHALL NOT be deleted
- **AND** the report SHALL carry a warning naming the sheet "Gearchiveerde Applicaties" and the row

#### Scenario: A CMDB row whose APPID has no cached value never turns an archive into a deletion
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testAnUncachedCmdbRowArchivesInsteadOfDeleting asserts the archive state, no delete, and the warning naming the CMDB sheet and the row.

- **GIVEN** the module with APPID `8` and its usage were imported, `8` is on no readable row, and a row of a CMDB sheet holds its APPID in a formula that carries no cached value
- **WHEN** the workbook is imported with `archive` and a readable archive sheet that does not list `8`
- **THEN** the module and the usage of `8` SHALL be archived and SHALL NOT be deleted
- **AND** the report SHALL carry a warning naming the CMDB sheet and the row

#### Scenario: A workbook that lacks one of the CMDB sheets never turns an archive into a deletion
@e2e exclude Covered by the service and reader tests; tests/Unit/Service/CmdbExportImportServiceTest.php testAMissingSourceSheetArchivesInsteadOfDeleting asserts the archive state, no delete, and the warning naming the missing sheet; tests/Unit/Service/Cmdb/CmdbWorkbookReaderTest.php testAWorkbookWithSomeSourceSheetsNamesTheAbsentOnes asserts the reader lists the absent sheet.

- **GIVEN** the module with APPID `8` and its usage were imported from the sheet "Beheerde Applicaties CMDB"
- **WHEN** a workbook with "Onbeh Applicaties CMDB" and a readable archive sheet, but without "Beheerde Applicaties CMDB", is imported with `archive`
- **THEN** the module and the usage of `8` SHALL be archived and SHALL NOT be deleted
- **AND** the report SHALL carry a warning naming "Beheerde Applicaties CMDB"

#### Scenario: Keeping missing records, a cancelled import and another municipality leave everything as it is
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testRecordsMissingFromTheExportStayWhenKept, testACancelledImportDoesNotReconcile and testAnotherMunicipalitysUsagesAreNeverReconciled assert no archive, no delete and no reconciliation row.

- **GIVEN** the modules with APPID `1` and `7` and their usages for "Gemeente Voorbeeldstad", and a usage of `7` for "Gemeente Anders"
- **WHEN** an export with only `1` is imported with `missingRecords` `keep`, or with `archive` but cancelled after row 1
- **THEN** no module or usage SHALL be archived or deleted
- **AND** when it is imported with `archive` and completes, only the usage of "Gemeente Voorbeeldstad" for `7` and the module SHALL be archived; the usage of "Gemeente Anders" SHALL be untouched

#### Scenario: A cancel after the last row or during the reconciliation stops it
@e2e exclude Timing-dependent; tests/Unit/Service/CmdbExportImportServiceTest.php testACancelDuringTheLastRowArchivesNothing and testACancelDuringTheReconciliationStopsBeforeTheNextApplication request the cancel at those two moments and assert the transitions and the cancelled report.

- **GIVEN** the modules with APPID `1`, `7` and `8` and their usages for "Gemeente Voorbeeldstad"
- **WHEN** an export with only `1`, and `7` and `8` on the archive sheet, is imported with `archive` and a cancel arrives while row `1` is processed
- **THEN** no module or usage SHALL be archived or deleted, and the report SHALL be cancelled
- **AND** when the cancel arrives instead while `7` is archived, `7` SHALL stay archived, `8` SHALL be left as it is, and the report SHALL be cancelled

#### Scenario: One application that cannot be archived does not stop the others
@e2e exclude Fault injection; tests/Unit/Service/CmdbExportImportServiceTest.php testAFailingArchiveIsAFailedRowAndTheOthersAreReconciled makes the archive of one application throw and asserts a failed row naming the step, the other application archived, and the log line without a name.

- **GIVEN** the modules with APPID `7` and `8` left the export and are on the archive sheet
- **WHEN** archiving `7` throws
- **THEN** the report SHALL list `7` as `failed` with the step `archive` and the exception class
- **AND** `8` SHALL be archived

#### Scenario: Without the archive services an archiving import is refused before reading
@e2e exclude Environment condition; tests/Unit/Service/CmdbExportImportServiceTest.php testMissingArchiveServicesRefuseAnArchivingImport asserts 503 ARCHIVE_UNAVAILABLE with no read and no save, and that keep still imports; tests/Unit/Controller/CmdbImportControllerTest.php asserts the status and the translated message.

- **GIVEN** an OpenRegister without `ArchiveHandler`
- **WHEN** an export is imported with `missingRecords` `archive`
- **THEN** the endpoint SHALL answer 503 with error `ARCHIVE_UNAVAILABLE` and nothing SHALL be read or written
- **AND** the same export with `keep` SHALL be imported

### Requirement: An application that returns to the export SHALL be unarchived or restored, never duplicated (REQ-CMDB-016)


The import SHALL match a module by its import key, and a usage by consumer and module, among archived and soft-deleted objects as well as working ones. Before it updates a matched module or usage that is archived, it SHALL unarchive it through OpenRegister's archive state; before it updates one that is soft-deleted, it SHALL restore it from the trash. It SHALL then update the row as REQ-CMDB-006 and REQ-CMDB-009 describe, and SHALL NOT create a second module or usage. The row's outcome SHALL be `restored` when a module or usage was restored, else `unarchived` when one was unarchived, else the usual outcome; the summary SHALL count both. With `updateExisting` false the row SHALL be skipped as `exists` and nothing SHALL be revived. When more than one module or usage matches, the import SHALL take a working one before an archived one, and an archived one before one in the trash, so a module deleted by hand next to the one a later import created SHALL NOT be restored. Organisations and contact persons SHALL keep matching among working objects only.

#### Scenario: An archived application returns to the export
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts

- **GIVEN** the module and the usage of APPID `1234` are archived and those of APPID `2` are in the trash
- **WHEN** an export that lists both on the CMDB sheets is imported
- **THEN** the report SHALL show `1234` as `unarchived` and `2` as `restored`
- **AND** there SHALL still be one module and one usage for each
- **AND** both SHALL be listed again without a lens

#### Scenario: A returning application is not revived when existing records are not updated
@e2e exclude Covered by the service test; tests/Unit/Service/CmdbExportImportServiceTest.php testUpdateExistingFalseLeavesAnArchivedMatchArchived asserts the row is skipped as `exists`, the archive state stays and no object is created.

- **GIVEN** the module and the usage of APPID `7` are archived
- **WHEN** a row with APPID `7` is imported with `updateExisting` false
- **THEN** the row SHALL be skipped with reason `exists`
- **AND** both SHALL stay archived, and no module or usage SHALL be created

#### Scenario: A working match wins over a deleted one with the same import key
@e2e exclude Data condition from earlier imports; tests/Unit/Service/CmdbExportImportServiceTest.php testAWorkingMatchWinsOverADeletedOneWithTheSameKey stores a deleted module and usage ahead of the working ones and asserts the working ones are updated and nothing is restored.

- **GIVEN** a module with APPID `7` in the trash and a working module with the same import key, each with a usage of "Gemeente Voorbeeldstad"
- **WHEN** a row with APPID `7` is imported
- **THEN** the working module and its usage SHALL be updated
- **AND** the module and the usage in the trash SHALL stay there, and nothing SHALL be restored

### Requirement: Archived applications and usages SHALL be listable in stackiq and SHALL stay out of OpenCatalogi and Portaliq by default (REQ-CMDB-017)


The `module` and `usage` schemas SHALL declare `x-openregister-archive` with `enabled` true through the register fragment `topdesk-cmdb-import.json`, as `module` 0.3.9 and `usage` 1.5.7, so OpenRegister offers the archive state on both. Stackiq's Applications and Applications in use pages SHALL offer a quick filter "Archived" that lists the archive alone (`_archived=true`). No change SHALL be made to OpenCatalogi or Portaliq: both list through OpenRegister's default lens, so an archived or deleted application is not in OpenCatalogi's search results or in Portaliq's "Software we use", and an OpenCatalogi caller finds archived applications with `_archived=true` on the existing routes.

#### Scenario: The merged register offers the archive state on both schemas
@e2e exclude Configuration; tests/Unit/Settings/TopdeskCmdbFragmentTest.php testTheMergedSchemasOfferTheArchiveState asserts the versions and the annotation after merging every fragment.

- **GIVEN** every register fragment merged in filename order
- **THEN** `module` SHALL be version 0.3.9 and `usage` 1.5.7
- **AND** both SHALL declare `configuration.x-openregister-archive.enabled` true, and the usage lifecycle of 1.5.6 SHALL still be declared

#### Scenario: The Applications page lists the archive on request
@e2e tests/e2e/spec-coverage/cmdb-import.spec.ts

- **GIVEN** the module of APPID `1234` is archived
- **WHEN** an admin opens the Applications page
- **THEN** the module SHALL NOT be listed
- **AND** under the quick filter "Archived" it SHALL be listed

## Non-Functional Requirements

- **Performance:** an export of 1,100 rows SHALL import on the local rig without exceeding PHP's default memory limit, by loading only the source sheets in read-data-only mode. A re-import of an unchanged export SHALL make no `saveObject()` call for unchanged modules and usages. Lookups of organisations, modules and contact persons SHALL be cached per import run, so each distinct vendor, APPID and contact is looked up at most once.
- **Security:** an uploaded third-party file is input: xlsx only, bounded size and row count, no formula evaluation (cached values only), no external links, header-name resolution, per-row isolation, routes for Nextcloud admins only, not for delegated groups, with CSRF (REQ-CMDB-001 to 003, 011). No cell value is ever rendered as HTML.
- **Privacy:** only the owner columns named in REQ-CMDB-010 are read into stackiq, and the objects holding them are never publicly readable. The report and the logs contain no person data. Test fixtures are anonymised and carry no document metadata naming real people.
- **Accessibility:** Target WCAG 2.2 AA. The section uses Nextcloud and `@conduction/nextcloud-vue` components: labelled file input and municipality select (SC 1.3.1, 3.3.2; gates `form-label-association`, `nc-input-labels`), a labelled Cancel button (SC 4.1.2; gate `button-name`), a progress bar and summary announced through a polite live region (SC 4.1.3; `axe`), and a report table with header cells (SC 1.3.1; gate `table-headers`). New in 2.2: 2.4.11 Focus Not Obscured applies (the report must not hide focus behind sticky headers); 2.5.7 Dragging Movements does not apply (the file input works without drag and drop); 2.5.8 Target Size applies to the buttons (Nextcloud defaults); 3.2.6 Consistent Help does not apply (no help mechanism added); 3.3.7 Redundant Entry applies (the chosen municipality stays selected after an import); 3.3.8 Accessible Authentication does not apply (no authentication step).
- **Internationalization:** Dutch and English MUST be supported (ADR-005) for the section, the error messages and the report reasons.

## Acceptance Criteria

- [ ] A Nextcloud admin imports the anonymised TOPdesk export for a chosen municipality, and the report lists both data rows as created.
- [ ] Importing the same export again creates no object, and reports both rows as unchanged.
- [ ] A changed "Applicatie Naam" in a newer export updates the same module (matched on APPID); `publicationDate` and fields the export does not map stay as they were.
- [ ] With "Publish the applications this import creates" off, the created modules have no `publicationDate` and the summary counts them as unpublished.
- [ ] Rows with the same "Vendor" share one supplier organisation.
- [ ] Every imported module has one usage whose consumer is the municipality.
- [ ] A missing "APPID" or "Applicatie Naam" column stops the import with 422 naming the column and sheet; a non-xlsx or oversized file is rejected before reading.
- [ ] One failing row is reported as failed while the other rows are imported.
- [ ] The imported owner is not readable without signing in.
- [ ] Imported modules are found by OpenCatalogi's search, and appear in Portaliq's "Software we use" for the municipality's account, once both apps are configured as the docs describe.

## Notes

- Mapping decisions per column, including the columns that are not mapped because the target schema has no field, are listed in the change's [design.md](../../changes/archive/2026-10-05-cmdb-export-import/design.md).
- Connections, suites, hosting parties ("Hostingpartij"), "Leverancier", the archive sheet "Gearchiveerde Applicaties" and `missingRecords: mark|remove` are follow-ups (the change's [proposal](../../changes/archive/2026-10-05-cmdb-export-import/proposal.md#out-of-scope), Out of Scope).
- Related: stackiq#373 (live TOPdesk connector), stackiq#1127 (record reconciliation), stackiq#1134 (ITSM exchange, the opposite direction), sbom-import and archimate-import (the upload patterns this follows).
