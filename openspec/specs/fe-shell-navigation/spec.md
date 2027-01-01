---
status: done
---

# fe-shell-navigation Specification

## Purpose
Provides the catalog's frontend shell: the dashboard overview, the directory and search sidebars, the pagination control, and reusable presentational components such as collapsible sections and the published-status icon. The dashboard displays overview counts, recent items and widgets and routes the user into object and organisation detail, while the sidebars browse and filter the active object list.
## Requirements
### Requirement: Dashboard view (REQ-FE-401)

The dashboard SHALL load and display the catalog's overview data (counts, recent items, widgets) and allow the user to navigate into detail views.

`Dashboard.vue` fetches dashboard data from the store, formats it for display, and routes the user into object/organisation detail.

#### Scenario: Open the dashboard
@e2e tests/e2e/spec-coverage/fe-shell-dashboard-and-org-card.spec.ts
- WHEN the dashboard loads
- THEN it MUST display the overview data and navigation entries

### Requirement: Directory & search sidebars (REQ-FE-402)

The directory and search sidebars SHALL let the user browse/filter the catalog and apply search criteria that update the active object list.

`DirectorySideBar.vue` renders the directory tree/filters and applies selection; `SearchSideBar.vue` collects search criteria and dispatches the search to update results.


#### Scenario: Apply a directory filter
<!-- @e2e exclude covered by tests/vitest/searchSideBar.spec.js::'runs one search 500 ms after the last of a burst of changes' and ::'watches the metadata and catalogi filters deeply' (a changed search criterion requests the results once, after the burst) and tests/vitest/directorySideBar.spec.js::'copies on a switch turned on and deletes on one turned off' (a directory entry switched on or off copies or removes its source) (vitest) - both sidebars are Vue components whose watchers and methods are driven directly; the tests go red when the debounce, the deep watch or the copy and delete dispatch changes -->
- WHEN the user selects a directory entry or applies a search
- THEN the sidebar MUST update the active object list accordingly

### Requirement: Pagination control (REQ-FE-403)

The pagination control SHALL expose page navigation and emit page-change events that update the displayed result set.

`PaginationComponent.vue` computes page state and emits navigation events to the parent.


#### Scenario: Change page

<!-- @e2e exclude covered by tests/vitest/paginationComponent.spec.js::'emits the page each navigation button asks for' (vitest) — the test mounts the control, clicks First, Previous, Next, Last and a page number and asserts each emitted page-changed -->

- WHEN the user navigates to another page
- THEN the control MUST emit the page change so the parent reloads that page

### Requirement: Reusable presentational components (REQ-FE-404)

The reusable section and icon components SHALL render their content/state consistently: collapsible/always-visible sections SHALL toggle and render their slot content, and the published-status icon SHALL render the correct icon and tooltip for an object's publication state.

`CollapsibleSection.vue` toggles open/closed and renders its content; `AlwaysVisibleSection.vue` renders a permanently-visible section; `PublishedIcon.vue` derives the icon/tooltip from the object's publication status.


#### Scenario: Toggle a collapsible section

<!-- @e2e exclude covered by tests/vitest/collapsibleSectionToggle.spec.js::'starts collapsed and shows its content after the toggle' and ::'hides its content again on the second toggle' (vitest) — the tests mount the section with a probe slot and assert the toggle shows and hides it -->

- WHEN the user toggles a collapsible section
- THEN it MUST show or hide its slot content

#### Scenario: Render publication status

<!-- @e2e exclude covered by tests/vitest/PublishedIcon.spec.js::'renders the published branch and its default tooltip' and ::'renders the unpublished branch and its default tooltip' (vitest) — the tests mount the icon for both states and assert the icon and tooltip -->

- WHEN the published icon renders for an object
- THEN it MUST reflect that object's publication state and tooltip

### Requirement: The dashboard shows counts of organisations, applications, services and contracts

The dashboard SHALL show four counts: organisations, applications, services and contracts.

#### Scenario: An information manager opens the dashboard

@e2e tests/e2e/spec-coverage/fe-shell-dashboard-tiles.spec.ts
- **GIVEN** a catalogue with 12 organisations, 40 applications, 8 services and 5 contracts
- **WHEN** the user opens the dashboard
- **THEN** the tiles read 12 organisations, 40 applications, 8 services and 5 contracts

### Requirement: The page carries the reader's stored preferences

For a signed-in user, the app's page SHALL carry every preference that user stored for Stackiq as the initial state `user_preferences`, shaped `{values: {<stored key>: <value>}}`, each key as `GET /api/preferences/{key}` stores it without `pref_`, with `values` always a JSON object. A key never set MUST be absent. Signed out, nothing MUST be carried, so the shell asks the preferences endpoint as before.

@e2e exclude Initial-state payload with no visible surface of its own; tests/Unit/Service/ShellStateTest.php asserts the carried values, the empty object and the signed-out case.

#### Scenario: Stored preferences travel with the page

- **GIVEN** a signed-in user with a stored saved-view menu and list columns
- **WHEN** the Stackiq page renders
- **THEN** `user_preferences.values` holds both under their stored keys
- **AND** nextcloud-vue answers those reads without `GET /api/preferences/{key}`
