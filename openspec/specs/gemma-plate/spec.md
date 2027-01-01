# gemma-plate Specification

## Purpose

The GEMMA plate page: one GEMMA view with the organisation's applications per reference component, what comparable organisations use, and GEMMA definitions in place. Covers rows arch-gemma-views, mkt-compare-peers and arch-definitions. Synced from the change gemma-plate-views-peers-and-definitions.

## Requirements

### Requirement: The plate draws the GEMMA view the user picks (REQ-GPL-001)


The GEMMA plate page SHALL offer a picker of the imported GEMMA views of the application architecture, showing the GEMMA release. For the chosen view it SHALL draw the view's reference components in the view's groups (for example Front-office, Mid-office, Back-office en basisregistraties), each with the organisation's applications for it, read through `GET /api/views/{viewId}` with `include_gebruik`. The chosen view SHALL be kept in the URL.

#### Scenario: A user switches plate
<!-- @e2e exclude covered by tests/vitest/gemmaPlateViews.spec.js 'keeps a picked view in the URL and draws the whole model when the pick is cleared' and 'opens the view the URL names and draws its groups with the coverage states' (vitest) — picking a view fetches it with include_gebruik, draws its groups and components with the organisation's applications, and writes ?view= to the URL -->
- GIVEN two imported GEMMA views
- WHEN the user picks "GEMMA Applicatiearchitectuur, gemeentebreed"
- THEN the plate shows that view's groups and reference components with the organisation's applications, and the URL names the view

#### Scenario: No GEMMA model
<!-- @e2e exclude covered by tests/vitest/gemmaPlateViews.spec.js 'says the GEMMA model is needed when no view is imported' (vitest) — the picker has no options and the page says to import the GEMMA model -->
- GIVEN no GEMMA views are imported
- WHEN the user opens the plate
- THEN the page says the GEMMA model is needed and the picker is empty

### Requirement: The plate shows what comparable organisations use (REQ-GPL-002)


The plate SHALL offer a layer "What comparable organisations use" and a table with, per reference component, the organisation's own applications and the applications comparable organisations use with their counts. Comparable SHALL mean the same organisation type and the same inhabitants band; without an inhabitants value, the same type. The counts SHALL be computed server side over all usages, SHALL never name another organisation, and a count below 3 SHALL be shown as "fewer than 3".

#### Scenario: A municipality compares its case handling
@e2e tests/e2e/spec-coverage/gemma-plate-peers.spec.ts
- GIVEN Zuiddrecht (45,000 inhabitants) uses Mozard for the Zaakafhandelcomponent, and 21 municipalities between 30,000 and 60,000 inhabitants use OpenZaak-UI for it
- WHEN a user of Zuiddrecht switches on the layer
- THEN the table row Zaakafhandelcomponent shows Mozard as own and "OpenZaak-UI 21" under comparable organisations

#### Scenario: A gap that peers fill
@e2e tests/e2e/spec-coverage/gemma-plate-peers.spec.ts
- GIVEN Zuiddrecht has no application for the Kennisbankcomponent and 12 comparable municipalities use Djuma Kennisbank
- WHEN the user selects the Kennisbankcomponent on the plate
- THEN the side panel says it is not covered and lists "Djuma Kennisbank (12)"

#### Scenario: A rare choice stays anonymous
@e2e tests/e2e/spec-coverage/gemma-plate-peers.spec.ts
- GIVEN only one comparable municipality uses a given application for a component
- WHEN the table renders
- THEN that application shows "fewer than 3" and no organisation is named

### Requirement: GEMMA terms show their definition where they appear (REQ-GPL-003)


Where a GEMMA reference component or standard is named as a choice, its GEMMA definition (`element.documentation`) SHALL be readable in place: in the side panel of the plate for the selected component, in the reference component facet of the Applications and Services pages (name, "from GEMMA", the definition and a link "More in GEMMA Online" to `element.gemmaUrl`), and on a standard's page.

#### Scenario: A user reads a definition in the facet
<!-- @e2e exclude covered by tests/vitest/gemmaDefinitionPopover.spec.js 'gives each value an information button with its definition' and 'shows the name from GEMMA, the definition and the GEMMA Online link' (vitest) -->
- GIVEN the Applications page with the reference component facet open
- WHEN the user opens the information button next to "Zaaksysteem"
- THEN a popover shows "Zaaksysteem, from GEMMA", its definition and a link to GEMMA Online

#### Scenario: A component without a definition
<!-- @e2e exclude covered by tests/vitest/gemmaDefinitionPopover.spec.js 'shows only the name and the link for a component without documentation' (vitest) -->
- GIVEN a reference component with no documentation
- WHEN its popover opens
- THEN it shows the name and the GEMMA Online link only
