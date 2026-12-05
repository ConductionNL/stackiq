# Tasks — contract-approval-ownership-guard

## 1. Ownership guard in the service

- [x] 1.1 Add `ContractApprovalService::authorizeSubmit(string $contractUuid, \OCP\IUser $user, array $groupNames): bool`
  (or equivalent) that loads the contract, resolves its owning organisation
  field (mirror `PublicationController::authorizeEntry()` — check `_organisation`
  then `aanbieder` fallback), and returns true only when `$groupNames` contains
  `admin`, or contains `aanbod-beheerder` AND the caller's active organisation
  (`IConfig::getUserValue($uid, 'core', 'organisation')`) matches the owning
  organisation field.
- [x] 1.2 Change `ContractApprovalService::loadContract()` used by the submit
  path to resolve via OpenRegister's normal RBAC (`_rbac: true` or the
  service default) rather than the current `_rbac: false, _multitenancy: false`
  override, OR — if the owning-organisation field is not visible under RBAC
  for a non-owning caller by design — keep the unguarded read strictly for
  the ownership *check* itself and never for the subsequent
  dispatch/persist path once ownership fails.
- [x] 1.3 `submitForApproval()` MUST throw (or the controller MUST short-circuit
  before calling it) when the ownership check fails — no `DecisionRequestedEvent`
  is dispatched for an unauthorized submitter.

## 2. Controller guard

- [x] 2.1 In `ContractApprovalController`, inject `IGroupManager` and `IConfig`
  (same pattern as `PublicationController`).
- [x] 2.2 Add a private `authorizeContract(string $contractUuid): ?JSONResponse`
  helper, structurally mirroring `PublicationController::authorizeEntry()`:
  401 if not logged in, 403 via the service ownership check otherwise.
- [x] 2.3 Call `authorizeContract()` at the top of `submit()` and
  `submitRenewal()` (or inside the shared `raise()` private method), before
  `approvalService->submitForApproval()` is invoked.
- [x] 2.4 Update the class-level docblock to describe the ownership guard
  (matching `PublicationController`'s ADR-005 docblock convention) instead of
  only "authenticated-only".

## 3. Tests

- [x] 3.1 PHPUnit: authenticated non-owning user (no `admin`/`aanbod-beheerder`
  group, or wrong `_organisation`) calling `submit()` gets 403 and
  `IEventDispatcher::dispatchTyped()` is never invoked (mock assertion).
- [x] 3.2 PHPUnit: owning `aanbod-beheerder` (matching `_organisation`) and
  `admin` both succeed unchanged (existing pending-approval envelope).
- [x] 3.3 PHPUnit: `submitRenewal()` covered by the same three cases.
- [x] 3.4 Regression: existing `ContractApprovalService` / `ContractApprovalController`
  tests (if any) still pass with the RBAC-mode change to `loadContract()`.

## 4. Spec + docs

- [x] 4.1 Update `openspec/specs/contract-decision-delegation/spec.md` (or add
  the delta in this change's `specs/contract-decision-delegation/spec.md`)
  with the ownership-guard requirement and 403 scenario.
- [x] 4.2 Note in `hydra/openspec/architecture/adr-005-security.md`'s tracked
  incident list (cross-cutting, out of scope for this change — see report) that
  this pattern (fail-closed decision *dispatch* guard) should be checked
  wherever an app raises a cross-app decision-delegation event on an OR object.

## Build notes

Checked against development on 14 Nov 2026: tasks 1.1 to 4.1 are already in the code. `ContractApprovalService::authorizeSubmit()` lets an admin through, and an `aanbod-beheerder` only for a contract of their active organisation, failing closed when the contract cannot be read. The unguarded read in `loadContract()` serves only that ownership check (1.2's second option). `ContractApprovalController::authorizeContract()` answers 401 or 403 before `submit()` and `submitRenewal()` raise anything, and its class docblock states the ADR-005 guard. `ContractApprovalControllerTest` covers the refused, allowed and unauthenticated cases for both routes, and `ContractApprovalServiceTest` asserts `dispatchTyped` is never called for a refused submit. 4.2 is a note in the hydra repository: ADR-005 gained the rule 'guard a cross-app event before dispatching it' in hydra#793, merged 28 Nov 2026 (FINISH-ORDER.md DECISIONS, Ruben ~20:15 CET). The delta requirement is synced into the main spec as REQ-SCCD-008.
