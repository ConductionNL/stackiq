# frontend-bundle-hygiene Specification

## Purpose

Keeps stackiq's frontend bundle free of a second copy of a library the shared nextcloud-vue components already bring, and of whole utility libraries where one function is used. Created by archiving change bundle-hygiene-apexcharts-lodash.

## Requirements

### Requirement: No duplicate charting library dependency
stackiq's own `package.json` MUST NOT declare a direct dependency
on `apexcharts` (or any other charting library already provided by
`@conduction/nextcloud-vue`'s `CnChartWidget`) unless the app directly
imports and uses it. Charting needs MUST be satisfied via nc-vue's shared
component so only one version of the library is ever bundled fleet-wide.

#### Scenario: No direct apexcharts usage exists

<!-- @e2e exclude covered by tests/vitest/bundleHygiene.spec.js::'declares no apexcharts in package.json' (vitest) — a property of package.json, not of a page; the test asserts no dependency group and no lock root lists apexcharts -->

- GIVEN stackiq's `src/` tree contains no direct `apexcharts`
  import and no usage of `CnChartWidget`
- WHEN `package.json` is inspected
- THEN it MUST NOT list `apexcharts` as a dependency

#### Scenario: A future feature needs a chart

<!-- @e2e exclude covered by tests/vitest/bundleHygiene.spec.js::'imports apexcharts nowhere in src; charts go through CnChartWidget' and ::'locks one apexcharts, the one nextcloud-vue asks for' (vitest) — the tests fail as soon as a component imports apexcharts directly or a second apexcharts lands in the lock -->

- GIVEN a developer wants to add a chart to stackiq
- WHEN they implement the widget
- THEN they MUST use nc-vue's `CnChartWidget` (which supplies its own
  apexcharts dependency)
- AND MUST NOT add a second, separately-versioned `apexcharts` dependency
  to stackiq's own `package.json`

### Requirement: Utility library imports MUST be scoped to the function used
Where only one or two functions from a large CJS utility library (e.g. `lodash`) are used, the import MUST reference the specific submodule (`lodash/cloneDeep`, `lodash/debounce`) rather than the package barrel.
Importing the full barrel (`import _ from 'lodash'` / `import { fn } from 'lodash'`) pulls in the whole module graph instead of just the function used, so bundlers cannot tree-shake it away.

#### Scenario: A single lodash function is used in a component

<!-- @e2e exclude covered by tests/vitest/bundleHygiene.spec.js::'imports no lodash barrel in src' and ::"scopes the object modal's clone and the search sidebar's debounce" (vitest) — the tests scan every src file for the lodash barrel and assert the scoped submodule imports -->

- GIVEN a `.vue` component uses exactly one lodash function (e.g.
  `cloneDeep`)
- WHEN the import statement is written
- THEN it MUST import the scoped submodule path
  (`import cloneDeep from 'lodash/cloneDeep'`)
- AND MUST NOT import the full `lodash` package barrel
