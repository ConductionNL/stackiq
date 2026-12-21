## ADDED Requirements

### Requirement: A client opens one environment on its own page

The client contribution SHALL declare a list page for every client collection, with the
collection's id and label, so every route the portal synthesised before keeps resolving,
and a record page `environment` that is not in the menu, reads one row of
`clientEnvironments`, and uses its `host` as the page heading. The environment list SHALL
NOT carry an inline detail block, so a chosen row opens on the record page.

#### Scenario: The environment list keeps its route

- **GIVEN** a signed-in client of organisation `org-1`
- **WHEN** the portal reads stackiq's contribution
- **THEN** it holds a page `clientEnvironments` with the label "My environments"
- **AND** a page for every other client collection, each with its table and detail block

#### Scenario: An environment opens on its own page

- **GIVEN** the client's environment list
- **WHEN** the client chooses the environment `zuiddrecht.commonground.nu`
- **THEN** the portal opens the page `environment` for that row
- **AND** its heading reads `zuiddrecht.commonground.nu`
