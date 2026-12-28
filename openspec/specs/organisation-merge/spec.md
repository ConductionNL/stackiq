# organisation-merge Specification

## Purpose
TBD - created by archiving change organisation-merge. Update Purpose after archive.
## Requirements
### Requirement: The system SHALL preview a merge with per-relation-type counts before any write
`MergeOrganisatieService::dryRun(sourceUuid, targetUuid)` MUST enumerate every object referencing `sourceUuid` across `gebruik` (`afnemer`, `deelnemers`), `contract`, `contactpersoon` (`organisatie`), `aanbod`/`koppeling` (`aanbieder`), and `compliancy` (`@self.organisation`) plus the count of NC group members who would be migrated, and MUST return a count per relation type without writing, saving, or otherwise mutating any object. The dry-run MUST use the same relation-enumeration logic execute uses (see the parity requirement below), gated by a `commit: false` flag rather than a separate implementation.

#### Scenario: Dry-run reports counts without writing

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testDryRunReportsCountsWithoutWriting (phpunit) — the merge is a service run over register objects and group membership, started by an API call; a browser session sees only its progress, so the test drives the service with a faked object store; the test asserts the per-type counts, that nothing is saved and that the source status is unchanged -->
- GIVEN organisation A has 12 gebruik, 4 contract, 7 contactpersoon, 3 aanbod, and 9 compliancy objects referencing it, and 5 NC group members
- WHEN `dryRun('A-uuid', 'B-uuid')` is called
- THEN the response MUST report `{gebruik: 12, contract: 4, contactpersoon: 7, aanbod: 3, compliancy: 9, groupMembers: 5}`
- AND no object referencing A MUST have been modified
- AND organisation A's `status` MUST remain unchanged

#### Scenario: Dry-run on organisations with no relations reports all zeros

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testDryRunWithNoRelationsReportsAllZeros (phpunit) — the merge is a service run over register objects and group membership, started by an API call; a browser session sees only its progress, so the test drives the service with a faked object store; the test asserts every count is 0 and the blockers are empty -->
- GIVEN organisation A has no objects referencing it and no group members
- WHEN `dryRun('A-uuid', 'B-uuid')` is called
- THEN every count in the response MUST be `0`
- AND `blockers` MUST be empty (a merge with zero relations is still a legal, executable merge)

### Requirement: Dry-run and execute MUST report structurally identical counts for the same unchanged input
Because dry-run and execute share one relation-walking routine gated by `commit`, the per-type counts `dryRun` reports for a given `(sourceUuid, targetUuid)` pair MUST equal the number of objects `execute` actually re-points for that same pair, provided no relation objects are created, deleted, or re-pointed by another process between the two calls.

#### Scenario: Execute re-points exactly what dry-run counted

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testExecuteRepointsExactlyWhatDryRunCounted (phpunit) — the merge is a service run over register objects and group membership, started by an API call; a browser session sees only its progress, so the test drives the service with a faked object store; the test asserts the execute counts equal the dry-run counts for the same input -->
- GIVEN `dryRun('A-uuid', 'B-uuid')` reported `{gebruik: 12, contract: 4, contactpersoon: 7, aanbod: 3, compliancy: 9}`
- AND no relation object is created, deleted, or modified between the dry-run and the execute call
- WHEN `execute('A-uuid', 'B-uuid')` is called
- THEN exactly 12 `gebruik`, 4 `contract`, 7 `contactpersoon`, 3 `aanbod`, and 9 `compliancy` objects MUST be re-pointed
- AND the execute response's `counts` MUST equal the dry-run response's `counts`

### Requirement: Execute MUST re-point every relation type while preserving every unrelated field on each object
`MergeOrganisatieService::execute(sourceUuid, targetUuid)` MUST, for every object identified by the relation walk, read the object's full current payload, replace only the organisation-reference field(s) that equal `sourceUuid` with `targetUuid` (including array fields such as `deelnemers` where only the matching entry is replaced), and re-save the complete payload — because OpenRegister's `saveObject` is PUT-semantic, omitting any existing field would null it.

#### Scenario: An untouched field survives re-pointing

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testUntouchedContractFieldsSurviveRepointing (phpunit) — the merge is a service run over register objects and group membership, started by an API call; a browser session sees only its progress, so the test drives the service with a faked object store; the test asserts the organisation reference becomes the target and the other contract fields are unchanged -->
- GIVEN a `contract` object owned by organisation A with `contractNummer: "C-100"`, `kosten: 5000`, and `documentReferentie` set to an NC Files link
- WHEN `execute('A-uuid', 'B-uuid')` re-points that contract
- THEN the contract's organisation-reference field MUST equal `B-uuid`
- AND `contractNummer`, `kosten`, and `documentReferentie` MUST be unchanged from their pre-merge values

#### Scenario: A gebruik object with the source as one of several deelnemers only replaces the matching entry

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testGebruikDeelnemersOnlyReplacesMatchingEntry (phpunit) — the merge is a service run over register objects and group membership, started by an API call; a browser session sees only its progress, so the test drives the service with a faked object store; the test asserts the participants list keeps its other entries -->
- GIVEN a `gebruik` object with `deelnemers: ['A-uuid', 'C-uuid', 'D-uuid']`
- WHEN `execute('A-uuid', 'B-uuid')` re-points that gebruik object
- THEN `deelnemers` MUST equal `['B-uuid', 'C-uuid', 'D-uuid']`
- AND `C-uuid` and `D-uuid` MUST be unaffected

### Requirement: Execute MUST be idempotent and resumable per relation type
Execute MUST process relation types one at a time, each inside its own transactional unit, and MUST record which types have completed for a given merge operation. Re-invoking `execute` for a merge operation that already completed some relation types MUST NOT re-process or double-move already-completed types, and MUST NOT fail the objects that were never touched by re-pointing them twice (no duplicate re-point, no double-count in the audit log).

#### Scenario: Re-running execute after a partial failure only finishes remaining types

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testReRunningExecuteAfterPartialCompletionOnlyFinishesRemainingTypes (phpunit) — the merge is a service run over register objects and group membership, started by an API call; a browser session sees only its progress, so the test drives the service with a faked object store; the test asserts the finished types are not re-pointed and the rest are processed -->
- GIVEN a prior `execute('A-uuid', 'B-uuid')` call completed the `gebruik` and `contract` types then failed before processing `contactpersoon`
- WHEN `execute('A-uuid', 'B-uuid')` is called again
- THEN `gebruik` and `contract` objects MUST NOT be re-pointed a second time
- AND `contactpersoon`, `aanbod`, and `compliancy` MUST be processed to completion
- AND the final audit summary MUST report each relation type's count exactly once

#### Scenario: Re-running a fully completed merge is a safe no-op

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testReRunningAFullyCompletedMergeIsASafeNoOp (phpunit) — the merge is a service run over register objects and group membership, started by an API call; a browser session sees only its progress, so the test drives the service with a faked object store; the test asserts no object is modified on a second run -->
- GIVEN `execute('A-uuid', 'B-uuid')` previously completed all relation types and tombstoned A
- WHEN `execute('A-uuid', 'B-uuid')` is called again
- THEN no relation object MUST be modified
- AND the response MUST report the merge as already completed rather than erroring

### Requirement: The source organisation MUST be tombstoned, never hard-deleted
On successful completion of all relation types, `execute` MUST update the source organisation (via a full, PUT-semantic re-save preserving all other fields) to set `status = 'merged'` and `mergedInto = targetUuid`. The source organisation MUST NOT be deleted. Listing queries for organisations MUST exclude organisations whose `status` equals `'merged'` by filtering on that status field, not by relying on soft-delete.

#### Scenario: Source organisation is tombstoned after a successful merge

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testSourceOrganisationIsTombstonedAfterSuccessfulMerge (phpunit) — the merge is a service run over register objects and group membership, started by an API call; a browser session sees only its progress, so the test drives the service with a faked object store; the test asserts the tombstone status and the mergedInto target -->
- GIVEN `execute('A-uuid', 'B-uuid')` completes all relation types successfully
- WHEN organisation A is subsequently read
- THEN A's `status` MUST equal `'merged'`
- AND A's `mergedInto` MUST equal `'B-uuid'`
- AND A MUST still exist as a readable object (not deleted)
- AND every other pre-existing field on A MUST be unchanged

#### Scenario: Tombstoned organisation is excluded from the default organisation listing
<!-- @e2e exclude covered by tests/vitest/organisationIndexHidesMerged.spec.js ('filters the index on every status except merged' and 'keeps the record resolvable by id', vitest): the listing is the manifest's status filter, so the check reads that filter against the schema's status enum; adding merged to the filter fails it -->
- GIVEN organisation A has `status = 'merged'`
- WHEN the default organisation index listing is queried
- THEN A MUST NOT appear in the results
- AND A MUST still be resolvable by direct UUID lookup (e.g. for the redirect the tombstone's `mergedInto` supports)

#### Scenario: The tombstone is applied only after every relation type completes

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testTheTombstoneIsWrittenOnlyAfterEveryRelationTypeCompleted (phpunit) — the intermediate state is internal to a running merge, not observable from a page; the test records the write and progress order and asserts the tombstone is the last write, after every relation type was repointed and reported -->
- GIVEN `execute('A-uuid', 'B-uuid')` has completed `gebruik` and `contract` but not yet `contactpersoon`, `aanbod`, or `compliancy`
- WHEN organisation A is read at that point
- THEN A's `status` MUST NOT yet equal `'merged'`

### Requirement: NC group membership MUST be migrated from source to target
Execute MUST add every Nextcloud user who is a member of the source organisation's NC group (per `sc-handlers` `OrganizationHandler`/`GroupHandler`) to the target organisation's NC group, without removing them from the source group during execute (group cleanup, if any, happens as part of the tombstone step, not as a data-loss risk mid-merge).

#### Scenario: Source group members gain target group membership

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testGroupMembershipIsMigratedFromSourceToTarget (phpunit) — the merge is a service run over register objects and group membership, started by an API call; a browser session sees only its progress, so the test drives the service with a faked object store; the test asserts the members of the source group join the target group -->
- GIVEN organisation A's NC group has members `[alice, bob]` and organisation B's NC group has member `[carol]`
- WHEN `execute('A-uuid', 'B-uuid')` completes
- THEN organisation B's NC group MUST contain `[alice, bob, carol]`
- AND no error MUST occur if `alice` or `bob` was already a member of B's group

### Requirement: Both merge endpoints MUST be admin-only with an explicit per-object authorization guard
`POST /api/organisaties/{uuid}/merge/dry-run` and `POST /api/organisaties/{uuid}/merge` MUST require the calling user to be a member of the Nextcloud `admin` group, verified by an explicit guard in the controller/service method body — the `#[NoAdminRequired]` route annotation alone MUST NOT be treated as sufficient authorization (no-admin-idor gate).

#### Scenario: Non-admin user is rejected

<!-- @e2e exclude covered by tests/Unit/Controller/MergeControllerTest.php::testExecuteRefusesNonAdmin and ::testDryRunRefusesNonAdmin (phpunit) — the 403 is a controller guard on an API route, answered before any page exists; the test asserts the 403 and that the service is never called -->
- GIVEN a user who is not a member of the `admin` group
- WHEN that user calls `POST /api/organisaties/{uuid}/merge` with any `targetUuid`
- THEN the response MUST have status 403
- AND no relation object MUST be modified
- AND no audit log entry for a merge MUST be written

#### Scenario: Admin user is authorized

<!-- @e2e exclude covered by tests/Unit/Controller/MergeControllerTest.php::testDryRunAuthorizesAdmin (phpunit) — the 403 is a controller guard on an API route, answered before any page exists; the test asserts the 200 with the per-type counts -->
- GIVEN a user who is a member of the `admin` group
- WHEN that user calls `POST /api/organisaties/{uuid}/merge/dry-run` with a valid `targetUuid`
- THEN the response MUST have status 200 with the per-type counts

### Requirement: Merge requests MUST be validated and rejected with blockers before any write
Both endpoints MUST reject a merge (dry-run returns non-empty `blockers`; execute returns HTTP 400/409 and performs no write) when: `sourceUuid` equals `targetUuid`; either UUID does not resolve to an existing organisation; the source organisation already has `status = 'merged'`; or the target organisation already has `status = 'merged'`.

#### Scenario: Self-merge is rejected

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testSelfMergeIsRejected (phpunit) — the merge is a service run over register objects and group membership, started by an API call; a browser session sees only its progress, so the test drives the service with a faked object store; the test asserts the refusal and that nothing is written -->
- WHEN `execute('A-uuid', 'A-uuid')` is called
- THEN the response MUST be an error (400/409) and no object MUST be modified

#### Scenario: Merging into an already-tombstoned target is rejected

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testMergingIntoAnAlreadyTombstonedTargetIsRejected (phpunit) — the merge is a service run over register objects and group membership, started by an API call; a browser session sees only its progress, so the test drives the service with a faked object store; the test asserts the refusal and that nothing is written -->
- GIVEN organisation B has `status = 'merged'` (B was itself merged into another organisation)
- WHEN `execute('A-uuid', 'B-uuid')` is called
- THEN the response MUST be an error and no object MUST be modified

#### Scenario: Re-merging an already-tombstoned source is rejected as a validation error, not a silent success

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testReMergingAnAlreadyTombstonedSourceIntoADifferentTargetIsRejected (phpunit) — the merge is a service run over register objects and group membership, started by an API call; a browser session sees only its progress, so the test drives the service with a faked object store; the test asserts the refusal and that mergedInto stays unchanged -->
- GIVEN organisation A has `status = 'merged'` with `mergedInto = 'B-uuid'`
- WHEN `execute('A-uuid', 'C-uuid')` is called with a different target C
- THEN the response MUST be an error and A's `mergedInto` MUST remain `'B-uuid'`

### Requirement: Execute MUST report progress via the existing SSE progress-tracking mechanism
Execute MUST call `ProgressTracker::startOperation('org_merge', ...)` at the start of the merge, `setPhase`/`incrementProgress`/`updateStatistics` as each relation type is processed, and `completeOperation` on success, so the operation is observable through the existing progress-tracking SSE surface without a new progress mechanism (no app-local notification/progress dispatch, per ADR-031 precedent).

#### Scenario: A long-running merge is observable via the existing progress endpoint
@e2e exclude A progress-tracker contract; tests/Unit/Service/MergeOrganisatieServiceTest.php::testEachFinishedRelationTypeIsReportedBeforeTheOperationCompletes records every ProgressTracker call of an execute and asserts one incrementProgress plus updateStatistics with that type's count per finished relation type, in order, and completeOperation exactly once, after the last type. The snapshot getProgress returns is ProgressTracker's own (progress-tracking spec).
- GIVEN `execute('A-uuid', 'B-uuid')` is in flight and has completed 2 of 5 relation types
- WHEN `getProgress(operationId)` is called (per the progress-tracking spec)
- THEN the returned snapshot's `processed_items`/`statistics` MUST reflect the 2 completed types
- AND `phase` MUST NOT be `'completed'` until all types finish

### Requirement: Every dry-run and execute call MUST produce an audit log entry
`dryRun` and `execute` MUST each write an audit log entry recording the acting user, timestamp, `sourceUuid`, `targetUuid`, and (for execute) per-relation-type counts; execute MUST additionally write one entry per relation type as it completes plus a final summary entry, so a partially-completed merge is traceable from the audit log alone.

#### Scenario: Execute writes a summary audit entry

<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testExecuteWritesASummaryAuditEntryWithActorAndCounts (phpunit) — the audit log is a server-side log entry plus an admin_audit event, not a screen; the test runs execute as admin1 and asserts the single summary entry with actor, source, target and the final counts -->
- GIVEN `execute('A-uuid', 'B-uuid')` completes successfully as user `admin1`
- WHEN the audit log is queried for this operation
- THEN it MUST contain a summary entry with actor `admin1`, `sourceUuid = 'A-uuid'`, `targetUuid = 'B-uuid'`, and the final per-type counts

#### Scenario: Dry-run writes an audit entry without a completion count
<!-- @e2e exclude covered by tests/Unit/Service/MergeOrganisatieServiceTest.php::testDryRunWritesAnAuditEntryWithActorAndCounts and tests/Unit/Service/MergeActorTest.php (phpunit) — the audit log is a server-side record, not a page; the service reads the signed-in admin from the session as actor and the test asserts one dry-run entry with actor admin1, the source, the target and the reported counts and no completion status; mutation-checked (dropping the actor fails it) -->
- GIVEN `dryRun('A-uuid', 'B-uuid')` is called as user `admin1`
- WHEN the audit log is queried
- THEN it MUST contain an entry recording the dry-run call with actor `admin1` and the reported counts

