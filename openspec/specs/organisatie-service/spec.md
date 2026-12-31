---
status: done
---

# organisatie-service Specification

## Purpose
Provides the backend service that maps SoftwareCatalog organisation data into OpenRegister organisation entities and keeps them in sync: it creates entities, updates their active flag from a SoftwareCatalog status, and maps the payload shape with name fallbacks. It also assigns Nextcloud users to an organisation with per-user notification emails and resolves the members of the admin group, failing safe by logging and returning null/false rather than propagating exceptions.

@e2e exclude covered by tests/Unit/Service/OrganisatieServiceParentHierarchyTest.php::testLinkParentOrganisationSetsParentAndPersists and ::testSelfParentIsNotLinked, and tests/Unit/Service/OrganisatieServiceCreateGoldenTest.php (phpunit) — PHP OrganisatieService backend (OpenRegister entity create/update/map/sync), no UI surface.
## Requirements
### Requirement: The system SHALL create an OpenRegister organisation entity from SoftwareCatalog object data (REQ-001)

`createOrganisationInOpenRegister(objectData)` MUST require a non-empty `objectData['id']` (logs error + returns `null` otherwise). It MUST map the input to OpenRegister format via `mapOrganizationDataForOpenRegister`, lookup `OrganisationService` from the OpenRegister app (returning `null` if the app is not enabled), and call `OrganisationService::createOrganisation` with `addCurrentUser: false` and the original SC UUID. On success it MUST return the created `Organisation` entity; on any exception it MUST log + return `null` (never propagate).

#### Scenario: Missing id is rejected
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceCreateGoldenTest.php::testCreateMatchesGolden 'no id', 'empty id' and 'zero id' (phpunit) — each returns null after one error line and the recorded trace holds no app check, container lookup or OpenRegister call; the test goes red when the id guard moves after the OpenRegister lookup -->
- GIVEN `objectData['id']` is null or empty string
- WHEN `createOrganisationInOpenRegister(objectData)` is called
- THEN it MUST log an error and return `null`
- AND it MUST NOT invoke OpenRegister

#### Scenario: OpenRegister disabled returns null
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceCreateGoldenTest.php::testCreateMatchesGolden 'openregister off' (phpunit) — with OpenRegister not enabled for the user the result is null and the trace ends on the error 'OrganisationService not available'; the test goes red when the service is fetched anyway -->
- GIVEN the OpenRegister app is not enabled for the user
- WHEN `createOrganisationInOpenRegister(['id' => 'uuid-1', 'naam' => 'Org'])` is called
- THEN it MUST return `null`
- AND it MUST log an error referencing OrganisationService unavailability

#### Scenario: Successful creation returns entity
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceCreateGoldenTest.php::testCreateMatchesGolden 'created' (phpunit) — the created OpenRegister organisation is returned, and the recorded createOrganisation call carries addCurrentUser false and the original uuid; the test goes red when either argument changes -->
- GIVEN OpenRegister is enabled and `OrganisationService::createOrganisation` succeeds
- WHEN the public method is called with valid data
- THEN the returned value MUST be the `OCA\OpenRegister\Db\Organisation` entity
- AND the call to `createOrganisation` MUST pass `addCurrentUser: false` and the original SC UUID

### Requirement: The system SHALL update the active flag of an OpenRegister organisation from a SoftwareCatalog status (REQ-002)

`updateOrganizationStatus(organizationUuid, objectData)` MUST find the OpenRegister `Organisation` by SC UUID via `OrganisationMapper::findByUuid`, map `objectData['beoordeling']` (default `'actief'`) through `mapStatus` to a boolean, call `setActive` + `save`. On success it MUST return `true`; on any exception it MUST log + return `false` (never propagate).

`mapStatus(status)` MUST normalise its input (lowercase + trim) and return: `true` for `actief` / `active`; `false` for `inactief` / `inactive` / `deactief`; `false` for `merged` (the organisation-merge tombstone status — a merged-away organisation MUST NOT be reported as active); `true` for any other unrecognised value (default-active for unknown statuses).

#### Scenario: Active status maps to true
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceMapStatusMergeTest.php::testMapStatusExistingValuesUnchanged (phpunit) — mapStatus is a private pure function with no screen of its own; the test asserts that 'Actief' and 'Active' map to true. Because an unknown status also defaults to true, this assertion alone cannot tell the actief branch from the default; the inactief and deactief assertions in the same test are the ones that go red when the normalisation or the match list breaks -->
- WHEN `mapStatus('Actief')` is called
- THEN the return value MUST be `true`

#### Scenario: Inactive variants map to false
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceMapStatusMergeTest.php::testMapStatusExistingValuesUnchanged (phpunit) — mapStatus is a private pure function with no screen of its own; the test asserts the padded inactief and deactief both map to false, and goes red when deactief is dropped from the false arm -->
- WHEN `mapStatus(' inactief ')` is called
- THEN the return value MUST be `false`
- AND `mapStatus('deactief')` MUST also return `false`

#### Scenario: Merged (tombstoned) status maps to false
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceMapStatusMergeTest.php::testMapStatusMergedReturnsFalse (phpunit) — mapStatus is a private pure function with no screen of its own; the test asserts merged maps to false, and goes red when the merged arm is changed to true -->
- WHEN `mapStatus('merged')` is called
- THEN the return value MUST be `false`

#### Scenario: Unknown status defaults to active
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceMapStatusMergeTest.php::testMapStatusExistingValuesUnchanged (phpunit) — mapStatus is a private pure function with no screen of its own; the test asserts an unrecognised status maps to true, and goes red when the default arm is changed to false -->
- WHEN `mapStatus('pending')` is called
- THEN the return value MUST be `true`

#### Scenario: Update success
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceStatusAndLinkTest.php::testStatusUpdateSucceeds (phpunit) — the update writes an OpenRegister organisation entity that no screen shows; the test asserts the entity becomes inactive and the call returns true, and goes red when the active flag is no longer set -->
- GIVEN an organisation exists in OR with the supplied UUID
- WHEN `updateOrganizationStatus('uuid-1', ['beoordeling' => 'inactief'])` is called
- THEN the OR organisation's `active` flag MUST be `false` after the call
- AND the method MUST return `true`

#### Scenario: Tombstoning via merge also deactivates the OR entity
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceMapStatusMergeTest.php::testUpdateOrganizationStatusSamengevoegdDeactivatesOrEntity (phpunit) — the update writes an OpenRegister organisation entity that no screen shows; the test asserts the merged status deactivates it and the call saves it, and goes red when merged maps to active -->
- GIVEN an organisation exists in OR with the supplied UUID
- WHEN `updateOrganizationStatus('uuid-1', ['beoordeling' => 'merged'])` is called (as part of `organisation-merge` tombstoning the source)
- THEN the OR organisation's `active` flag MUST be `false` after the call
- AND the method MUST return `true`

### Requirement: The system SHALL map SoftwareCatalog organisation data to the OpenRegister payload shape (REQ-003)

`mapOrganizationDataForOpenRegister(objectData)` MUST return an associative array with keys `naam`, `type`, `website`, `active`, `contactpersonen`, `deelnemers`. The `naam` MUST be resolved from `objectData['name']` first (so no existing organisation's slug moves), then `objectData['naam']` when `name` is empty or `Unknown`, falling back to `Organisation <first-8-chars-of-id>` when both are missing or equal to `Unknown`. The `active` field MUST be the result of `mapStatus(status ?? beoordeling ?? 'actief')`.

#### Scenario: Naam fallback uses id prefix
<!-- @e2e exclude covered by tests/Unit/Service/OrganisationSlugTest.php::testTheNameOpenRegisterReceives 'no name', 'empty name' and 'named Unknown' (phpunit) — the name OpenRegister receives is 'Organisation ' plus the first eight characters of the id; the test goes red when the prefix length or the fallback changes -->
- GIVEN `objectData = { id: 'abc12345-xxxx-...' }` with no `naam` or `name`
- WHEN `mapOrganizationDataForOpenRegister` is called
- THEN the returned `naam` MUST equal `"Organisation abc12345"`

#### Scenario: Name wins, naam fills in
@e2e exclude covered by tests/Unit/Service/OrganisationSlugTest.php::testTheNameOpenRegisterReceives (phpunit, data cases `name wins over naam`, `naam when name is empty`, `naam when name is missing` and `naam when name is Unknown`)
- GIVEN `objectData = { naam: 'Org NL', name: 'Org EN', id: 'x' }`
- WHEN the method is called
- THEN the returned `naam` MUST equal `'Org EN'`, so no existing organisation's slug moves

#### Scenario: Naam is used when name is empty
- GIVEN `objectData = { naam: 'Org NL', name: '', id: 'x' }` (or `name` missing or `Unknown`)
- WHEN the method is called
- THEN the returned `naam` MUST equal `'Org NL'`, and only when both are empty is the `Organisation <id prefix>` fallback used

_Tested by `tests/Unit/Service/OrganisationSlugTest.php::testTheNameOpenRegisterReceives`._

### Requirement: The system SHALL add users to an OpenRegister organisation and notify each one (REQ-004)

`addUsersToOrganization(organizationUuid, usernames)` MUST find the OR `Organisation` by SC UUID, merge the new usernames into the existing `users` array (dedup via `array_unique`), persist via `OrganisationMapper::save`, and for each supplied username call `SymfonyEmailService::sendUserUpdateEmail` with the user's `{username, email, name}` + the organisation's `jsonSerialize()`. On success it MUST return `true`; on any exception it MUST log + return `false` (never propagate).

#### Scenario: User assignment merges and dedups
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceAddUsersGoldenTest.php::testAddUsersMatchesGolden 'new users' and 'overlap' (phpunit) — the recorded setUsers call holds the existing users first and every new user once, followed by save; the test goes red when the merge drops the existing users or keeps a duplicate -->
- GIVEN the OR organisation already has users `['alice']`
- WHEN `addUsersToOrganization('uuid', ['bob', 'alice'])` is called
- THEN the OR organisation's `users` MUST equal `['alice', 'bob']` (order preserved, dedup applied)
- AND `setUsers` + `save` MUST be called

#### Scenario: Notification is sent per new user
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceAddUsersGoldenTest.php::testAddUsersMatchesGolden 'new users' (phpunit) — two supplied users give two recorded sendUserUpdateEmail calls, each with that user's name and address; the test goes red when a supplied user is skipped -->
- GIVEN the merge produced 2 new usernames
- WHEN the method runs
- THEN `sendUserUpdateEmail` MUST be invoked once per supplied username with the user payload

### Requirement: The system SHALL list the usernames of the Nextcloud admin group (REQ-005)

`getAdminGroupUsernames()` MUST resolve the `admin` group via `IGroupManager::get('admin')`, return the UID of every user in the group as a flat array of strings. If the admin group cannot be found OR if any exception is thrown, it MUST return `[]` (never propagate).

#### Scenario: Admin group resolved
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceStatusAndLinkTest.php::testAdminGroupUsernames (phpunit) — the admin usernames feed a notification and no screen lists them; the test asserts the members' uids come back in order -->
- GIVEN the `admin` group exists with members `[admin1, admin2]`
- WHEN `getAdminGroupUsernames()` is called
- THEN the returned array MUST equal `['admin1', 'admin2']`

#### Scenario: Admin group missing returns empty
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceStatusAndLinkTest.php::testAdminGroupUsernames (phpunit) — a missing admin group cannot be induced from a browser session; the test asserts an empty list for a missing group, and goes red when the missing-group branch returns anything else -->
- GIVEN `IGroupManager::get('admin')` returns `null`
- WHEN `getAdminGroupUsernames()` is called
- THEN the returned array MUST equal `[]`

### Requirement: New organisations MUST inherit a parent linkage from the active organisation
When a user with an active organisation creates a new organisation via `OrganisatieService`, the new organisation's `parent` MUST be set to the active organisation's uuid, and the creating user MUST retain read/write access to the newly created organisation.
This restores hierarchy modelling (gemeente/samenwerkingsverband, moederorganisatie/deelnemende partij) that was disabled by a prior RBAC-related hotfix.

#### Scenario: Organisation created while another organisation is active
@e2e exclude covered in part by tests/Unit/Service/OrganisatieServiceParentLinkCreateTest.php::testAChildIsLinkedToTheActiveOrganisation (phpunit: the child's `parent` is the active organisation's uuid and is saved; that the creator can read and write the child right after needs the OpenRegister access rules and a live instance)
- GIVEN a user whose active organisation is A
- WHEN the user creates a new organisation B via the stackiq
  organisation-creation flow
- THEN B's `parent` MUST equal A's uuid
- AND the creating user MUST be able to read and write B immediately after
  creation (no access regression)

#### Scenario: Organisation created with no active organisation
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceCreateGoldenTest.php::testCreateMatchesGolden 'created' (phpunit) — with no active organisation the recorded trace logs parentOrganisation null and holds no parent link or extra save, so the organisation stays a root; tests/Unit/Service/OrganisatieServiceParentLinkCreateTest.php::testAChildIsLinkedToTheActiveOrganisation shows the linked case, so the pair goes red when the link is made or skipped in the wrong case -->
- GIVEN a user with no active organisation set
- WHEN the user creates a new organisation C
- THEN C's `parent` MUST be null (root organisation), unchanged from current
  behaviour

#### Scenario: Parent assignment that would break creator access is rejected, not silently applied
- GIVEN the create-then-link fix path (design.md option B) is in effect
- WHEN setting `parent` on a newly created organisation would remove the
  creating user's access to it
- THEN the parent assignment MUST be rolled back (organisation stays a root
  organisation)
- AND the creation call MUST surface an error/warning rather than silently
  returning a now-inaccessible organisation
