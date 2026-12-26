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
- GIVEN `objectData['id']` is null or empty string
- WHEN `createOrganisationInOpenRegister(objectData)` is called
- THEN it MUST log an error and return `null`
- AND it MUST NOT invoke OpenRegister

#### Scenario: OpenRegister disabled returns null
- GIVEN the OpenRegister app is not enabled for the user
- WHEN `createOrganisationInOpenRegister(['id' => 'uuid-1', 'naam' => 'Org'])` is called
- THEN it MUST return `null`
- AND it MUST log an error referencing OrganisationService unavailability

#### Scenario: Successful creation returns entity
- GIVEN OpenRegister is enabled and `OrganisationService::createOrganisation` succeeds
- WHEN the public method is called with valid data
- THEN the returned value MUST be the `OCA\OpenRegister\Db\Organisation` entity
- AND the call to `createOrganisation` MUST pass `addCurrentUser: false` and the original SC UUID

### Requirement: The system SHALL update the active flag of an OpenRegister organisation from a SoftwareCatalog status (REQ-002)

`updateOrganizationStatus(organizationUuid, objectData)` MUST find the OpenRegister `Organisation` by SC UUID via `OrganisationMapper::findByUuid`, map `objectData['beoordeling']` (default `'actief'`) through `mapStatus` to a boolean, call `setActive` + `save`. On success it MUST return `true`; on any exception it MUST log + return `false` (never propagate).

`mapStatus(status)` MUST normalise its input (lowercase + trim) and return: `true` for `actief` / `active`; `false` for `inactief` / `inactive` / `deactief`; `false` for `merged` (the organisation-merge tombstone status — a merged-away organisation MUST NOT be reported as active); `true` for any other unrecognised value (default-active for unknown statuses).

#### Scenario: Active status maps to true
- WHEN `mapStatus('Actief')` is called
- THEN the return value MUST be `true`
- @e2e exclude backend status mapping, no UI; covered by tests/Unit/Service/OrganisatieServiceMapStatusMergeTest.php::testMapStatusExistingValuesUnchanged (phpunit), which maps `Active`

#### Scenario: Inactive variants map to false
- WHEN `mapStatus(' inactief ')` is called
- THEN the return value MUST be `false`
- AND `mapStatus('deactief')` MUST also return `false`
- @e2e exclude backend status mapping, no UI; covered by tests/Unit/Service/OrganisatieServiceMapStatusMergeTest.php::testMapStatusExistingValuesUnchanged (phpunit)

#### Scenario: Merged (tombstoned) status maps to false
- WHEN `mapStatus('merged')` is called
- THEN the return value MUST be `false`
- @e2e exclude backend status mapping, no UI; covered by tests/Unit/Service/OrganisatieServiceMapStatusMergeTest.php::testMapStatusMergedReturnsFalse (phpunit)

#### Scenario: Unknown status defaults to active
- WHEN `mapStatus('pending')` is called
- THEN the return value MUST be `true`
- @e2e exclude backend status mapping, no UI; covered by tests/Unit/Service/OrganisatieServiceMapStatusMergeTest.php::testMapStatusExistingValuesUnchanged (phpunit)

#### Scenario: Update success
- GIVEN an organisation exists in OR with the supplied UUID
- WHEN `updateOrganizationStatus('uuid-1', ['beoordeling' => 'inactief'])` is called
- THEN the OR organisation's `active` flag MUST be `false` after the call
- AND the method MUST return `true`
- @e2e exclude backend status update, no UI; covered by tests/Unit/Service/OrganisatieServiceStatusAndLinkTest.php::testStatusUpdateSucceeds (phpunit), which sets an organisation inactive through `updateOrganizationStatus` and asserts `true` and `active` false

#### Scenario: Tombstoning via merge also deactivates the OR entity
- GIVEN an organisation exists in OR with the supplied UUID
- WHEN `updateOrganizationStatus('uuid-1', ['beoordeling' => 'merged'])` is called (as part of `organisation-merge` tombstoning the source)
- THEN the OR organisation's `active` flag MUST be `false` after the call
- AND the method MUST return `true`
- @e2e exclude backend status update, no UI; covered by tests/Unit/Service/OrganisatieServiceMapStatusMergeTest.php::testUpdateOrganizationStatusSamengevoegdDeactivatesOrEntity (phpunit)

### Requirement: The system SHALL map SoftwareCatalog organisation data to the OpenRegister payload shape (REQ-003)

`mapOrganizationDataForOpenRegister(objectData)` MUST return an associative array with keys `naam`, `type`, `website`, `active`, `contactpersonen`, `deelnemers`. The `naam` MUST be resolved from `objectData['naam']` then `objectData['name']`, falling back to `Organisation <first-8-chars-of-id>` when both are missing or equal to `Unknown`. The `active` field MUST be the result of `mapStatus(status ?? beoordeling ?? 'actief')`.

#### Scenario: Naam fallback uses id prefix
- GIVEN `objectData = { id: 'abc12345-xxxx-...' }` with no `naam` or `name`
- WHEN `mapOrganizationDataForOpenRegister` is called
- THEN the returned `naam` MUST equal `"Organisation abc12345"`

#### Scenario: Naam prefers naam over name
- GIVEN `objectData = { naam: 'Org NL', name: 'Org EN', id: 'x' }`
- WHEN the method is called
- THEN the returned `naam` MUST equal `'Org NL'`

### Requirement: The system SHALL add users to an OpenRegister organisation and notify each one (REQ-004)

`addUsersToOrganization(organizationUuid, usernames)` MUST find the OR `Organisation` by SC UUID, merge the new usernames into the existing `users` array (dedup via `array_unique`), persist via `OrganisationMapper::save`, and for each supplied username call `SymfonyEmailService::sendUserUpdateEmail` with the user's `{username, email, name}` + the organisation's `jsonSerialize()`. On success it MUST return `true`; on any exception it MUST log + return `false` (never propagate).

#### Scenario: User assignment merges and dedups
- GIVEN the OR organisation already has users `['alice']`
- WHEN `addUsersToOrganization('uuid', ['bob', 'alice'])` is called
- THEN the OR organisation's `users` MUST equal `['alice', 'bob']` (order preserved, dedup applied)
- AND `setUsers` + `save` MUST be called

#### Scenario: Notification is sent per new user
- GIVEN the merge produced 2 new usernames
- WHEN the method runs
- THEN `sendUserUpdateEmail` MUST be invoked once per supplied username with the user payload

### Requirement: The system SHALL list the usernames of the Nextcloud admin group (REQ-005)

`getAdminGroupUsernames()` MUST resolve the `admin` group via `IGroupManager::get('admin')`, return the UID of every user in the group as a flat array of strings. If the admin group cannot be found OR if any exception is thrown, it MUST return `[]` (never propagate).

#### Scenario: Admin group resolved
- GIVEN the `admin` group exists with members `[admin1, admin2]`
- WHEN `getAdminGroupUsernames()` is called
- THEN the returned array MUST equal `['admin1', 'admin2']`
- @e2e exclude backend group lookup, no UI; covered by tests/Unit/Service/OrganisatieServiceStatusAndLinkTest.php::testAdminGroupUsernames (phpunit)

#### Scenario: Admin group missing returns empty
- GIVEN `IGroupManager::get('admin')` returns `null`
- WHEN `getAdminGroupUsernames()` is called
- THEN the returned array MUST equal `[]`
- @e2e exclude backend group lookup, no UI; covered by tests/Unit/Service/OrganisatieServiceStatusAndLinkTest.php::testAdminGroupUsernames (phpunit), whose second call finds no admin group and returns `[]`

### Requirement: New organisations MUST inherit a parent linkage from the active organisation
When a user with an active organisation creates a new organisation via `OrganisatieService`, the new organisation's `parent` MUST be set to the active organisation's uuid, and the creating user MUST retain read/write access to the newly created organisation.
This restores hierarchy modelling (gemeente/samenwerkingsverband, moederorganisatie/deelnemende partij) that was disabled by a prior RBAC-related hotfix.

#### Scenario: Organisation created while another organisation is active
- GIVEN a user whose active organisation is A
- WHEN the user creates a new organisation B via the stackiq
  organisation-creation flow
- THEN B's `parent` MUST equal A's uuid
- AND the creating user MUST be able to read and write B immediately after
  creation (no access regression)

#### Scenario: Organisation created with no active organisation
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
