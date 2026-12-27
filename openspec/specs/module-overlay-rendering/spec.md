---
status: done
---

# module-overlay-rendering Specification

## Purpose
Draws an organisation's applications inside the reference components (referentiecomponenten) of a GEMMA architecture view, on the Vue Flow canvas of the view editor. Own applications come from the component's `usage`, applications shared by a partner from its `deelnamesGebruik`; both are switched on with the "Show applications" switches. The overlay nodes are told apart from GEMMA elements and from each other without relying on colour alone, stack inside their component with a "+N more" row when they do not fit, open the usage they stand for on click, Enter or Space, and are explained by a legend. The layout is `usageOverlayNodes()` in `src/utils/usageOverlay.js`; the view is `ArchitectureViewEditor.vue`.
## Requirements
### Requirement: Module nodes MUST render as children of referentiecomponenten
Every application drawn on a view MUST be a Vue Flow node whose `parentNode` is the reference component it fills, with `extent: 'parent'`, so it moves and clips with that component and is not draggable on its own.

#### Scenario: Module node with parent reference renders inside referentiecomponent
<!-- @e2e exclude covered by tests/vitest/usageOverlay.spec.js 'nests one own and one shared node inside the component' (vitest) — every overlay node carries the component's id as `parentNode` and `extent: 'parent'` -->
- GIVEN an imported view and a reference component R1 whose enriched node carries a usage of "Topdesk"
- AND the switch "Our applications" is on
- WHEN the view renders
- THEN a node "Topdesk" MUST be drawn with `parentNode` R1's node id and `extent: 'parent'`
- AND it MUST appear inside R1's bounds

#### Scenario: Module appears in multiple referentiecomponenten
<!-- @e2e exclude covered by tests/vitest/usageOverlay.spec.js 'draws one node per component for an application on three components, with distinct ids' (vitest) - placement is a pure function of the component's size and its usages; three components each hold one node with the id `<component>::usage::<usage>`. -->
- GIVEN an application whose usage is linked to three reference components on the current view
- WHEN the view renders with "Our applications" on
- THEN there MUST be three application nodes, one inside each component
- AND each node id MUST be `<component node id>::usage::<usage id>`, so the ids differ per component

#### Scenario: Module node without valid parent reference is skipped
<!-- @e2e exclude covered by tests/vitest/usageOverlay.spec.js 'follows the switches, and draws nothing without a component id or usages' (vitest) — a component node without an id yields no application node; the view's own nodes are not built by this function -->
- GIVEN usage data for a component node without an id
- WHEN the overlay nodes are built
- THEN no application node MUST be drawn for it
- AND the other nodes of the view MUST render normally

#### Scenario: Referentiecomponent with no modules renders normally
<!-- @e2e exclude covered by tests/vitest/usageOverlay.spec.js 'follows the switches, and draws nothing without a component id or usages' (vitest) — a component with no `usage` or `deelnamesGebruik` yields no overlay node, so no row, placeholder or "+0 more" is added -->
- GIVEN a reference component with no own and no shared usage
- WHEN the view renders with both switches on
- THEN the component MUST render as in the base GEMMA view
- AND no empty row, placeholder or "+0 more" MUST be added

#### Scenario: Module node respects parent bounds
<!-- @e2e exclude covered by tests/vitest/usageOverlay.spec.js 'keeps every node inside the component and below its 32 px header' (vitest) - placement is a pure function of the component's size and its usages; the node starts 6 px in, is 12 px narrower than its component, and stays below the header and above the bottom margin. -->
- GIVEN reference component R1 of width W and height H with an application inside it
- WHEN the application node is placed
- THEN its x MUST be the inner margin (6 px) and its width W minus twice that margin
- AND it MUST lie inside R1, below R1's own label (the top 32 px stay free)

#### Scenario: View with no overlay nodes renders unchanged
<!-- @e2e exclude covered by tests/vitest/architectureViewEditorUsageOverlay.spec.js 'is shown on an imported view with both switches off and nothing extra loaded' (vitest) — with both switches off the canvas holds only the view's own node and no legend -->
- GIVEN an imported view with "Our applications" and "Shared with partners" both off
- WHEN the view renders
- THEN no application node MUST be drawn
- AND the view MUST show the same nodes as without the overlay

### Requirement: Module nodes MUST be visually distinct from GEMMA elements
Application nodes MUST look different from GEMMA elements, and a shared application MUST be told apart from an own one by more than colour: a dashed border, the badge "Shared" and an accessible name that names the partner.

#### Scenario: Module node receives distinct fill color
- GIVEN an own application node and the GEMMA reference component it sits in
- WHEN the view renders
- THEN the application node MUST carry the class `usage-node usage-node--own` and be drawn as a compact row (`view-editor__usage-node`), not as a GEMMA element card
- AND its fill and border MUST differ from the component's

#### Scenario: Module node from deelnames has different styling
<!-- @e2e exclude covered by tests/vitest/architectureViewEditorUsageOverlay.spec.js 'loads shared usage only and nests it, dashed and badged, inside its component' and 'shows both kinds with both switches on, and the legend lists both' (vitest) — the shared node carries `view-editor__usage-node--shared` and the own node does not; the dashed border itself is CSS and is not asserted -->
- GIVEN an application shared by a partner on a component
- WHEN the view renders with "Shared with partners" on
- THEN its node MUST carry the class `usage-node usage-node--shared` and draw a dashed border
- AND an own application on the same view MUST NOT

#### Scenario: Module node displays application name
- GIVEN an application node for "Topdesk"
- WHEN it renders
- THEN the text "Topdesk" MUST be visible inside the node
- AND a name longer than the node MUST be cut off with an ellipsis, with the full name in the node's title

#### Scenario: Deelnames node has visual indicator of shared ownership
<!-- @e2e exclude covered by tests/vitest/architectureViewEditorUsageOverlay.spec.js 'loads shared usage only and nests it, dashed and badged, inside its component' (vitest) — the shared node shows the badge "Shared", and the own node shows none -->
- GIVEN a shared application node whose usage names the partner "Gemeente Utrecht"
- WHEN it renders
- THEN it MUST show the badge "Shared" next to its name
- AND every shared application node on the view MUST show the same badge

#### Scenario: An application owned and shared on one component is drawn once
<!-- @e2e exclude covered by tests/vitest/usageOverlay.spec.js 'draws an application both owned and shared once, as owned' (vitest) — usageOverlayNodes builds the nodes the canvas draws; mutation-checked -->
- GIVEN a component whose `usage` and `deelnamesGebruik` both name the module "Topdesk"
- WHEN the view renders with both switches on
- THEN "Topdesk" MUST be drawn once in that component, as an own application

### Requirement: Module nodes MUST support click interaction
An application node MUST open the usage it stands for.

#### Scenario: Click on module node opens detail panel
<!-- @e2e exclude covered by tests/vitest/architectureViewEditorUsageOverlay.spec.js 'opens the usage detail page for a clicked application, and nothing for the component' (vitest) — selecting an overlay node pushes `GebruikDetail` with the usage id -->
- GIVEN a rendered application node for "Topdesk"
- WHEN the user clicks it
- THEN the app MUST navigate to that usage's detail page (route `GebruikDetail` with the usage id)

#### Scenario: Click on deelnames module node shows source organization
<!-- @e2e exclude covered by tests/vitest/architectureViewEditorUsageOverlay.spec.js 'names the partner on a shared application before the click, and the click opens its usage' (vitest): the shared node's accessible name and title read the application and its partner, and selecting it opens GebruikDetail for that usage; a click handler that skips shared nodes fails it -->
- GIVEN a rendered shared application node for "Topdesk" from "Gemeente Utrecht"
- WHEN the user clicks it
- THEN the app MUST navigate to that usage's detail page
- AND before the click the node's accessible name and title MUST already read "Topdesk, shared by Gemeente Utrecht"

#### Scenario: Click on module node does not interfere with parent click
<!-- @e2e exclude covered by tests/vitest/architectureViewEditorUsageOverlay.spec.js 'opens the usage detail page for a clicked application, and nothing for the component' (vitest) — selecting the component pushes no route, selecting its application opens that usage -->
- GIVEN an application node inside reference component R1
- WHEN the user clicks the application node
- THEN the usage of that application MUST open, not R1
- AND clicking R1 outside its application rows MUST NOT open any usage

### Requirement: Multiple modules inside one referentiecomponent MUST stack correctly
The applications of one component MUST stack in rows of 28 px from the bottom of the component, own ones first and shared ones after, without overlap; when they do not all fit, the last row MUST read "+N more".

#### Scenario: Three modules stacked vertically inside referentiecomponent
<!-- @e2e exclude covered by tests/vitest/usageOverlay.spec.js 'stacks three applications 28 px apart, the last 6 px above the bottom edge' (vitest) - placement is a pure function of the component's size and its usages; the three rows sit 28 px apart, the last 6 px above the bottom edge, each 4 px shorter than its slot so none overlaps. -->
- GIVEN reference component R1 tall enough for three rows and three applications on it
- WHEN the overlay nodes are placed
- THEN the three nodes MUST stack vertically inside R1, 28 px apart, the last one ending 6 px above R1's bottom edge
- AND no node MUST overlap another

#### Scenario: More applications than fit end in a "+N more" row
<!-- @e2e exclude covered by tests/vitest/usageOverlay.spec.js 'ends with "+N more" when the usages do not fit the component' (vitest) — with room for 3 rows the first 2 applications are drawn and the third row reads +N more for the rest; the overlay only adds nodes, the component keeps its size -->
- GIVEN reference component R1 with room for 3 rows and 10 applications
- WHEN the overlay nodes are placed
- THEN the first 2 applications MUST be drawn and the third row MUST read "+8 more"
- AND R1 MUST keep its size

#### Scenario: Single module uses available space
<!-- @e2e exclude covered by tests/vitest/usageOverlay.spec.js 'lets a single application span the width less 6 px a side on the bottom row' (vitest) - placement is a pure function of the component's size and its usages; one row spans the width less 6 px a side, 6 px above the bottom edge. -->
- GIVEN reference component R1 with exactly one application
- WHEN the node is placed
- THEN it MUST span R1's width minus the 6 px margin on each side
- AND sit on the bottom row of R1, 6 px above its bottom edge

### Requirement: Legend MUST explain module overlay styling
While applications are shown, the view MUST show a legend for the kinds that are switched on.

#### Scenario: Legend shows owned module style
<!-- @e2e exclude covered by tests/vitest/architectureViewEditorUsageOverlay.spec.js 'shows both kinds with both switches on, and the legend lists both' (vitest) — the legend lists "Our application"; the swatch colour itself is CSS and is not asserted -->
- GIVEN an imported view with "Our applications" on
- WHEN the legend is displayed
- THEN it MUST show a swatch in the own application style with the label "Our application"

#### Scenario: Legend shows deelnames module style
<!-- @e2e exclude covered by tests/vitest/architectureViewEditorUsageOverlay.spec.js::'loads shared usage only and nests it, dashed and badged, inside its component' (vitest) — with only the shared switch on, the legend lists "Shared with a partner" and not "Our application", and the node carries the "Shared" badge; the swatch colour itself is CSS and is not asserted; mutation-checked (hiding the shared legend entry fails it) -->
- GIVEN an imported view with "Shared with partners" on
- WHEN the legend is displayed
- THEN it MUST show a swatch in the shared application style with the label "Shared with a partner" and the badge "Shared"

#### Scenario: Legend updates when toggles change
<!-- @e2e exclude covered by tests/vitest/architectureViewEditorUsageOverlay.spec.js::'shows both kinds with both switches on, and the legend lists both' and 'drops the overlay again when both switches are off' (vitest) — switching the second kind on adds its legend entry, and with both switches off the legend is not rendered -->
- GIVEN only "Our applications" is on
- WHEN the user switches "Shared with partners" on
- THEN the legend MUST add the shared entry
- AND when both switches are off the legend MUST NOT be shown

### Requirement: Module overlay rendering MUST be accessible
Application nodes MUST meet WCAG AA.

#### Scenario: Module nodes have sufficient color contrast
- GIVEN any application node, own or shared
- WHEN it renders
- THEN the contrast between its text and its fill MUST be at least 4.5:1
- AND the contrast between its border and the canvas background MUST be at least 3:1

#### Scenario: Module nodes are keyboard navigable
- GIVEN a view with application nodes, read-only or in edit mode
- WHEN the user moves focus to an application node with the keyboard
- THEN the focused node MUST show a visible focus indicator
- AND pressing Enter or Space on it MUST open its usage, as a click does

#### Scenario: Module nodes have accessible names
<!-- @e2e exclude covered by tests/vitest/usageOverlay.spec.js 'marks a shared node by class, badge and accessible name, not by colour' (vitest) — own node ariaLabel/label is the name, shared reads '<name>, shared by <partner>' -->
- GIVEN an own application node for "Topdesk" and a shared one for "Zaaksysteem" from "Gemeente Utrecht"
- WHEN a screen reader reaches them
- THEN the own node's accessible name MUST be "Topdesk"
- AND the shared node's MUST be "Zaaksysteem, shared by Gemeente Utrecht"
