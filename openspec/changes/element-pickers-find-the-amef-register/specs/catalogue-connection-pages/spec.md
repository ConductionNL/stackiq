## ADDED Requirements

### Requirement: Element pickers search the register that holds elements

Every picker that lists GEMMA elements SHALL search the register that holds them, so that its options are the elements and not a "Schema not found" error.

#### Scenario: The national provision picker lists provisions
@e2e exclude covered by tests/vitest/registerElementPickers.spec.js (vitest) — the picker is a generic related-object field; the test fails when a property that references an element leaves out the register that holds elements

- **GIVEN** a GEMMA element of type Buitengemeentelijke voorziening named Basisregistratie Personen exists
- **WHEN** an information manager opens a connection, chooses Edit and opens "Inter-municipal facility"
- **THEN** the picker lists Basisregistratie Personen

#### Scenario: The standard version picker lists standard versions
@e2e exclude covered by tests/vitest/registerElementPickers.spec.js (vitest) — the same check covers the standard version pickers of the connection, module and application interface

- **GIVEN** a GEMMA standard version StUF-ZKN 3.10 exists
- **WHEN** an information manager opens "Standard version" on the connection form
- **THEN** the picker lists StUF-ZKN 3.10
