---
status: done
---

# contract-administration Specification

## Purpose
Manages software contracts against the existing contract schema through the OpenRegister object store, surfaced by manifest index and detail pages and visible in application context. Surfaces expiring contracts via a configurable window filter, transitions active contracts to expired automatically when their end date passes, enables contract-expiry notifications, derives and totals annualised cost, and links contract documents as Nextcloud Files references.
## Requirements
### Requirement: Contracts are managed on the existing schema via the manifest renderer

Contract CRUD SHALL run against the existing `contract` schema in the
softwarecatalogus register through the OpenRegister object store, surfaced by
the manifest `Contracten` (index) and `ContractDetail` (detail) pages — no
app-local contract controllers or services for CRUD (ADR-022). The index page
columns SHALL reference real schema fields: `contractNumber`, `contractType`,
`startDate`, `endDate`, `cost`, `status` (replacing the current drifted
columns `naam`/`leverancier`/`ingangsdatum`/`einddatum`).

#### Scenario: Create a contract linked to an application's gebruik
<!-- @e2e exclude covered by tests/vitest/contractCreateLinked.spec.js (vitest): the Contracten page is the catalogContract index in the voorzieningen register and offers Add, the schema requires contractNumber, contractType, startDate and usage (a related-object reference to usage; the service reference is optional, not required as the WHEN line says), and the index lists number, type, dates, cost and status; the create dialog is the library index page's -->

- **WHEN** a user creates a contract from the Contracten page with required fields (`contractNumber`, `contractType`, `startDate` and `usage`) and the optional `service`
- **THEN** the contract is stored as an OR object in the softwarecatalogus register
- **AND** it appears in the Contracten index with its number, type, dates, cost, and status

#### Scenario: Index columns render real data
<!-- @e2e exclude covered by tests/vitest/contractIndexColumns.spec.js (vitest) — every column the Contracten index configures is a property of the catalogContract schema once the register.d fragments are applied, and every quick filter status is in the status enum; mutation-checked (renaming a column in the manifest fails it). That a row's value reaches the cell is the library's table, not asserted here -->

- **WHEN** the Contracten index page lists existing contracts
- **THEN** every configured column shows the corresponding schema field value
- **AND** no column is permanently empty due to referencing a non-existent field

### Requirement: Contracts are visible in application context

The detail view of an application (gebruik/module) SHALL show the contracts
that reference it (via the contract's `usage`/`service` relations) in a
Contracts tab, including contract number, type, end date, annualised cost,
and status — so the portfolio question "what backs this application and when
does it expire" is answerable in place.

#### Scenario: Application detail lists its contracts


- **WHEN** a user opens the detail view of an application that has linked contracts
- **THEN** a Contracts tab lists those contracts with number, type, end date, and status
- **AND** selecting one navigates to its ContractDetail page

### Requirement: Expiring contracts are surfaced

The Contracten index SHALL offer an "expiring soon" filter selecting active
contracts whose `endDate` falls within a configurable window (app-config
`stackiq/contract_expiry_window_days`, default 90). The filter SHALL
be a query over `endDate` — "expiring" is never a stored status.

#### Scenario: Expiring-soon filter shows only contracts in the window

- **WHEN** a user applies the expiring-soon filter and contracts exist with `endDate` inside and outside the window
- **THEN** only active contracts with `endDate` within the window are listed, ordered by `endDate` ascending
- **AND** expired and `In onderhandeling` contracts are not listed

### Requirement: Contract status is maintained automatically

A server-side scheduled mechanism SHALL transition contracts from `Actief` to
`Verlopen` once `endDate` has passed — declaratively via the OpenRegister
lifecycle engine if the date-driven transition is expressible, otherwise via
a daily app TimedJob. The mechanism SHALL only perform `Actief → Verlopen`;
it SHALL never modify `In onderhandeling` contracts, contracts without an
`endDate`, or manually set statuses in any other direction.

#### Scenario: Past end date flips status to Verlopen

@e2e exclude Scheduled background transition; covered by ContractStatusServiceExpiryRunTest::testOnlyPastActiveContractsAreExpired and ContractStatusServiceTest::testActiveWithPastEndDateExpires, testActiveWithFutureEndDateDoesNotExpire, testActiveWithoutEndDateDoesNotExpire (PHPUnit).

- **WHEN** the scheduled status run processes an `Actief` contract whose `endDate` is in the past
- **THEN** the contract's `status` becomes `Verlopen`
- **AND** an `Actief` contract with a future or absent `endDate` is unchanged

#### Scenario: Negotiation status is never touched

@e2e exclude Backend invariant; covered by ContractStatusServiceTest::testNegotiationStatusNeverExpires (PHPUnit).

- **WHEN** the scheduled status run processes an `In onderhandeling` contract whose `endDate` is in the past
- **THEN** the contract's `status` remains `In onderhandeling`

### Requirement: Contract expiry notifications are enabled

The `contract-expiry` notification rule SHALL be enabled once the OpenRegister
notification engine's `scheduled` date-window filtering ("`endDate` within N
days") is confirmed, with its window aligned to `contract_expiry_window_days`
defaults. If the engine
cannot express the window, the gap SHALL be filed against OpenRegister and
the rule SHALL stay disabled — no app-local notification dispatch (ADR-031).

#### Scenario: Approaching end date notifies admins and record managers

@e2e exclude Notification-engine dispatch; covered by PHPUnit/integration tests against the OR notification engine and a Newman check on the rule declaration.

- **WHEN** an `Actief` contract's `endDate` enters the notification window and the scheduled rule evaluates
- **THEN** members of the `stackiq-admins` group and users with manage ACL on the record receive the contract-expiry notification
- **AND** a contract outside the window or not `Actief` triggers nothing

### Requirement: Annualised cost is derived and totalled

The app SHALL derive an annualised cost per contract from `cost` ×
`costPeriod` (`Maandelijks` ×12, `Jaarlijks` ×1; `Eenmalig` excluded from
the annual figure and shown separately as one-off) and SHALL total annualised
contract cost per application and per organisation in their detail views. The
derived figures SHALL never be persisted on the objects.

#### Scenario: Contract list shows annualised cost
<!-- @e2e exclude covered in part by tests/vitest/contractCost.spec.js 'annualises a monthly contract ×12', 'passes a yearly contract through ×1' and 'excludes a one-off from the annual figure' (vitest): a monthly 1000 reads 12000, a yearly 6000 reads 6000 and a one-off is kept out of the annual figure. Spec drift for the display: the Contracten index in src/manifest.json lists the raw `cost` column, not the derived figure, and no code marks a one-off in that list; the derivation is consumed by the portfolio, licence-posture and SaaS views. The scenario needs rewriting to those views, or the column adding (story ConductionNL/stackiq#3027) -->

<!-- @e2e exclude covered in part by tests/vitest/contractCost.spec.js::'annualises a monthly contract ×12', 'passes a yearly contract through ×1' and 'excludes a one-off from the annual figure' (vitest) — the derivation gives 12000, 6000 and a separate one-off figure; changing the monthly factor fails them. The index column that displays it is not asserted -->

@e2e exclude The Contracten index is the library's CnIndexPage over the manifest column `cost` with formatter `annualisedCost`; covered by tests/vitest/contractCost.spec.js (contractCost.annualisedCostCell: 12000, 6000 and the one-off marked) and the manifest check.

- **WHEN** a user views the Contracten index containing a monthly contract of 1000 and a yearly contract of 6000
- **THEN** their annualised costs display as 12000 and 6000 respectively
- **AND** a one-off (`Eenmalig`) contract shows its amount marked as one-off, not annualised
- partly covered: the derivation (monthly x12, yearly x1, one-off kept apart) is tested in tests/vitest/contractCost.spec.js; the Contracten index does not show the figure yet, ConductionNL/stackiq#3151 builds it with its test (PR ConductionNL/stackiq#3155)

#### Scenario: Application detail totals its contract cost
<!-- @e2e exclude covered in part by tests/vitest/contractCost.spec.js 'sums annual and one-off separately across contracts' (vitest): the total of several contracts is the sum of their annualised costs, with one-off amounts apart. Spec drift for the display: the Contracts panel on the application page (tests/vitest/contractPanelsRender.spec.js) lists number, type, end date and status and shows no total; the sums reach the portfolio report instead. The scenario needs rewriting to that report, or the total adding to the panel (story ConductionNL/stackiq#3027) -->

<!-- @e2e exclude covered in part by tests/vitest/contractCost.spec.js::'sums annual and one-off separately across contracts' (vitest) — the sum over several contracts is asserted; the Contracts tab that shows it is not -->

@e2e exclude Render test of ApplicationContractsPanel in tests/vitest/contractPanelsRender.spec.js ('shows the cost per year of each contract and totals the running ones'); a live run needs seeded contracts on a usage.

- **WHEN** a user opens an application whose gebruik has multiple active linked contracts
- **THEN** the Contracts tab shows the summed annualised cost of those contracts
- partly covered: the total is tested in tests/vitest/contractCost.spec.js::'sums annual and one-off separately across contracts'; the application's Contracts tab does not show it yet, ConductionNL/stackiq#3151 builds it with its test (PR ConductionNL/stackiq#3155)

### Requirement: Contract documents are NC Files references

Contract documents SHALL be linked via `documentReferentie` as Nextcloud
Files references — the register stores the link, never the document content
(link, don't store). Document full-text search remains a Nextcloud Files
capability.

#### Scenario: Linked document opens in Files
@e2e exclude spec drift: no schema in lib/Settings/softwarecatalogus_register.json has a `documentReferentie` property; the contract detail page shows its documents in a Documents (files) panel (`ct-files` in src/manifest.json) instead, and no test opens a contract's file from it. The scenario holds once it names that panel


- **WHEN** a user opens a contract whose `documentReferentie` points to an NC Files file
- **THEN** the detail view shows the document link
- **AND** following it opens the file via Nextcloud Files

