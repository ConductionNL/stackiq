## MODIFIED Requirements

### Requirement: REQ-ASK-003 Assistant actions on catalogue records are listed

Stackiq SHALL offer an Assistant actions page, declared in the manifest as a `logs` page, listing every OpenRegister audit record whose action starts with `mcp.` and whose tool id starts with `stackiq.`, with when, user, tool, record and outcome, filterable by tool, user and period. The page SHALL read the audit trail through OpenRegister and MUST NOT keep a copy.

#### Scenario: An administrator reviews what an assistant changed
@e2e tests/e2e/workflows/assistant-actions.spec.ts

- **GIVEN** a user's assistant submitted contract "2025-0042" for renewal through `stackiq.submitContractApproval` on 6 Oct 2026
- **WHEN** a stackiq administrator opens Assistant actions and filters on that tool
- **THEN** one row shows 6 Oct 2026, the user and the tool
- **AND** opening the row shows the audit entry with the id of contract "2025-0042"

#### Scenario: A user sees only their own assistant's actions
@e2e exclude RBAC case enforced by OpenRegister's audit trail rules; tests/Unit covers that stackiq adds no wider read.

- **GIVEN** two users whose assistants both acted on catalogue records
- **WHEN** one of them, without admin rights, opens Assistant actions
- **THEN** only that user's rows are listed
