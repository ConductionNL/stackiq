## ADDED Requirements

### Requirement: An installed app carries its application's icon and colour

An app on a client environment SHALL carry the icon and colour of the catalogue application it links to, so a portal can draw it.

#### Scenario: An app in the client's environments has an icon

- GIVEN an application in the catalogue with an icon and a colour
- WHEN the environment's apps are linked to the catalogue
- THEN the app row carries that icon and colour, and the `clientEnvironments` collection returns them

#### Scenario: An app without an icon

- GIVEN an application with no icon
- WHEN the environment's apps are linked to the catalogue
- THEN the app row carries no icon field, and the portal falls back to its letter mark
