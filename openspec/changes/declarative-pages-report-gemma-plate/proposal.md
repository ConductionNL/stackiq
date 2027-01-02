# The GEMMA plate is manifest config

## Why

`GemmaPlate` (`/gemma-plaat`) was an 882-line hand-written view behind a `type: "custom"` page. Every function it
offers can be expressed with shared widgets once the coverage endpoint answers with the plate itself. The page then
shares the fleet's header, cards and controls (ConductionNL/stackiq#3734).

## What changes

- `GET /api/reference-component-coverage` answers with a `plate` (a flat card list and its groups). `?view=<id>` draws the
  plate in the groups of one GEMMA view, `?state=` narrows the cards, `?peers=1` writes what comparable organisations use on
  each card.
- `GemmaPlate` is a `type: "dashboard"` page in `src/manifest.d/reference-component-coverage.json`: workspace filters for
  the organisation, the GEMMA view, the peers layer and the state, a stat grid, a grouped-cards widget and the coverage map.
- The coverage map is the registered widget `coverage-view-map`.
- `GemmaPlate.vue`, `PeerUsageTable.vue` and their specs are deleted in parts 2 and 3 (ConductionNL/stackiq#3746, #3747); this part leaves them in the tree, unrouted. `@conduction/nextcloud-vue` moves to a release with
  `itemFilter`, `download` and the truncation warning on grouped cards.

## Impact

`lib/Service/ReferenceComponentPlate.php`, `ReferenceComponentCoverageController`, `src/manifest.d/`, `src/main.js`.
