## Tasks

- [ ] Check that `@conduction/nextcloud-vue` in `package.json` is a release carrying ConductionNL/nextcloud-vue#3767; bump it if not (main pins `^2.313.0-dev.30`).
- [x] The endpoint answers names, not only ids (done: `vendors[].vendorName` and `organisation.closedModules`): `vendors[].vendorName` and the organisation report's closed contributors as `{id, name}`, resolved server side (the old view looked them up in the browser through `organisatieIndex`), with unit tests in `LicensePostureServiceTest`.
- [ ] The endpoint answers the SaaS subscription rows as `saas`, ported from `saasSubscriptionRows` with its tests, the names resolved server side (the port is `LicensePostureSaas` with `LicensePostureSaasTest`; not yet wired into `LicensePostureService` or named).
- [ ] `LicensePosture`: declare as type:dashboard: CnStatsBlock share, per-vendor CnDataTable, per-organisation report, org selector.
- [ ] Delete `LicensePostureView` and any CSS that is no longer used, and update or remove its specs.
- [x] Write the OpenSpec change `openspec/changes/declarative-pages-g3-1-license-posture/` (proposal, tasks, spec delta) with this story's Given/When/Then as its scenarios, then the tests.
