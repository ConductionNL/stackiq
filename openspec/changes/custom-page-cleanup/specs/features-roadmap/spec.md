## MODIFIED Requirements

### Requirement: The Store page lists the extensions from the store (REQ-FRM-002)

The Store page, a declarative store page at /store, SHALL list the store items for stackiq (configuration sets and flows) with name, publisher, what it does and status (installed or install). An administrator SHALL be able to install an item from the page; other users SHALL see the list without the install action. The footer Store entry SHALL open this page. Features and roadmap has no tabs.

#### Scenario: The footer Store entry
- GIVEN the footer menu
- WHEN a user chooses Store
- THEN the Store page opens
