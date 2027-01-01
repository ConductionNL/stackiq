# features-roadmap Specification

## Purpose
The page where a user sees what stackiq can do, what is in beta, what is coming and which extensions can be added. Covers rows ins-feature-roadmap and the visible half of ops-plugins.

## Requirements

### Requirement: The Features and roadmap page groups the app's features by status (REQ-FRM-001)

The Features and roadmap page SHALL list the features from `openspec/features.overlay.json` in three groups, Available (stable), Beta and Coming soon, each with its count, title and summary in the user's language. It SHALL be reachable from the footer menu and SHALL link to the documentation.

#### Scenario: A user sees what is coming
<!-- @e2e exclude covered in part by tests/vitest/featuresOverlay.spec.js '<slug> has every field the page renders' (vitest): every overlay entry has a title, a summary and a status of stable, beta or soon, so the data the page groups is complete. The grouping into Coming soon and its count are drawn by nextcloud-vue's features board (CnFeaturesBoard, utils/featureCatalog.js `groupFeatures`), not by this app, so no test here asserts the three-feature group or the count of 3 -->
- GIVEN the overlay lists three features with status soon
- WHEN a user opens Features and roadmap
- THEN the Coming soon group shows those three with their titles and a count of 3

#### Scenario: Dutch titles
<!-- @e2e exclude covered in part by tests/vitest/featuresOverlay.spec.js '<slug> has every field the page renders' (vitest): every overlay entry carries a non-empty `title_nl` and `summary_nl`. Choosing them for a Dutch reader is nextcloud-vue's `featureText` (utils/featureCatalog.js, specified in its features-roadmap-board-look spec), not this app's code, so no test here switches the language -->
- GIVEN the user's language is Dutch
- WHEN the page loads
- THEN each feature shows its `title_nl` and `summary_nl`

### Requirement: The Store page lists the extensions from the store (REQ-FRM-002)

The Store page, a declarative store page at /store, SHALL list the store items for stackiq (configuration sets and flows) with name, publisher, what it does and status (installed or install). An administrator SHALL be able to install an item from the page; other users SHALL see the list without the install action. The footer Store entry SHALL open this page. Features and roadmap has no tabs.

#### Scenario: An administrator installs an extension
- GIVEN the store offers a stackiq flow that is not installed
- WHEN an administrator opens the Store page and chooses Install on it
- THEN the item shows as installed and the flow appears on the Flows page

#### Scenario: A user without admin rights
<!-- @e2e exclude covered by the library's own test, nextcloud-vue tests/components/CnStorePage.spec.js 'hides Install from a non-administrator' (vitest): the store page leaves canInstall unset, so the library shows Install to administrators only, and the manifest store page sets no canInstall -->
- GIVEN a signed-in user who is not an administrator
- WHEN they open the Store page
- THEN the items are listed and no install action is offered

#### Scenario: The footer Store entry
@e2e tests/e2e/spec-coverage/features-roadmap.spec.ts
- GIVEN the footer menu
- WHEN a user chooses Store
- THEN the Store page opens
