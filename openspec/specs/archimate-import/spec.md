---
status: done
---

# archimate-import Specification

## Purpose
Imports ArchiMate AMEF XML files into the catalog, parsing elements, relationships, views, and organisations and persisting them as OpenRegister objects with a result summary. Exposes a facade for import, export, round-trip fidelity testing, and operation-status reporting, plus typed query helpers for retrieving each kind of catalog object.

@e2e exclude covered by tests/Unit/Service/ArchiMateImportServiceConvertTest.php::testTheImportSavesWhatTheConversionBuilds and tests/Unit/Service/ArchiMateImportServiceEdgesTest.php (phpunit) — PHP ArchiMate import backend (XML parse, element mapping, upsert into OpenRegister), XML-processing logic with no UI surface. The import-trigger UI is covered under fe-settings-ui's settings page.

## Requirements
### Requirement: The system SHALL parse an ArchiMate AMEF file into catalog objects (REQ-001)

`importArchiMateFileFromPath(options)` and `importArchiMateFileFromPathOptimized(options)` MUST read an AMEF XML file (via `xmlToArray(xml)`) and persist the parsed elements/relationships/views/organisations as OpenRegister objects, returning an import-result summary. `getPropertyNameMapping(propDefMap)` MUST resolve property-definition ids to their human names; `getAmefConfig()` MUST return the AMEF register/schema configuration used by the import.

#### Scenario: REQ-001 case 1
@e2e exclude covered by tests/Unit/Service/ArchiMateImportServiceConvertTest.php::testTheImportSavesWhatTheConversionBuilds and tests/Unit/Service/ArchiMateServiceExportStatusTest.php::testImportsDelegate (phpunit) - an import is a service result, the first asserts what is saved and the second that the facade hands the options to the import service.
- WHEN `importArchiMateFileFromPath(options)` is called with a valid AMEF file
- THEN the parsed objects MUST be persisted and a result summary returned

#### Scenario: REQ-001 case 2
@e2e exclude covered by tests/Unit/Service/ArchiMateParsingGoldenTest.php::testAnAmefFragmentConvertsToItsArrayForm (phpunit) - the conversion has no page; the test asserts the exact array of a small AMEF element.
- WHEN `xmlToArray(xml)` is called
- THEN it MUST return the array representation of the AMEF XML

### Requirement: The system SHALL expose ArchiMate import/export, round-trip and operation status via a facade (REQ-002)

`ArchiMateService` is the facade: `exportToArchiMate(organization)` and `exportOrgArchiMate(orgUuid,options)` produce exports; `checkRoundTrip(filePath, mode)` checks whether a model survives an export and import without writing anything, in the mode `before-import` (the uploaded file alone) or `against-imported` (the file against the stored model); an unknown mode is refused; `getArchiMateStatus()` reports the current operation status. Import and export progress tracking was never built: `isImportInProgress()` and `isExportInProgress()` always return false. The typed query helpers (`getElementObjects`, `getOrganizationObjects`, `getViewObjects`, `getRelationshipObjects`, `getModelObjects`, `getPropertyObjects`, `getPropertyDefinitionObjects`) MUST return the matching catalog objects for the supplied query.

#### Scenario: REQ-002 case 1
@e2e exclude covered by tests/Unit/Service/ArchiMateServiceRoundTripTest.php (phpunit): `testBeforeImportReadsNothingStored` and `testAgainstImportedReadsTheAmefRegister` cover the two modes, `testAnEmptyRegisterMeansNotImported` the empty register and `testAnUnknownModeIsRefused` the refused mode.
- WHEN `checkRoundTrip(filePath, mode)` is called with the mode `before-import` or `against-imported`
- THEN it MUST report whether the model survived intact, reading nothing stored in the first mode and the AMEF register in the second
- AND an unknown mode MUST be refused
