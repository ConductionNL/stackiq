# software-license-posture Specification

## Purpose
TBD - created by archiving change software-license-posture. Update Purpose after archive.
## Requirements
### Requirement: Portfolio license posture is derived from in-production usage

The capability SHALL aggregate the in-production application portfolio by
`module.licentietype` (`Open source` / `Closed source`) and by `module.licentie`,
producing the open-source vs closed-source share and the licence-type mix of
applications actually in production. Aggregation SHALL be weighted by
in-production `gebruik` — using the same predicate as
`application-lifecycle-tracking` (`startDatumInProductie` set,
`startDatumUitGefaseerd` empty) — SHALL be computed at query time, and SHALL NOT
be stored. Applications with an empty `licentietype` SHALL be counted as
"Unknown".

#### Scenario: Open-source vs closed-source share reflects deployments, not catalogue rows

@e2e tests/e2e/spec-coverage/license-posture.spec.ts
- **WHEN** a closed-source module is registered but has no in-production usage, and an open-source module has in-production usages
- **THEN** the closed-source module does not contribute to the posture
- **AND** the open-source share reflects the in-production deployments
- **AND** a module with no `licentietype` in production is counted under "Unknown"

### Requirement: License consumption is derived per licensed application

For each application, the capability SHALL derive the count of in-production
`gebruik` records as its deployment count (license consumption), computed at
query time from existing relations and never stored.

#### Scenario: Deployment count reflects in-production usages
@e2e tests/e2e/spec-coverage/license-posture.spec.ts
<!-- @e2e exclude covered in part by tests/vitest/licensePosture.spec.js 'counts only in-production usages' (vitest) — a module deployed twice counts two, one deployed once counts one, and a module whose only usage is phased out counts zero, from the usage records alone. Not asserted: a usage phased out later lowering a count already shown -->

- **WHEN** an application has three in-production usages and one phased-out usage
- **THEN** its deployment count is three
- **AND** phasing out a usage decreases the count without any stored edit

### Requirement: Cost is consumed from contract administration, not re-derived

Where the posture surface shows cost, it SHALL consume the annualised cost
produced by `contract-administration` (`totalAnnualisedCost`) and SHALL NOT
re-implement contract cost annualisation. When `contract-administration` is
absent, cost columns SHALL degrade to empty while licence mix and deployment
counts continue to work.

#### Scenario: Per-vendor cost reuses contract-administration's annualised cost
@e2e tests/e2e/spec-coverage/license-posture.spec.ts
<!-- @e2e exclude covered by tests/vitest/licensePosture.spec.js 'shows the cost contract-administration derives for the same contracts' and 'has no cost-annualisation of its own: it imports the contract one' (vitest) — the vendor's annual cost equals totalAnnualisedCost of the same contracts, and the posture source imports contractCost.js with no period arithmetic of its own -->

- **WHEN** the per-vendor rollup shows cost for a supplier with contracts
- **THEN** the cost equals the annualised total derived by contract-administration for those contracts
- **AND** no second cost-annualisation implementation exists in this capability

#### Scenario: Posture works without contract data
@e2e tests/e2e/spec-coverage/license-posture.spec.ts
<!-- @e2e exclude covered by tests/vitest/licensePosture.spec.js 'degrades cost to null when no contracts are supplied' (vitest) — with no contracts every vendor row has a null annual cost while its deployments and licence mix are still present -->

- **WHEN** no contracts exist for a vendor
- **THEN** the vendor's licence mix and deployment counts are still shown
- **AND** its cost column is empty

### Requirement: License posture is reportable per organisation and per vendor

The capability SHALL report, for a given organisation, the open-source vs
closed-source share of its in-use applications (its open-source-first posture),
and SHALL provide a per-vendor (`aanbieder`) rollup of deployments and licence
mix. Both SHALL be surfaced through the manifest dashboard / CnDataTable renderer
(ADR-012), with no app-local CRUD controllers.

#### Scenario: Organisation open-source-first report
@e2e tests/e2e/spec-coverage/license-posture.spec.ts
<!-- @e2e exclude covered by tests/vitest/licensePosture.spec.js 'reports an org open/closed share + closed-source contributors' (vitest) — an organisation running one open, one closed and one unknown-type application gets an open share of one half and the closed application listed as its contributor, with a phased-out application left out -->

- **WHEN** an architect opens the license posture for an organisation whose in-use applications are a mix of open- and closed-source
- **THEN** the report shows the organisation's open-source vs closed-source share
- **AND** it lists the closed-source applications contributing to the closed share

#### Scenario: Per-vendor rollup
@e2e tests/e2e/spec-coverage/license-posture.spec.ts
<!-- @e2e exclude covered in part by tests/vitest/licensePosture.spec.js 'groups by vendor with deployments, mix and consumed annual cost' (vitest) — each vendor row carries its in-production deployment count and its licence-type mix, grouped by the aanbieder reference. Not asserted: the rendered manifest view of the rollup -->

- **WHEN** the per-vendor view is opened
- **THEN** each supplier shows its in-production deployment count and licence-type mix
- **AND** the rollup is grouped by the `aanbieder` vendor reference

