## ADDED Requirements

### Requirement: Element pickers search the register that holds elements

Every picker that lists GEMMA elements SHALL search the register that holds them, so that its options are the elements and not a "Schema not found" error.

#### Scenario: The national provision picker lists provisions
@e2e tests/e2e/workflows/connection-element-pickers.spec.ts

- **GIVEN** a GEMMA element of type Buitengemeentelijke voorziening named Basisregistratie Personen exists
- **WHEN** an information manager opens a connection, chooses Edit and opens "Inter-municipal facility"
- **THEN** the picker lists Basisregistratie Personen

#### Scenario: The standard version picker lists standard versions
@e2e tests/e2e/workflows/connection-element-pickers.spec.ts

- **GIVEN** a GEMMA standard version StUF-ZKN 3.10 exists
- **WHEN** an information manager opens "Standard version" on the connection form
- **THEN** the picker lists StUF-ZKN 3.10
