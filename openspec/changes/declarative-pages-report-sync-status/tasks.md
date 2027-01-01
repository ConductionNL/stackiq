## Tasks
- [x] Check that `@conduction/nextcloud-vue` carries the endpoint source with `refreshInterval` and `stopWhen` (nextcloud-vue#3767)
- [x] `SyncStatus`: declare as type:dashboard with fact cards over `GET /api/sync/status` (fetched once on open; live polling waits for facts-widget support in nextcloud-vue)
- [x] Delete `src/views/sync/SyncStatusView.vue` and its spec, remove it from the custom component registry
- [x] Spec delta and the page test
