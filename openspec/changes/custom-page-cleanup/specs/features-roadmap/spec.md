## MODIFIED Requirements

### Requirement: The Store page lists the extensions from the store (REQ-FRM-002)

The Store page, a declarative store page at /store, SHALL list the store items for stackiq (configuration sets and flows) with name, publisher, what it does and status (installed or install). An administrator SHALL be able to install an item from the page; other users SHALL see the list without the install action. The footer Store entry SHALL open this page. Features and roadmap has no tabs.

#### Scenario: An administrator installs an extension
- GIVEN the store offers a stackiq flow that is not installed
- WHEN an administrator opens the Store page and chooses Install on it
- THEN the item shows as installed and the flow appears on the Flows page

#### Scenario: A user without admin rights
- GIVEN a signed-in user who is not an administrator
- WHEN they open the Store page
- THEN the items are listed and no install action is offered

#### Scenario: The footer Store entry
- GIVEN the footer menu
- WHEN a user chooses Store
- THEN the Store page opens
