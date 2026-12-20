# contract-decision-delegation Specification

## Purpose
Define how stackiq delegates contract approval/renewal decisions to decidesk while keeping the contract record, schema, and nav surface local. Approval/renewal is raised by dispatching an in-process `DecisionRequestedEvent` and the outcome is projected back via a `DecisionConcludedEvent` listener (no server-side HTTP client, no callback endpoint, no reconcile poll); `contract.status` reaches `Actief` only as a projection of an `approved` decidesk outcome (fail-closed when decidesk is absent).
## Requirements
### Requirement: REQ-SCCD-001 — The system SHALL keep the contract record and its catalog metadata in stackiq

The system SHALL keep the `contract` schema and all of its record/metadata
fields (`dienst`, `gebruik`, `startDatum`, `eindDatum`, `contractNummer`,
`contractType`, `kosten`, `kostenPeriode`, `contactpersoonAanbieder`,
`contactpersoonGebruiker`, `documentReferentie`, `opmerkingen`, `status`) in
the stackiq `voorzieningen_register`, and SHALL keep the `Contracten`
index page (`/contracten`) and `ContractDetail` page (`/contracten/:id`)
routable so the catalog can record which contract governs which
software/`gebruik`/`dienst` and federate/export it with the rest of the
GEMMA/VNG data model. Per ADR-012, this change SHALL NOT duplicate the record
CRUD owned by the `contract-administration` change.

#### Scenario: Contract record stays local and routable

- **GIVEN** an instance running stackiq with the `contract` schema
- **WHEN** a user opens the `Contracten` index or a `ContractDetail` page
- **THEN** the contract record and all its metadata fields render from the OpenRegister object store
- **AND** the contract continues to federate and export with the catalog data model
- **AND** no contract-approval workflow, controller, or state-machine is added inside stackiq

### Requirement: REQ-SCCD-002 — The system SHALL delegate the contract approval and renewal decision to decidesk by dispatching an in-process DecisionRequestedEvent

The system SHALL, when a user submits a contract for approval (an
`In onderhandeling` contract) or for renewal (an expiring/`Verlopen` contract),
raise a Decision in decidesk by dispatching
`OCA\Decidesk\Event\DecisionRequestedEvent` through `IEventDispatcher` — never a
hard-coded HTTP URL and never a server-side HTTP client — with
`decisionType: contract` (approval) or `decisionType: contract-renewal`
(renewal) and the provenance fields `sourceApp: stackiq`,
`subjectRegister: stackiq`, `subjectSchema: contract`, `subjectId`,
`subjectLabel`, `externalReference` (the `contractNummer`), and
`correlationId`. After dispatch the system SHALL read `isHandled()` and
`getDecisionId()` off the event; on a handled, non-null id it SHALL persist the
returned decision id to `contract.approvalDecisionId` and set
`contract.approvalState` to `pending`.

#### Scenario: Submitting a contract for approval dispatches a decidesk decision request

- @e2e exclude cross-app backend contract; covered by tests/Unit/Service/ContractSubmitForApprovalTest.php::testAHandledApprovalIsRecordedAsPending (dispatchTyped with decisionType contract and the contract's provenance, decision id and approvalState pending saved, status untouched; phpunit, run green locally)
- **GIVEN** an `In onderhandeling` contract and the decidesk event contract installed
- **WHEN** a user clicks "Submit for approval" on the contract
- **THEN** stackiq dispatches a `DecisionRequestedEvent` with `decisionType: contract` and the provenance fields populated from the contract object
- **AND** the decision id read back from the handled event is stored on `contract.approvalDecisionId`
- **AND** `contract.approvalState` becomes `pending` while `status` stays `In onderhandeling`

#### Scenario: Submitting a renewal uses contract-renewal

- @e2e exclude cross-app backend contract; covered by tests/Unit/Service/ContractSubmitForApprovalTest.php::testARenewalRaisesTheRenewalType (the typed in-process dispatch carries decisionType contract-renewal and the same provenance fields; phpunit, run green locally)
- **GIVEN** an expiring or `Verlopen` contract
- **WHEN** a user clicks "Submit renewal"
- **THEN** stackiq dispatches a `DecisionRequestedEvent` with `decisionType: contract-renewal` and the same provenance fields
- **AND** the request is delivered in-process via `IEventDispatcher`, not a hard-coded URL or HTTP client

### Requirement: REQ-SCCD-003 — The system SHALL fail closed when decidesk is unavailable and never self-approve a contract

The system SHALL NOT set `contract.status` to `Actief` on its own authority. If
no decidesk endpoint resolves in the integration registry, or the
`POST /api/v1/decisions` call fails, the system SHALL surface a visible error,
leave `status` as `In onderhandeling`, leave `approvalState` unchanged, and
SHALL NOT mark the contract approved or active.

#### Scenario: decidesk unavailable blocks approval

<!-- @e2e exclude covered by tests/Unit/Service/ContractApprovalServiceTest.php::testSubmitFailsClosedWhenDelegationNotConfigured (phpunit) - without the decision app's event class the submit throws before any event is dispatched, so the contract keeps its status and approvalState; the test goes red when the throw is removed -->

- **GIVEN** an `In onderhandeling` contract and no resolvable decidesk endpoint
- **WHEN** a user clicks "Submit for approval"
- **THEN** the action fails with a visible error
- **AND** `contract.status` remains `In onderhandeling`
- **AND** `contract.approvalState` is not changed and the contract is not marked active

### Requirement: REQ-SCCD-004 — The system SHALL project the decidesk outcome onto the contract via a DecisionConcludedEvent listener as the source of the approval transition

The system SHALL consume the decidesk outcome by registering a listener for
`OCA\Decidesk\Event\DecisionConcludedEvent` that filters
`getSourceApp() === 'stackiq'`, resolves the contract from the carried
`subjectId` (falling back to `externalReference`) with an IDOR check against the
stored `approvalDecisionId`, and SHALL project it idempotently: an `approved`
outcome (`getStatus() === 'approved'`) sets `approvalState = approved` and
transitions `status` to `Actief`; a `rejected` or `withdrawn` outcome sets
`approvalState = rejected` and leaves `status` as `In onderhandeling`. The
`In onderhandeling → Actief` transition SHALL occur only as a projection of an
`approved` decidesk outcome. No HTTP outcome-callback endpoint and no daily
reconcile poll SHALL be used.

#### Scenario: Approved decision activates the contract

- @e2e exclude server-side projection; covered by tests/Unit/Service/ContractOutcomeGoldenTest.php::testTerminalOutcomesAreProjected (approved writes approvalState approved and the active status) and ::testNoOpOutcomesWriteNothing (a re-received approved outcome writes nothing; phpunit, run green locally)
- **GIVEN** a contract with `approvalState = pending` and a decidesk decision id
- **WHEN** decidesk dispatches a `DecisionConcludedEvent` with `status: approved` and `sourceApp: stackiq`
- **THEN** `contract.approvalState` becomes `approved`
- **AND** `contract.status` transitions to `Actief`
- **AND** re-receiving the same approved outcome is a no-op (idempotent)

#### Scenario: Rejected decision leaves the contract in negotiation

- @e2e exclude server-side projection; covered by tests/Unit/Service/ContractOutcomeGoldenTest.php::testTerminalOutcomesAreProjected (rejected and withdrawn write approvalState rejected and leave the status as it was; phpunit, run green locally)
- **GIVEN** a contract with `approvalState = pending`
- **WHEN** decidesk dispatches a `DecisionConcludedEvent` with `status: rejected` or `status: withdrawn`
- **THEN** `contract.approvalState` becomes `rejected`
- **AND** `contract.status` stays `In onderhandeling`

#### Scenario: Outcome for another source app is ignored

- @e2e exclude cross-app filter; covered by tests/Unit/EventListener/DecisionConcludedListenerNamespaceTest.php::testAnotherConsumersDecisionIsStillIgnored (an approved outcome with sourceApp dossiq never reaches the contract projection; phpunit, run green locally, sourceApp-filter mutation caught)
- **GIVEN** a `DecisionConcludedEvent` whose `sourceApp` is not `stackiq`
- **WHEN** the listener receives it
- **THEN** no contract is loaded or projected

### Requirement: REQ-SCCD-005 — The system SHALL surface the approval state read-only on ContractDetail without changing the Contracts nav surface

The system SHALL add a read-only Approval panel to the `ContractDetail` page
showing `approvalState`, the decidesk decision reference, and a "Submit for
approval"/"Submit renewal" action that is hidden when the decidesk event
contract is not available (an "approval delegation not configured" state). The
panel SHALL NOT offer a manual outcome-refresh action — the outcome is projected
automatically by the `DecisionConcludedEvent` listener. The system SHALL NOT
move, rename, or unroute the `Contracten` nav entry (`order: 40`), the
`Contracten` index page, or the `ContractDetail` page.

#### Scenario: Approval panel shows projected state and submit action

- @e2e tests/e2e/spec-coverage/contract-approval-panel.spec.ts
- **GIVEN** a `ContractDetail` page for an `In onderhandeling` contract and the decidesk event contract installed
- **WHEN** the user opens the page
- **THEN** the Approval panel shows `approvalState` and a "Submit for approval" action
- **AND** the `Contracten` nav entry and the contract pages remain in place and routable

#### Scenario: Approval action hidden when delegation is not configured

- @e2e tests/e2e/spec-coverage/contract-approval-panel.spec.ts
- **GIVEN** an instance where the decidesk event contract is not installed
- **WHEN** the user opens a `ContractDetail` page
- **THEN** the Approval panel shows an "approval delegation not configured" state
- **AND** the "Submit for approval" action is hidden so no fail-open path exists

### Requirement: REQ-SCCD-006 — The system SHALL treat contract.approvalState as a projection of the decidesk outcome distinct from the catalog lifecycle status

The system SHALL add `approvalDecisionId` (string) and `approvalState`
(enum `none / pending / approved / rejected`, default `none`) to the `contract`
schema as catalog-local, exportable projection fields, while keeping the
existing `status` enum (`Actief / Verlopen / In onderhandeling`) unchanged.
`approvalState` SHALL mirror the decidesk outcome for the approval/renewal
decision; the date-driven `Actief → Verlopen` expiry transition SHALL remain
catalog-local and is NOT a decision delegated to decidesk.

#### Scenario: Projection fields added without altering the status enum

- @e2e exclude schema delta — the additive approvalDecisionId/approvalState fields, the unchanged status enum, and the idempotent backfill are verified by the register.d fragment + BackfillContractApprovalState repair (idempotent, fail-safe), not a UI flow
- **GIVEN** the `contract` schema
- **WHEN** the change is applied
- **THEN** the schema gains `approvalDecisionId` and `approvalState` (default `none`)
- **AND** the `status` enum still has exactly `Actief`, `Verlopen`, `In onderhandeling`
- **AND** existing contracts are backfilled with `approvalState = none` idempotently without losing data

### Requirement: REQ-SCCD-007 A contract becomes Active only through an approved decision

Stackiq SHALL refuse a create or an edit that sets a contract's status to Active while its `approvalState` is not `approved`. The approved outcome of the decision SHALL remain the only way a contract becomes Active.

#### Scenario: A user cannot create an Active contract

<!-- @e2e exclude covered by tests/Unit/Settings/ContractApprovalGuardTest.php::testCreatingAnActiveContractIsRefused and ::testCreatingAnActiveContractWithoutApprovalStateIsRefused (phpunit) - the refusal is a listener on the object event that stops the save and carries the message that an approved decision is needed; the tests assert both, and go red when the listener no longer stops the event -->

- **GIVEN** an application owner on the Contracts page
- **WHEN** they create a contract with status Active
- **THEN** the save is refused with a message that an approval decision is needed

#### Scenario: An approved decision makes the contract Active

<!-- @e2e exclude covered by tests/Unit/Service/ContractOutcomeGoldenTest.php::testTerminalOutcomesAreProjected and tests/Unit/Settings/ContractApprovalGuardTest.php::testTheApprovedDecisionMakesTheContractActive (phpunit) - the approved outcome is projected by the service, not clicked; the tests assert a contract In negotiation with a pending decision is written Active with approvalState approved, and that the guard lets that write through -->

- **GIVEN** a contract In negotiation with a pending decision
- **WHEN** the decision is approved
- **THEN** the contract status reads Active

### Requirement: REQ-SCCD-008 Contract approval submission is authorized per object

`ContractApprovalController::submit()` and `::submitRenewal()` SHALL verify that the calling user is either an instance admin, or an `aanbod-beheerder` whose active organisation matches the target contract's owning organisation (`_organisation`, falling back to `aanbieder`), before dispatching a `DecisionRequestedEvent`. Authentication alone (`#[NoAdminRequired]` plus a logged-in check) is not sufficient: every submission SHALL pass a per-object ownership guard, mirroring `PublicationController::authorizeEntry()`. The guard fails closed: a contract that cannot be read is refused. This is the cross-app event dispatch guard of ADR-005.

#### Scenario: Non-owning authenticated user submits a contract for approval

<!-- @e2e exclude covered by tests/Unit/Controller/ContractApprovalControllerTest.php::testSubmitRefusesUnauthorizedCaller and tests/Unit/Service/ContractApprovalServiceTest.php::testAuthorizeSubmitNonOwningAanbodBeheerderIsRefused and ::testAuthorizeSubmitRefusesCallerWithNeitherRole (phpunit) — the 403 is a controller guard on an API route backed by the ownership rule in ContractApprovalService, and the decision request is an in-process event dispatch; the controller tests assert the status and that no submit happens, the service tests assert the ownership rule, and both go red when the check is removed -->

- **GIVEN** a contract owned by organisation A
- **AND** a user who is authenticated, not an instance admin, and whose active organisation is B (or who holds no `aanbod-beheerder` role)
- **WHEN** `POST /api/contracts/{contractUuid}/approval/submit` is called for the contract owned by A
- **THEN** the response has status 403
- **AND** `IEventDispatcher::dispatchTyped()` is not called
- **AND** the contract's `status` and `approvalState` are unchanged

#### Scenario: Non-owning authenticated user submits a contract renewal

<!-- @e2e exclude covered by tests/Unit/Controller/ContractApprovalControllerTest.php::testSubmitRenewalRefusesUnauthorizedCaller and tests/Unit/Service/ContractApprovalServiceTest.php::testAuthorizeSubmitNonOwningAanbodBeheerderIsRefused (phpunit) — the 403 is a controller guard on an API route backed by the ownership rule in ContractApprovalService, and the decision request is an in-process event dispatch; the controller tests assert the status and that no submit happens, the service tests assert the ownership rule, and both go red when the check is removed -->

- **GIVEN** the same non-owning user as above
- **WHEN** `POST /api/contracts/{contractUuid}/approval/renewal` is called for the contract owned by A
- **THEN** the response has status 403
- **AND** no decidesk decision is raised

#### Scenario: Owning aanbod-beheerder submits a contract for approval

<!-- @e2e exclude covered by tests/Unit/Controller/ContractApprovalControllerRaiseTest.php::testSubmitReturnsPendingDecision and tests/Unit/Service/ContractApprovalServiceTest.php::testAuthorizeSubmitOwningAanbodBeheerderIsAuthorized (phpunit) — the 200 with the pending decision is an API answer and the dispatch is an in-process event; the tests assert the status, decisionId, approvalState and a single submit -->

- **GIVEN** a contract owned by organisation A
- **AND** a user in group `aanbod-beheerder` whose active organisation is A
- **WHEN** `POST /api/contracts/{contractUuid}/approval/submit` is called
- **THEN** the response has status 200
- **AND** the response body contains `decisionId` and `approvalState=pending`
- **AND** `DecisionRequestedEvent` is dispatched exactly once

#### Scenario: Instance admin submits any contract for approval

<!-- @e2e exclude covered by tests/Unit/Service/ContractApprovalServiceTest.php::testAuthorizeSubmitAdminAlwaysAuthorized and tests/Unit/Controller/ContractApprovalControllerTest.php::testSubmitAllowsAuthorizedCaller (phpunit) — the admin bypass is a service rule behind an API route; the tests assert admin is authorised for any contract and that an authorised caller gets 200 -->

- **GIVEN** a contract owned by any organisation
- **AND** a user in group `admin`
- **WHEN** `POST /api/contracts/{contractUuid}/approval/submit` is called
- **THEN** the response has status 200 (the ownership check is bypassed for admins, matching `PublicationController`'s admin bypass)
