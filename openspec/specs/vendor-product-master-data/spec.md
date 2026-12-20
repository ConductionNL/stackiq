# vendor-product-master-data Specification

## Purpose
TBD - created by archiving change vendor-product-master-data. Update Purpose after archive.
## Requirements
### Requirement: The vendor master advertises its canonical semantic types

The `organisatie` schema SHALL declare `configuration.jsonld.type:
https://schema.org/Organization` and `configuration.implements:
["https://schema.org/Organization", "https://openregister.app/ns#Vendor"]`, so
it advertises that it provides the canonical software-vendor role (ADR-048).
The declaration SHALL be schema metadata only — no controller or service change.

#### Scenario: Vendor objects serialize with the semantic type

<!-- @e2e exclude covered by tests/Unit/Settings/MasterDataDeclarationTest.php::testTheVendorSchemaAdvertisesItsSemanticTypeAndRole (phpunit) — the serialising is OpenRegister behaviour driven only by the schema declaration, which is all this app ships; the test asserts the jsonld type and the implemented role URIs and goes red when they change -->

- **WHEN** an `organisatie` object is serialized by OpenRegister
- **THEN** its `@type` is `https://schema.org/Organization`
- **AND** the schema advertises `https://openregister.app/ns#Vendor` among its implemented capability URIs

#### Scenario: The fleet vendor role resolves to stackiq when installed

<!-- @e2e exclude covered by tests/Unit/Settings/MasterDataDeclarationTest.php::testTheVendorSchemaAdvertisesItsSemanticTypeAndRole and ::testTheProviderReferenceNamesTheVendorRoleAndStaysLocal (phpunit) — resolving another app's role reference is OpenRegister behaviour driven only by the `implements` declaration this app ships, which the first test asserts; the second asserts stackiq's own vendor references stay a local $ref, so stackiq works standalone with no consumer of the role -->

- **WHEN** another app declares a property referencing `https://openregister.app/ns#Vendor` and stackiq is installed with `implements` advertising that role
- **THEN** the reference is resolvable to stackiq's `organisatie` objects
- **AND** stackiq continues to function standalone when no other app consumes the role

### Requirement: Product schemas advertise SoftwareApplication and vendor references name their role

The `module` and `suite` schemas SHALL declare `configuration.jsonld.type:
https://schema.org/SoftwareApplication`. The `aanbieder` property on `module`,
`dienst`, and `koppeling` SHALL declare `referenceSemanticType:
https://openregister.app/ns#Vendor` alongside its existing local `$ref` to
`organisatie`, so the reference is legible by canonical kind without changing
its standalone resolution.

#### Scenario: Product objects serialize as SoftwareApplication

<!-- @e2e exclude covered by tests/Unit/Settings/MasterDataDeclarationTest.php::testProductSchemasSerialiseAsSoftwareApplication (phpunit) — the serialising is OpenRegister behaviour driven only by the schema declaration; the test asserts the jsonld type on module and suite -->

- **WHEN** a `module` or `suite` object is serialized
- **THEN** its `@type` is `https://schema.org/SoftwareApplication`

#### Scenario: Vendor reference declares the role while resolving locally

<!-- @e2e exclude covered by tests/Unit/Settings/MasterDataDeclarationTest.php::testTheProviderReferenceNamesTheVendorRoleAndStaysLocal (phpunit) — the test asserts referenceSemanticType and the local $ref on the supplier field of module, service and connection (the spec still says aanbieder, the field is now provider) -->

- **WHEN** the `aanbieder` field of a `module`, `dienst`, or `koppeling` is inspected
- **THEN** it declares `referenceSemanticType` = the canonical vendor role
- **AND** it still resolves to a local `organisatie` object exactly as before

### Requirement: Vendor and product master data is deduplicated by OpenRegister, not app code

The `organisatie` and `module` schemas SHALL declare `x-openregister-dedup` so
OpenRegister's MDM surface detects duplicate vendors and products and offers
golden-record survivorship and reversible merge. The `organisatie` dedup rule
SHALL treat an identical `contactsUid` as the same vendor, falling back to
similarity of the resolved contact name and website; the `module` dedup rule
SHALL match on similarity of `naam`, `aanbieder`, and `website`. No app-local
dedup service, merge controller, or survivorship engine SHALL be introduced;
`FederationMerger` SHALL remain provenance-only.

#### Scenario: The same vendor from two peers becomes one duplicate candidate

<!-- @e2e exclude covered by tests/Unit/Settings/MasterDataDeclarationTest.php::testVendorsWithTheSameContactLinkMatchAsDuplicates (phpunit) — the candidate list is OpenRegister behaviour driven by the x-openregister-dedup declaration; the test asserts the exact contact-link rule that makes two mirrors one vendor -->

- **WHEN** federation imports mirrors of the same real vendor from two different peer catalogs
- **THEN** OpenRegister's duplicate-candidate surface lists them as a merge candidate
- **AND** a steward can resolve them to a single golden vendor through the OR merge surface
- **AND** no stackiq-local code performed the reconciliation

#### Scenario: Duplicate products by name and supplier are surfaced

<!-- @e2e exclude covered by tests/Unit/Settings/MasterDataDeclarationTest.php::testModulesAreDedupedOnNameAndSupplier (phpunit) — surfacing candidates is OpenRegister behaviour driven by the x-openregister-dedup declaration; the test asserts the name and supplier match rules -->

- **WHEN** two `module` records share a highly similar `naam` and the same `aanbieder`
- **THEN** OpenRegister surfaces them as duplicate product candidates

### Requirement: Vendor and product master data is quality-scored declaratively

The `organisatie` and `module` schemas SHALL declare `x-openregister-quality`
so OpenRegister materialises a `qualityScore` / `qualityStatus` on each object
from schema metadata. Vendor quality SHALL reflect completeness of the contact
link, type, and status; product quality SHALL reflect completeness of `naam`,
`aanbieder`, `licentie`, and a description. Scoring SHALL be performed by
OpenRegister, not by app code.

#### Scenario: A vendor missing its contact link scores lower

<!-- @e2e exclude covered by tests/Unit/Settings/MasterDataDeclarationTest.php::testTheVendorQualityScoreWeighsTheContactLinkMost (phpunit) — the score is materialised by OpenRegister from the x-openregister-quality declaration; the test asserts the contact link, type and status rules and that the contact link weighs most -->

- **WHEN** an `organisatie` object has no `contactsUid` and another has a complete contact link, type, and status
- **THEN** OpenRegister materialises a lower `qualityScore` on the incomplete vendor
- **AND** both scores are available to the OR MDM quality surface without app-side computation

### Requirement: A contract shows its supplier through the service it is for (REQ-CLR-014)

A contract SHALL reach its supplier through the service it is for, and the contract page SHALL show that supplier's organisation record. The supplier's page SHALL list its applications and services.

#### Scenario: A contract manager reads a contract's supplier
@e2e tests/e2e/workflows/contracts.spec.ts

- **GIVEN** a contract for the service Hosting Zaaksysteem X of supplier Leverancier B.V.
- **WHEN** a contract manager opens the contract page
- **THEN** it SHALL show Leverancier B.V. as the supplier, linking to its organisation page
