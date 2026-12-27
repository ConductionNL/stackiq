# multi-org-membership Specification

## Purpose
Lets one Nextcloud user act for multiple organisations in SoftwareCatalog —
an organisation switcher that changes the session's active organisation, and
a self-service flow so an organisation's own beheerders can grant or revoke
an existing Nextcloud user's membership without an administrator. Both build
on OpenRegister's existing `OrganisationService`/`OrganisationController`
(ADR-011, ADR-022) rather than reimplementing membership.

## Requirements
### Requirement: Switching the active organisation MUST be verified against server-side membership, never a client-supplied claim (REQ-001)

The system MUST verify, on every switch of the active organisation, that the
authenticated user is a member of the target organisation by resolving that
membership from OpenRegister's `Organisation` entity on the server, and MUST
NOT accept or trust any client-supplied assertion of membership. A switch
request naming an organisation the user does not belong to MUST be refused
and MUST NOT change the session's active organisation.

#### Scenario: Member switches into an organisation they belong to
<!-- @e2e exclude covered by tests/vitest/organisationSwitcherSwitch.spec.js 'allows a switch the server accepts and reloads' (vitest) — selecting B posts OpenRegister's set-active for B and, on success, reloads so the session runs under B; the active organisation itself is held by OpenRegister, not stackiq -->
- GIVEN an authenticated user who is a member of organisation A and organisation B
- WHEN the user selects organisation B in the organisation switcher
- THEN the request to change the active organisation MUST succeed
- AND the session's active organisation MUST become organisation B

#### Scenario: Switch to a non-member organisation is refused

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- GIVEN an authenticated user who is a member of organisation A only
- WHEN the user (or a forged request) attempts to switch the active organisation to organisation C, of which the user is not a member
- THEN the request MUST be refused
- AND the session's active organisation MUST remain organisation A
- AND no data belonging to organisation C MUST be returned as a result of the attempt

#### Scenario: A forged organisation id in the request body is not trusted over server-side membership

<!-- @e2e exclude API-only: the refusal is OpenRegister's set-active endpoint re-deriving membership from the Organisation entity, an HTTP contract that no screen exposes and that stackiq does not implement; it is the same refusal as the non-member scenario above and belongs to Newman -->

- GIVEN an authenticated user who is a member of organisation A only
- WHEN a switch request is sent naming organisation C together with any client-supplied field claiming the user belongs to organisation C
- THEN the server MUST re-derive membership from OpenRegister's `Organisation` entity rather than the client-supplied claim
- AND the switch MUST be refused exactly as in the non-member scenario

### Requirement: After a switch, the user MUST see only the newly-active organisation's data (REQ-002)

The system MUST refresh every currently-rendered list, dashboard, and detail
view after a confirmed organisation switch so that no data belonging to the
previously-active organisation remains visible, and MUST NOT rely on a
partial or best-effort cache invalidation that could leave one surface
showing stale, cross-organisation data.

#### Scenario: List view shows only the new organisation's data after a switch
<!-- @e2e exclude covered by tests/vitest/organisationSwitcherSwitch.spec.js 'allows a switch the server accepts and reloads' (vitest) — a switch the server accepts reloads the page (OrganisationSwitcher.vue), so every view boots again under the new session and refetches; the test asserts the set-active request for the new organisation and exactly one reload, and goes red when the reload is dropped; the data scoping itself is OpenRegister's -->
- GIVEN a user viewing an index page scoped to organisation A, which is currently active
- WHEN the user switches the active organisation to organisation B
- THEN the index page MUST refetch its data
- AND the rendered list MUST contain only objects scoped to organisation B
- AND no object scoped to organisation A MUST remain rendered

#### Scenario: Detail view navigates back to the index on a switch
<!-- @e2e exclude spec drift, no test can hold: a switch reloads the page and keeps the current route (OrganisationSwitcher.vue calls window.location.reload() and nothing else), so no code navigates a detail view back to the index; the scenario needs rewriting to the reload, or the navigation adding (story ConductionNL/stackiq#3027) -->
- GIVEN a user viewing an object's detail page under organisation A
- WHEN the user switches the active organisation to organisation B
- THEN the view MUST navigate back to the parent index
- AND the index MUST refetch and show only organisation B's data

### Requirement: The organisation switcher MUST list only the authenticated user's own organisations (REQ-003)

The system MUST populate the organisation switcher exclusively from the
authenticated user's own organisation memberships, as resolved server-side,
and MUST indicate which one is currently active.

#### Scenario: Switcher lists the user's organisations with the active one marked

<!-- @e2e exclude covered by tests/Unit/Service/ShellOrganisationsTest.php::testListsTheUsersOrganisationsAndTheActiveOne (phpunit) — the list comes from one backend call whose shape the switcher renders; the test asserts the user's organisations (and only those OpenRegister returns for them) with the active one marked -->
- GIVEN an authenticated user who is a member of organisation A and organisation B, with A currently active
- WHEN the user opens the organisation switcher
- THEN both organisation A and organisation B MUST be listed
- AND organisation A MUST be indicated as the active organisation
- AND no organisation the user is not a member of MUST appear in the list

### Requirement: Granting or revoking organisation access MUST be restricted to a beheerder of that organisation (REQ-004)

The system MUST allow a caller to grant or revoke another Nextcloud user's
membership of an organisation only when the caller is both a member of that
organisation and holds the beheerder role, both verified server-side from
the authenticated session, never from a client-supplied claim. A caller who
does not satisfy both conditions MUST be denied before any membership
mutation is attempted.

#### Scenario: Beheerder grants an existing colleague access to their organisation

<!-- @e2e exclude covered by tests/Unit/Controller/OrganisationMembersControllerTest.php::testGrantAuthorizesBeheerderAndDelegatesToOpenRegister (phpunit) — grant and revoke are API routes guarded in the controller, and the membership itself lives in OpenRegister; the test asserts the beheerder's grant reaches OpenRegister's joinOrganisation once and answers 200 -->
- GIVEN an authenticated user who is a member of organisation A and holds the beheerder role
- AND a second, existing Nextcloud user who is not yet a member of organisation A
- WHEN the beheerder grants that second user access to organisation A
- THEN the second user MUST become a member of organisation A
- AND the second user MUST subsequently be able to switch their active organisation to organisation A

#### Scenario: A non-beheerder member cannot grant access

<!-- @e2e exclude covered by tests/Unit/Controller/OrganisationMembersControllerTest.php::testGrantRefusesNonBeheerder (phpunit) — grant and revoke are API routes guarded in the controller, and the membership itself lives in OpenRegister; the test asserts the 403 and that joinOrganisation is never called, and goes red when the guard is removed -->
- GIVEN an authenticated user who is a member of organisation A but does not hold the beheerder role
- AND a second, existing Nextcloud user who is not yet a member of organisation A
- WHEN the non-beheerder member attempts to grant that second user access to organisation A
- THEN the request MUST be denied
- AND the second user's membership MUST NOT change

#### Scenario: A beheerder of a different organisation cannot grant access to an organisation they do not belong to

<!-- @e2e exclude covered by tests/Unit/Controller/OrganisationMembersControllerTest.php::testGrantRefusesBeheerderOfDifferentOrganisation (phpunit) — grant and revoke are API routes guarded in the controller, and the membership itself lives in OpenRegister; the test asserts the 403 and that joinOrganisation is never called, and goes red when the membership check is removed -->
- GIVEN an authenticated user who holds the beheerder role but is a member of organisation B only, not organisation A
- AND a second, existing Nextcloud user who is not yet a member of organisation A
- WHEN the user attempts to grant that second user access to organisation A
- THEN the request MUST be denied
- AND the second user's membership of organisation A MUST NOT change

#### Scenario: A beheerder can revoke another member's access

<!-- @e2e exclude covered by tests/Unit/Controller/OrganisationMembersControllerTest.php::testRevokeAuthorizesBeheerderAndDelegatesToOpenRegister (phpunit) — grant and revoke are API routes guarded in the controller, and the membership itself lives in OpenRegister; the test asserts the revoke reaches OpenRegister's leaveOrganisation once and answers 200 -->
- GIVEN an authenticated user who is a member of organisation A and holds the beheerder role
- AND a second user who is currently a member of organisation A
- WHEN the beheerder revokes that second user's access to organisation A
- THEN the second user MUST no longer be a member of organisation A

#### Scenario: A non-beheerder member cannot revoke another member's access

<!-- @e2e exclude covered by tests/Unit/Controller/OrganisationMembersControllerTest.php::testRevokeRefusesNonBeheerder (phpunit) — grant and revoke are API routes guarded in the controller, and the membership itself lives in OpenRegister; the test asserts the 403 and that leaveOrganisation is never called, and goes red when the guard is removed -->
- GIVEN an authenticated user who is a member of organisation A but does not hold the beheerder role
- AND a second user who is currently a member of organisation A
- WHEN the non-beheerder member attempts to revoke that second user's access
- THEN the request MUST be denied
- AND the second user MUST remain a member of organisation A

### Requirement: Granting access MUST only target an existing Nextcloud user (REQ-005)

The system MUST require the target of a grant to already exist as a
Nextcloud user, resolved server-side, and MUST refuse the grant when no such
user exists rather than creating a new account or membership placeholder.

#### Scenario: Grant to a non-existent user id is refused

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- GIVEN an authenticated beheerder of organisation A
- WHEN the beheerder attempts to grant access to a user id that does not resolve to any existing Nextcloud user
- THEN the request MUST be refused
- AND no membership change MUST occur

### Requirement: Membership mutations MUST be delegated to OpenRegister's OrganisationService, not reimplemented (REQ-006)

The system MUST perform every membership mutation (switch, grant, revoke) by
calling OpenRegister's `OrganisationService` (`setActiveOrganisation`,
`joinOrganisation`, `leaveOrganisation`) and MUST NOT maintain a separate,
parallel membership store for the same relationship.

#### Scenario: A granted user's membership is visible through OpenRegister's own membership query
<!-- @e2e exclude covered by tests/Unit/Controller/OrganisationMembersControllerTest.php::testGrantAuthorizesBeheerderAndDelegatesToOpenRegister (phpunit) — a grant is one joinOrganisation call on OpenRegister's OrganisationService, which holds the membership that getUserOrganisations reads; the controller keeps no record of its own, and the test goes red when the call is missing -->
- GIVEN a beheerder of organisation A grants a second user access to organisation A
- WHEN OpenRegister's own `getUserOrganisations` is evaluated for that second user
- THEN organisation A MUST be included in the result
- AND this MUST be true without SoftwareCatalog maintaining any separate record of the membership

