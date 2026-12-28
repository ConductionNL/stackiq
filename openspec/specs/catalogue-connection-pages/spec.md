# catalogue-connection-pages Specification

## Purpose
A connection records that one application exchanges data with another, or with a national provision. Users browse connections, filter them by transport, open one, and see an application's connections on its own page. Matrix rows `stackiq:conn-list-page`, `stackiq:conn-type-filter`, `stackiq:conn-per-application` and `stackiq:conn-external-provision`.

## Requirements

### Requirement: REQ-CCP-001 A user can browse every connection they may read in one list

Stackiq SHALL offer an index page `Koppelingen` at `/koppelingen` over the `connection` schema, reached from the Applications menu entry. It SHALL list every connection the user may read under the schema's authorization, with its name, transport type, status, both applications and the national provision, and each row SHALL open the connection's detail page.

#### Scenario: A municipal information manager opens the connections list
@e2e tests/e2e/workflows/connections.spec.ts

- **GIVEN** an information manager of a municipality whose organisation registered two connections
- **WHEN** they open Applications, then Connections
- **THEN** the page `/koppelingen` lists both connections with type, status and the two applications
- **AND** clicking a row opens `/koppelingen/<id>`

#### Scenario: A connection of another municipality stays hidden
<!-- @e2e exclude covered by tests/Unit/Settings/ConnectionSchemaTest.php::testAConnectionOfAnotherOrganisationStaysHiddenWithoutAPublicationDate (phpunit) — the read rules of the schema match the user's own organisation or a set publication date, so an unpublished connection of another organisation matches none; OpenRegister enforces the rules on the list -->

- **GIVEN** a connection owned by another organisation with no publication date
- **WHEN** the information manager opens the connections list
- **THEN** that connection is not listed

### Requirement: REQ-CCP-002 A user can filter connections by transport type

The connections list SHALL let the user narrow the rows to one or more transport types (`api`, `file transfer`, `digikoppeling`, `message que`, `upload to portal`, `webservices`, `n/a`) and to one status, and SHALL show how many rows each value holds.

#### Scenario: Only API connections remain
@e2e tests/e2e/workflows/connections.spec.ts

- **GIVEN** the connections list shows one `api` and one `file transfer` connection
- **WHEN** the information manager filters the list on type `api` (the table's filter menu, or `/koppelingen?type=api`)
- **THEN** only the `api` connection remains in the list

### Requirement: REQ-CCP-003 The application page lists the connections that start and end there

The application page `ModuleDetail` SHALL show the connections in which the application is application A, and separately the connections in which it is application B. Each row SHALL open the connection's detail page, and each list SHALL link to the connections list filtered on that application.

#### Scenario: An application owner sees both directions
@e2e tests/e2e/workflows/connections.spec.ts

- **GIVEN** application X is application A in connection 1 and application B in connection 2
- **WHEN** the application owner opens the page of application X
- **THEN** "Connections from this application" lists connection 1
- **AND** "Connections to this application" lists connection 2
- **AND** clicking connection 2 opens its detail page

### Requirement: REQ-CCP-004 The connection schema offers transitions and a picker that match its data

The `connection` schema SHALL declare its lifecycle on the status values its rows hold (`in development`, `in use`, `end of support`, `withdrawn`), SHALL filter the national provision picker on the GEMMA type `Buitengemeentelijke voorziening`, and SHALL build a connection's display name from `moduleA`, `dataExchangeDirection` and `moduleB` or `nonMunicipalProvision`.

#### Scenario: A supplier releases a connection from its detail page
@e2e tests/e2e/workflows/connections.spec.ts

- **GIVEN** a connection with status `in development`
- **WHEN** a supplier with update rights opens its detail page
- **THEN** the page offers the release action
- **AND** after release the status reads `in use`

#### Scenario: The national provision picker lists GEMMA provisions
<!-- @e2e exclude covered by tests/Unit/Settings/ConnectionSchemaTest.php::testTheProvisionPickerUsesTheGemmaSpelling (phpunit) — the nonMunicipalProvision picker queries elements with gemmaType 'Buitengemeentelijke voorziening', the spelling the shipped GEMMA release uses; the picker itself is the generic related-object field -->

- **GIVEN** the GEMMA model is imported
- **WHEN** a user edits a connection and opens the national provision field
- **THEN** it offers the GEMMA elements of type Buitengemeentelijke voorziening, such as a basisregistratie

### Requirement: REQ-CCP-005 A connection records its two applications, its direction and the standard versions it uses

The connection form SHALL record application A and application B, the direction of the data exchange and the standard versions the connection uses. The connection page SHALL show all four.

#### Scenario: An information manager registers a connection
@e2e tests/e2e/workflows/connections.spec.ts

- **GIVEN** an information manager on the Connections page
- **WHEN** they add a connection from application X to application Y, direction A to B, standard version StUF-ZKN 3.10, and save
- **THEN** the connection page shows X, Y, the direction A to B and StUF-ZKN 3.10

#### Scenario: A connection lists in the direction it was given
@e2e tests/e2e/workflows/connections.spec.ts

- **GIVEN** a connection from X to Y with direction A to B
- **WHEN** the owner of X opens the page of X
- **THEN** the connection is listed under Connections from this application

### Requirement: A connection's standard is picked from the GEMMA standard versions (REQ-CLR-012)

The standard version picker on the connection form SHALL list the GEMMA standard versions from the register that holds them. The connection page SHALL show the picked standard version.

#### Scenario: An information manager records the standard a connection uses
@e2e tests/e2e/workflows/connections.spec.ts

- **GIVEN** a connection between Zaaksysteem X and Documentbeheer Y
- **WHEN** an information manager picks the standard version StUF-ZKN 3.10 and saves
- **THEN** the connection page SHALL show StUF-ZKN 3.10

### Requirement: A connection names the national provision it reaches (REQ-CLR-013)

The connection form SHALL offer the field national provision, with a picker over the GEMMA elements of type Buitengemeentelijke voorziening. The connection page SHALL show the picked provision.

#### Scenario: An information manager records a connection to the BRP
@e2e tests/e2e/workflows/connections.spec.ts

- **GIVEN** a connection from Zaaksysteem X
- **WHEN** an information manager picks the provision Basisregistratie Personen and saves
- **THEN** the connection page SHALL show Basisregistratie Personen as its national provision
