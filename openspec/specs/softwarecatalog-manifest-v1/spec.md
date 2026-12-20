---
status: done
---

# stackiq-manifest-v1 Specification

## Purpose
Defines the architectural manifest (version 1.0.0 and later) that drives Stackiq's UI declaratively: schema-backed list pages become type "index", single-object pages become type "detail" with sidebar tabs, the settings page becomes type "settings", bespoke views stay custom pages that name a registered component. Register slugs are driven by the @resolve:voorzieningen_register sentinel for per-tenant configurability, the manifest validates against the nc-vue schema, and bootstrap mounts CnAppRoot with shallow-cloned registries.
## Requirements
### Requirement: REQ-SCMV1-1 Stackiq MUST ship `src/manifest.json`

The repository MUST contain `src/manifest.json` referencing the
`@conduction/nextcloud-vue` app-manifest v2 schema as its `$schema`
URL, with a semantic `version` and `dependencies: ["openregister"]`.

#### Scenario: Manifest exists at the canonical path

<!-- @e2e exclude covered by tests/vitest/manifestShape.spec.js::'ships src/manifest.json on the v2 schema with openregister as its dependency' (vitest) — reads the shipped file, not a page -->

- GIVEN a Stackiq repository checkout
- WHEN reading `src/manifest.json`
- THEN the file MUST exist
- AND `manifest.$schema` MUST point at nextcloud-vue's `app-manifest-v2.schema.json`
- AND `manifest.version` MUST be a semantic version
- AND `manifest.dependencies` MUST equal `["openregister"]`

### Requirement: REQ-SCMV1-2 Index pages MUST be `type: "index"` with declarative config

Schema-backed list pages MUST be declared as `type: "index"` with declarative config. Pages that render schema-backed list views (among them `Organisaties`, `Contactpersonen`, `Contracten`, `Standaarden`, `BioMaatregelen`, `Reviews`, `Komplianties`, `Moduleversies`) MUST declare `type: "index"`. Each entry MUST
declare `config.register`, `config.schema`, and
`config.columns: string[]`. The `config.register` value MUST be a
`@resolve:` sentinel (`"@resolve:voorzieningen_register"`, or
`"@resolve:amef_register"` for the GEMMA standards in `Standaarden`) so the loader resolves the
per-tenant register slug at manifest-load time. The `Flows` index is
not schema-backed and declares no register.

#### Scenario: Contactpersonen index validates with sentinel register

<!-- @e2e exclude covered by tests/vitest/manifestShape.spec.js::'the Contactpersonen index uses the sentinel register and validates on its own' (vitest) — reads the page entry and runs node tests/validate-manifest.js on the shipped manifest that holds it -->

- GIVEN `src/manifest.json` page entry for `Contactpersonen` with `type: "index"`, `config: { register: "@resolve:voorzieningen_register", schema: "contactPerson", columns: [...] }`
- WHEN `node tests/validate-manifest.js` validates the shipped manifest holding that page
- THEN it MUST exit 0 and report zero errors

#### Scenario: All six index pages use the sentinel

<!-- @e2e exclude covered by tests/vitest/manifestShape.spec.js::'every schema-backed index page declares a sentinel register, a schema and columns' (vitest) — reads every index page of src/manifest.json -->

- GIVEN the manifest's schema-backed `type: "index"` page entries
- WHEN inspecting each entry's `config.register`
- THEN every entry MUST be a `@resolve:` sentinel
- AND `Standaarden` MUST use `"@resolve:amef_register"`, every other one `"@resolve:voorzieningen_register"`
- AND every entry MUST declare `config.schema` and a `config.columns` array

### Requirement: REQ-SCMV1-3 Detail pages MUST be `type: "detail"`

Single-object detail pages MUST be declared as `type: "detail"`. Pages that render single-object detail views (among them `ContactpersoonDetail`, `ContractDetail`, `StandaardDetail`, `ReviewDetail`, `KompliantieDetail`, `ModuleversieDetail`) MUST declare `type: "detail"`. Each entry MUST declare
`config.register` as a `@resolve:` sentinel and `config.schema: <slug>`.

#### Scenario: ContractDetail dispatches via detail with sidebarTabs

<!-- @e2e exclude covered by tests/vitest/manifestShape.spec.js::'ContractDetail is a detail page on the catalogContract schema and validates' (vitest) — reads the page entry and runs node tests/validate-manifest.js on the shipped manifest that holds it -->

- GIVEN `pages[]` contains `{ id: "ContractDetail", route: "/contracten/:id", type: "detail", config: { register: "@resolve:voorzieningen_register", schema: "catalogContract" } }`
- WHEN `node tests/validate-manifest.js` validates the shipped manifest holding that page
- THEN it MUST exit 0 and report zero errors

### Requirement: REQ-SCMV1-4 Every custom page MUST name a registered component

A page that keeps `type: "custom"` (bespoke views such as `Modules`, `Diensten`, `Suites`, `ComplianceMatrix`, `LifecycleRoadmap`) MUST name its component in
its `component` field, and that name MUST be a key of the registry exported by
`src/customComponents.js`. The number of custom pages is not fixed: `Organisaties`
and `Dashboard` are no longer custom (`index` and `dashboard`).

#### Scenario: Exactly two custom pages

<!-- @e2e exclude covered by tests/vitest/manifestShape.spec.js::'Organisaties and Dashboard are no longer custom pages' (vitest) — reads the two page entries -->

- GIVEN `src/manifest.json`
- WHEN reading the `Organisaties` and `Dashboard` page entries
- THEN `Organisaties` MUST be `type: "index"`
- AND `Dashboard` MUST be `type: "dashboard"`

#### Scenario: Custom pages reference customComponents entries

<!-- @e2e exclude covered by tests/vitest/manifestShape.spec.js::'every custom page names a component registered in customComponents.js' (vitest) — imports the registry and checks every custom page -->

- GIVEN every `type: "custom"` page entry
- WHEN inspecting each `component` field
- THEN it MUST be a key of the default export of `src/customComponents.js`

### Requirement: REQ-SCMV1-5 Settings MUST be served by the Nextcloud admin section

The manifest MUST NOT declare an in-app settings page. Stackiq's settings are
registered in `appinfo/info.xml` as the admin setting `OCA\Stackiq\Settings\StackiqAdmin`
in the admin section `OCA\Stackiq\Sections\StackiqAdmin`, and the settings view
`StackiqSettingsPage` is registered in `customComponents.js`.

#### Scenario: Settings declares type=settings and delegates to custom registry

<!-- @e2e exclude covered by tests/vitest/manifestShape.spec.js::'settings live in the Nextcloud admin section, not in a manifest page' (vitest) — reads src/manifest.json, appinfo/info.xml and the registry -->

- GIVEN `src/manifest.json` and `appinfo/info.xml`
- WHEN looking for the settings page
- THEN no manifest page MUST be `type: "settings"`
- AND `info.xml` MUST register `OCA\Stackiq\Settings\StackiqAdmin` and `OCA\Stackiq\Sections\StackiqAdmin`
- AND `customComponents.js` MUST register `StackiqSettingsPage`

### Requirement: REQ-SCMV1-6 The manifest version MUST be at least 1.0.0

`src/manifest.json`'s top-level `version` field MUST be a semantic version of
at least `"1.0.0"`, which marks Tier-4 adoption parity with decidesk.

#### Scenario: Version is 1.0.0

<!-- @e2e exclude covered by tests/vitest/manifestShape.spec.js::'the manifest version is a semantic version of at least 1.0.0' (vitest) — reads manifest.version -->

- GIVEN `src/manifest.json`
- WHEN reading `manifest.version`
- THEN it MUST be a semantic version with a major version of at least 1

### Requirement: REQ-SCMV1-7 Manifest MUST validate against the v1.x schema

`src/manifest.json` MUST validate without errors against the
`@conduction/nextcloud-vue` v1.0.0-beta.12 (or later) app-manifest
schema. Validation MUST be runnable from the repo with `node
tests/validate-manifest.js`.

#### Scenario: Validator script exits 0

<!-- @e2e exclude covered by tests/vitest/manifestBootstrapContract.spec.js::'the validator script exits 0 and reports zero errors' (vitest) — a build-time check, not a page; the test runs node tests/validate-manifest.js and asserts exit status 0 and the zero-errors line -->

- GIVEN the migrated `src/manifest.json`
- AND the schema bundle from
  `node_modules/@conduction/nextcloud-vue/src/schemas/app-manifest.schema.json`
- WHEN running `node tests/validate-manifest.js`
- THEN the script MUST exit with status code 0
- AND it MUST print a success line confirming zero validation errors

### Requirement: REQ-SCMV1-8 Bootstrap MUST mount CnAppRoot with shallow-cloned registries

`src/main.js` MUST import `CnAppRoot` (via `App.vue`),
`CnPageRenderer`, and `defaultPageTypes` from
`@conduction/nextcloud-vue`, build vue-router routes from the
manifest, and pass shallow-cloned `defaultPageTypes` and
`customComponents` as props to `App.vue`. The clone is REQUIRED
to avoid Vue 2's `Vue.extend()` mutation guard ("Cannot add
property `_Ctor`, object is not extensible") against frozen module
exports.

#### Scenario: defaultPageTypes is shallow-cloned at bootstrap

<!-- @e2e exclude covered by tests/vitest/manifestBootstrapContract.spec.js::'passes a shallow clone of defaultPageTypes as pageTypes' (vitest) — the scenario reads the bootstrap code; the test asserts the spread clone in src/main.js and that the clone is what reaches the pageTypes prop -->

- GIVEN `src/main.js`
- WHEN reading the bootstrap code
- THEN it MUST include a shallow clone of `defaultPageTypes` (e.g. `{ ...defaultPageTypes }`) before passing to `App.vue`'s `pageTypes` prop

#### Scenario: customComponents is shallow-cloned at bootstrap

<!-- @e2e exclude covered by tests/vitest/manifestBootstrapContract.spec.js::'passes a shallow clone of customComponents as customComponents' (vitest) — the scenario reads the bootstrap code; the test asserts the spread clone in src/main.js and that the clone is what reaches the customComponents prop -->

- GIVEN `src/main.js`
- WHEN reading the bootstrap code
- THEN it MUST include a shallow clone of `customComponents` (e.g. `{ ...customComponents }`) before passing to `App.vue`'s `customComponents` prop

### Requirement: REQ-SCMV1-9 `@resolve:` sentinel MUST drive register slugs

Every `index` and `detail` page that names a register MUST name it as a `@resolve:` sentinel
(`"@resolve:voorzieningen_register"` or `"@resolve:amef_register"`), NOT as a literal slug. This
ensures per-tenant configurability — admins changing the
Stackiq `voorzieningen_register` IAppConfig key see the
manifest reflect that change without a rebuild.

#### Scenario: No literal voorzieningen register slug

<!-- @e2e exclude covered by tests/vitest/manifestShape.spec.js::'no index or detail page names a literal register slug' (vitest) — reads every index and detail page -->

- GIVEN every page in `src/manifest.json` of type `index` or `detail` that declares `config.register`
- WHEN inspecting each entry's `config.register`
- THEN no entry MUST contain a literal value (e.g. `"voorzieningen"`)
- AND every entry MUST start with `"@resolve:"`

### Requirement: REQ-SCMV1-10 Webpack MUST alias `@nextcloud/axios$`

`webpack.config.js` MUST add an exact-match alias for
`@nextcloud/axios$` pointing at the package's CJS entry
(`node_modules/@nextcloud/axios/dist/index.js`). This works around
`@nextcloud/vue`'s CJS bundle still requiring `@nextcloud/axios`
while the package's `exports` field only declares the `import`
condition.

#### Scenario: webpack alias exists

<!-- @e2e exclude covered by tests/vitest/manifestBootstrapContract.spec.js::'aliases @nextcloud/axios$ to the CJS entry' (vitest) — the test loads webpack.config.js and asserts the resolved alias path -->

- GIVEN `stackiq/webpack.config.js`
- WHEN reading the resolved webpack config
- THEN `webpackConfig.resolve.alias['@nextcloud/axios$']` MUST equal `path.resolve(__dirname, 'node_modules/@nextcloud/axios/dist/index.js')`

