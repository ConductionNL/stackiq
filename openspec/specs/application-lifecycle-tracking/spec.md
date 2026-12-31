---
status: done
---

# application-lifecycle-tracking Specification

## Purpose
Tracks the lifecycle of applications in use by deriving each usage's lifecycle phase from its existing phase-start dates (computed at query time, never stored) and surfacing end-of-support and end-of-life warnings from the linked module version. Provides a per-organisation portfolio roadmap grouping usages by phase and urgency, records planned replacements per usage, and declares scheduled notifications for approaching end-of-support and phase-out.
## Requirements
### Requirement: Lifecycle phase is derived from existing gebruik dates

The app SHALL derive a lifecycle phase for every gebruik from its existing
phase-start dates (`startDatumVerwerving`, `startDatumGepland`,
`startDatumInProductie`, `startDatumUitTeFaseren`, `startDatumUitGefaseerd`):
the most advanced phase whose start date is in the past. A gebruik with no
phase dates SHALL derive as `Onbekend` (unknown) and SHALL remain visible in
all portfolio views. The derived phase SHALL NOT be persisted as a stored
field — it is computed at render/query time from the dates (single source of
truth).

#### Scenario: Phase follows the most recent past phase date
<!-- @e2e exclude covered by tests/vitest/lifecyclePhase.spec.js::returns the most advanced phase whose date is in the past and ::advances to Uit te faseren once that date passes (no write) (vitest): a past production date with a future phase-out date derives In production, and the same data with the phase-out date passed derives To be phased out from the dates alone, with no write; the tests go red when the future date is counted or the most advanced phase is not taken -->


- **WHEN** a gebruik has `startDatumInProductie` in the past and `startDatumUitTeFaseren` in the future
- **THEN** its derived phase shows as `In productie` in list and detail views
- **AND** once `startDatumUitTeFaseren` passes, the same gebruik derives as `Uit te faseren` without any object write

#### Scenario: Undated gebruik shows as unknown, not hidden
<!-- @e2e exclude covered by tests/vitest/lifecyclePhase.spec.js::returns Onbekend when no phase dates are set and tests/vitest/lifecycleRoadmapViewMounted.spec.js::keeps a gebruik without phase dates visible in the unknown group (vitest): a usage with no phase date derives Onbekend and the roadmap lists it in the unknown group instead of hiding it -->


- **WHEN** a gebruik has none of the five phase dates set
- **THEN** it is shown with phase `Onbekend` in listings and the roadmap

### Requirement: End-of-support is surfaced on applications in use

The app SHALL surface end-of-support on applications in use. A gebruik whose
linked `moduleVersie` has a passed `datumEindeOndersteuning`
or a set `datumTeruggetrokken` displays an end-of-support indicator in
application listings and the detail view. Application listings SHALL offer an
"EOL approaching" filter selecting gebruiken whose linked version's
`datumEindeOndersteuning` falls within the app-config window
`stackiq/eol_warning_window_days` (default 180). EOL facts SHALL stay
on `moduleVersie`; no end-of-support field SHALL be copied onto `gebruik`.

#### Scenario: Past end-of-support shows an EOL indicator
<!-- @e2e exclude covered in part by tests/vitest/lifecyclePhase.spec.js::flags a passed end-of-support date and ::flags a withdrawn version, and tests/vitest/lifecycleRoadmapViewMounted.spec.js::renders the phase groups with badges, dates and the successor (vitest): a passed end-of-support date and a withdrawn version give the End of support passed and Withdrawn badges with the end-of-support date on the roadmap entry. Not asserted: the indicator on the application list and the withdrawn date on the detail view -->


- **WHEN** a user views an application list containing a gebruik whose moduleVersie's `datumEindeOndersteuning` is in the past
- **THEN** that entry carries a visible end-of-support indicator
- **AND** the detail view states the end-of-support date and, when set, the withdrawn date

#### Scenario: EOL-approaching filter respects the window
@e2e exclude covered by tests/vitest/lifecyclePhase.spec.js (vitest): 'is true within the window and false outside' and 'is false for a passed end-of-support (already past, not approaching)'

@e2e exclude covered by tests/vitest/lifecyclePhase.spec.js ('is true within the window and false outside' and 'is false for a passed end-of-support', vitest); dropping the lower bound of the window fails the second

- **WHEN** a user applies the EOL-approaching filter with versions ending support inside and outside the configured window
- **THEN** only gebruiken whose version ends support within the window are listed, ordered by end-of-support date ascending

<!-- @e2e exclude covered by tests/vitest/eolApproachingFilter.spec.js (vitest) — eolApproachingUsages keeps only the usages whose version ends support within the window, earliest first, and the portfolio roadmap's "EOL approaching" toggle lists them for the app setting's 90-day window and for the 180-day default; tests/Unit/Service/ShellStateTest.php::testTheEolWarningWindowComesFromTheAppConfig carries the setting onto the page -->

### Requirement: Portfolio roadmap per organisation

The app SHALL provide a portfolio roadmap view that, for a selected
organisation, lists its gebruiken grouped by derived lifecycle phase, ordered
within each group by the nearest urgency date (end-of-support, phase-out, or
planned-replacement date). Entries with phase `Onbekend` SHALL render in
their own group rather than being omitted. When a planned replacement is set,
the roadmap SHALL show the successor module and planned date on the entry.

#### Scenario: Roadmap groups and orders the portfolio
@e2e exclude covered by tests/vitest/lifecycleRoadmapViewMounted.spec.js (vitest) 'renders the phase groups with badges, dates and the successor': the groups come in phase order with their end-of-support and phase-out dates, and the passed entry sits above the approaching one within a group

@e2e exclude covered by tests/vitest/lifecycleRoadmapViewMounted.spec.js ('renders the phase groups with badges, dates and the successor', vitest): the groups, their dates and the urgency order inside a group; reversing the sort fails it

- **WHEN** a user opens the roadmap for an organisation with gebruiken in multiple phases
- **THEN** the gebruiken appear grouped by derived phase with their EOL/phase-out dates
- **AND** within a group, entries are ordered by nearest urgency date

#### Scenario: Replacement is visible on the roadmap
<!-- @e2e exclude covered by tests/vitest/lifecycleRoadmapViewMounted.spec.js::renders the phase groups with badges, dates and the successor and ::opens the successor module from the successor link (vitest): the phasing-out entry shows its successor module and the planned replacement date, and the link opens that module's detail page; the tests go red when the successor or the date is no longer drawn -->


- **WHEN** a gebruik in phase `Uit te faseren` has a planned replacement set
- **THEN** its roadmap entry shows the successor module and the planned replacement date
- **AND** the successor links to that module's detail view

### Requirement: Planned replacement is recorded on the gebruik

The `gebruik` schema SHALL gain two optional fields: `geplandeVervanging`
(related-object reference to the successor `module`) and
`geplandeVervangingsDatum` (date). Replacement SHALL be recorded per gebruik
(per organisation's usage), never on the module itself. Existing gebruik
objects SHALL remain valid without the new fields.

#### Scenario: User records a planned replacement

@e2e exclude geplandeVervanging (related-module reference) + geplandeVervangingsDatum are optional gebruik-schema fields persisted via the OpenRegister object store (no app-local controller, ADR-022); the field declaration and the set/clear round-trip are covered by the register-shape PHPUnit test on the gebruik schema. Gebruik editing has no dedicated manifest page to drive in isolation — it goes through the OrganisatieIndex custom view's data layer.

- **WHEN** a user edits a gebruik and selects a successor module with a planned date
- **THEN** the gebruik stores the `geplandeVervanging` reference and `geplandeVervangingsDatum`
- **AND** clearing the fields returns the gebruik to having no planned replacement

#### Scenario: Existing objects are unaffected by the schema addition

@e2e exclude covered by tests/Unit/Service/LifecycleRegisterShapeTest.php::testGebruikHasOptionalReplacementFields (phpunit)

- **WHEN** the updated register definition is imported over existing data
- **THEN** existing gebruik objects without the new fields load and save unchanged

### Requirement: Lifecycle events dispatch via the OR notification engine

The register SHALL declare two `x-openregister-notifications` rules (ADR-031
dialect): `eol-approaching` on `moduleVersie` (scheduled,
`datumEindeOndersteuning` within the EOL window) and `phaseout-approaching`
on `gebruik` (scheduled, `startDatumUitTeFaseren` within the window), each
with `nl` + `en` subjects and recipients `stackiq-admins` group +
object-ACL manage. Both rules SHALL ship `enabled: false` until the engine's
scheduled date-window filtering is confirmed; if unsupported, the OR engine
gap SHALL be filed and referenced — the app SHALL NOT dispatch lifecycle
notifications imperatively.

#### Scenario: Approaching end-of-support notifies the catalogue admins

@e2e exclude Notification-engine dispatch; covered by integration tests against the OR notification engine once the date-window filter is confirmed.

- **WHEN** the rules are enabled and a moduleVersie's `datumEindeOndersteuning` enters the warning window
- **THEN** members of `stackiq-admins` and manage-ACL holders receive the end-of-support notification
- **AND** versions outside the window trigger nothing

#### Scenario: Rules are declared in the canonical dialect

@e2e exclude covered by tests/Unit/Service/LifecycleRegisterShapeTest.php::testLifecycleRulesAreNeverDispatchedFromPhp (phpunit)

- **WHEN** the register definition is inspected
- **THEN** both lifecycle rules exist as `x-openregister-notifications` entries with scheduled triggers, bilingual subjects, and no imperative dispatch code in the app

