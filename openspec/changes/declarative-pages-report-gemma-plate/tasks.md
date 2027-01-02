## Tasks

- [x] Check that `@conduction/nextcloud-vue` carries ConductionNL/nextcloud-vue#3767 and bump it when not (now 2.313.0-dev.89).
- [x] The coverage endpoint answers with the plate, per view, state and peers layer (`ReferenceComponentPlate`).
- [x] `GemmaPlate`: declare as type:dashboard with the grouped coverage as grouped-cards plus a stat grid, bound to one `GET /api/reference-component-coverage` answer.
- [ ] Delete `src/views/organisaties/GemmaPlate.vue`, `PeerUsageTable.vue` and their specs (parts 2 and 3, ConductionNL/stackiq#3746 and #3747).
- [x] Write this OpenSpec change.
- [ ] Update the Playwright specs that drive the old view (`tests/e2e/workflows/reference-component-coverage.spec.ts`, `view-products-enrichment.spec.ts`, `spec-coverage/gemma-plate-peers.spec.ts`, `docs/screenshots.spec.ts`) to the manifest page. `view-products-enrichment.spec.ts` drives the coverage map widget through the same organisation and map controls and needs no change.
- [ ] Add a Playwright test for the plate in a GEMMA view's boxes (`?view=`) on a stack with a seeded GEMMA view; the plate reads the view on the server, so a routed browser mock cannot drive it. Until then the controller and plate unit tests prove it.
- [ ] Take a screenshot of the converted page on a running stack.
