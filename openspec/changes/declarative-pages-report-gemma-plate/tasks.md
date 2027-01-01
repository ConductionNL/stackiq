## Tasks

- [x] Check that `@conduction/nextcloud-vue` carries ConductionNL/nextcloud-vue#3767 and bump it when not (now 2.313.0-dev.89).
- [x] The coverage endpoint answers with the plate, per view, state and peers layer (`ReferenceComponentPlate`).
- [x] `GemmaPlate`: declare as type:dashboard with the grouped coverage as grouped-cards plus a stat grid, bound to one `GET /api/reference-component-coverage` answer.
- [x] Delete `src/views/organisaties/GemmaPlate.vue`, `PeerUsageTable.vue` and their specs.
- [x] Write this OpenSpec change.
- [ ] Update the Playwright specs that drive the old view (`tests/e2e/workflows/reference-component-coverage.spec.ts`, `view-products-enrichment.spec.ts`, `spec-coverage/gemma-plate-peers.spec.ts`, `docs/screenshots.spec.ts`) to the manifest page.
- [ ] Take a screenshot of the converted page on a running stack.
