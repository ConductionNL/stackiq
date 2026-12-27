---
status: done
---

# fe-organizations Specification

## Purpose
Provides the organisation-management frontend: creating and editing organisations, changing their lifecycle status, displaying organisation cards with contextual actions, and a dashboard widget listing organisations still in concept. Also manages an organisation's contact persons and their linked Nextcloud user accounts (add, convert to user, change password, enable/disable, update groups).
## Requirements
### Requirement: Add contact person (REQ-FE-201)

The add-contact-person modal SHALL let the user enter a new contact person for an organisation, validate the form, generate an identifier where needed, and dispatch the create action.

`AddContactpersoonModal.vue` validates the form, generates a UUID for new entries, dispatches the save and closes on success.


#### Scenario: Add a valid contact person
<!-- @e2e exclude covered by tests/vitest/objectDialogsReviewsAndContactPerson.spec.js::'saves the contact person under the organisation and closes' and tests/vitest/organisationModalsMounted.spec.js::'submitting a valid form saves the contact person linked to the organisation' (vitest) — the tests submit a valid form and assert the saveObject dispatch under the organisation, the success toast, the contactpersoon-added and close emits; mutation-checked (dropping the close after save fails it) -->
- WHEN the user submits a valid contact-person form
- THEN the modal MUST dispatch the create action and close

### Requirement: Contact persons list & user management (REQ-FE-202)

The contact-persons list SHALL display an organisation's contact persons with their linked Nextcloud-user details and SHALL allow per-person user-management actions (convert to user, change password, enable/disable, update groups).

`ContactpersonenList.vue` fetches contact persons and bulk user info from the store, renders status per person, and dispatches user-management actions with confirmation and result feedback.


#### Scenario: List contact persons with user details

<!-- @e2e exclude covered by tests/vitest/contactpersonenListMounted.spec.js::'renders a row per contact person with status, filtered groups and actions' (vitest) — the test mounts the list for an organisation and asserts a row per contact person with its linked-user status, groups and actions -->

- WHEN the list is opened for an organisation
- THEN it MUST display each contact person with their linked-user status

#### Scenario: Run a user-management action

<!-- @e2e exclude covered by tests/vitest/contactpersonenListMounted.spec.js::'disables and enables users through the store and reflects the status' (vitest) — the test clicks Disable User and Enable User and asserts the store call, the success message and the reflected status -->

- WHEN the user triggers a per-person action (e.g. enable/disable, change password)
- THEN the list MUST dispatch the action and reflect the updated state

### Requirement: Create/edit organisation (REQ-FE-203)

The organisation modal SHALL let the user create or edit an organisation, validate the form and dispatch a save to the store.

`OrganisationModal.vue` builds the organisation form, validates it, and dispatches a create/update with success/error feedback.


#### Scenario: Save an organisation
<!-- @e2e exclude covered by tests/vitest/organisationModalDom.spec.js::'after a create it hides submit, shows the message and closes when the countdown ends' (vitest) — submitting the form with a name calls `saveObject` once and shows "Organisation created successfully" -->
- WHEN the user submits a valid organisation form
- THEN the modal MUST dispatch the save and report the result

### Requirement: Organisation card display & actions (REQ-FE-204)

The organisation card SHALL display an organisation summary and SHALL expose contextual actions and, when its current view is contact persons, refresh the linked user data on view switch.

`OrganisatieCard.vue` formats the organisation summary and website URL, executes object actions, and reloads user data when switching to the contact-persons view.

#### Scenario: Display an organisation card
<!-- @e2e exclude covered by tests/vitest/organisatieCardRender.spec.js::'renders the title, badges, short description and every contact detail' and 'lists the actions, disables those whose condition fails and runs the handler' (vitest) -->
- WHEN a card renders for an organisation
- THEN it MUST show the formatted summary and available actions

### Requirement: Change organisation status (REQ-FE-205)

The change-status dialog SHALL let the user move an organisation between lifecycle statuses (e.g. concept → published), confirm the change and dispatch it.

`ChangeOrganisatieStatusDialog.vue` confirms the target status and dispatches the status change.

#### Scenario: Change organisation status

<!-- @e2e exclude covered by tests/vitest/changeOrganisatieStatus.spec.js::'activate, name only on @self' (vitest) — the golden case confirms a new status and asserts the patchObject dispatch, the success state and the dialog closing -->

- WHEN the user confirms a new status
- THEN the dialog MUST dispatch the status change and report the result

### Requirement: Concept organisations widget (REQ-FE-206)

The concept-organisations dashboard widget SHALL list organisations still in concept status and link to them.

`ConceptOrganisatiesWidget.vue` fetches concept organisations and renders them with navigation links.

#### Scenario: Show concept organisations
<!-- @e2e exclude covered by tests/vitest/cmdbOverviewAndConceptWidget.spec.js::'lists only draft organisations with their name and website or type' (vitest) — the widget lists the organisations in draft status, which is the concept status -->
- WHEN the dashboard widget loads
- THEN it MUST display the organisations currently in concept status

### Requirement: The Organisations page lists organisations with search, a type facet and a status filter

The Organisations page SHALL list organisations and SHALL let a user search them by name, narrow them by type and filter them by status.

#### Scenario: A buyer finds the suppliers

<!-- @e2e exclude covered by tests/vitest/organisationTypeRegistration.spec.js::'shows the type on the Organisations page and offers it as a facet' (vitest): the page lists the type column and the schema makes type facetable, so the library's facet filter narrows to Supplier; the narrowing itself is the library's facet filter, tested in nextcloud-vue. -->

- **GIVEN** the catalogue holds municipalities and suppliers
- **WHEN** a municipal buyer opens Organisations and picks the type Supplier
- **THEN** only suppliers remain in the list

#### Scenario: A search narrows the list

- **GIVEN** the Organisations page
- **WHEN** the user types part of a supplier's name
- **THEN** the list shows only organisations whose name matches

### Requirement: An organisation is registered with its type

The organisation form SHALL require a type: municipality, supplier, collaboration or community. The type SHALL show on the organisation's card and page.

#### Scenario: A functional administrator registers a cooperation

<!-- @e2e exclude covered by tests/vitest/organisationTypeRegistration.spec.js::'requires a type of one of four values' and 'offers the same four values in the form' (vitest): Collaboration is one of the four values the schema accepts and the form offers; the type then shows in the page's type column. -->

- **GIVEN** a functional administrator on the Organisations page
- **WHEN** they add an organisation with type Collaboration and save
- **THEN** the new organisation shows type Collaboration

#### Scenario: The type is required

- **GIVEN** the organisation form without a type
- **WHEN** the user saves
- **THEN** the save is refused with a message on the type field

### Requirement: An organisation's page lists its contact persons with their function and roles

The organisation page SHALL list the organisation's contact persons with their function and catalogue roles. Each row SHALL open the contact person's page.

#### Scenario: A beheerder sees the contacts of the organisation

- **GIVEN** an organisation with contact persons Anna, function information manager, role gebruik-beheerder, and Bram
- **WHEN** a beheerder of the organisation opens its page
- **THEN** the contact persons list shows Anna with her function and role, and Bram
- **AND** clicking Anna opens her contact person page
