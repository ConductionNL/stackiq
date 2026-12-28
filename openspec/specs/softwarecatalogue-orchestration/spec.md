---
status: done
---

# stackique-orchestration Specification

## Purpose
Coordinates the cross-service reactions to contact-person, organisation, and gebruiker lifecycle events: provisioning and linking Nextcloud user accounts, maintaining group membership and beheerder roles, mirroring organisations into OpenRegister, and sending welcome emails. It also blocks, restores, and reverts account access for gebruikers and exposes helpers for generic user groups, the user-manager hierarchy, and organisation structure.

@e2e exclude PHP orchestration service backend (cross-service coordination of sync/import/export flows) — no UI surface; covered by PHPUnit service tests.

## Requirements
### Requirement: The system SHALL react to contact-person create/update/delete events (REQ-001)

`processContactpersoon`, `handleNewContact`, `handleContactUpdate`, `handleContactpersoonUpdate`, `handleContactDeletion`, `createUserForContactIfNotExists`, `updateUserGroups`, `ensureOrganizationBeheerder`, `getUserManager`, `syncContactPersonUsernamesWithOrganization`, `ensureContactPersonInOrganization`, `shouldAddContactpersoonToOrganization`, and `addContactpersoonToOrganization` MUST create/maintain the contact's Nextcloud user, group membership, beheerder role, and organisation linkage in response to contact lifecycle events.

#### Scenario: REQ-001 case 1
@e2e exclude covered by tests/Unit/Service/Stackiq/ContactPersonHandlerOrganisationMembershipTest.php testProcessingAContactWithUsernameEnsuresMembership (handleNewContact writes the contact into its organisation's users, no second account) and ContactPersonHandlerCreateUserTest.php testANewAccountIsCreatedFromTheContact (the account is created when absent); seen failing with the membership write removed
- WHEN `handleNewContact(obj)` fires
- THEN the contact's user account MUST be created if absent and linked to its organisation

#### Scenario: REQ-001 case 2
@e2e exclude covered by tests/Unit/Service/Stackiq/ContactPersonHandlerOrganisationMembershipTest.php testAddAppendsTheUserAndSavesTheOrganisation (the username is appended to the organisation's users and the organisation saved); seen failing with the append removed
- WHEN `shouldAddContactpersoonToOrganization(obj)` returns true and `addContactpersoonToOrganization(obj)` is called
- THEN the contact MUST be added to the organisation entity

### Requirement: The system SHALL react to organisation create/update/delete events and sync to OpenRegister (REQ-002)

`processOrganization`, `handleNewOrganization`, `handleOrganizationUpdate`, `OrganisationGroupCleanup::handle` (the deletion clean-up) and `createOrganisationInOpenRegister` MUST provision the organisation's group, process an active organisation's contact persons, and mirror the organisation into OpenRegister. The organisation welcome email and a separate `syncOrganizationWithOpenRegister` method are not built; the sync runs in `OrganizationSyncService`.

#### Scenario: REQ-002 case 1
@e2e exclude covered by tests/Unit/Service/Stackiq/OrganizationHandlerGroupAndContactsTest.php testHandleNewOrganisationProcessesContactsOnlyWhenActive and testHandleNewOrganisationSwallowsFailures (the group is provisioned, contact persons are processed only for an active organisation, and a failure never throws); no welcome email is sent
- WHEN `handleNewOrganization(obj)` fires
- THEN the organisation's group MUST be provisioned and, only when its assessment is active, its contact persons MUST be processed

#### Scenario: REQ-002 case 2
@e2e exclude covered by tests/Unit/Service/Stackiq/OrganizationHandlerDeletionTest.php testTheGroupOfTheDeletedOrganisationIsRemoved (the group the deleted organisation names is removed, users stay) and testAFailingRemovalIsReportedNotThrown (a failing removal never breaks the event), testAGroupSharedWithAnotherOrganisationIsKept and testAGroupIsKeptWhenSharingCannotBeChecked (a shared group stays); seen failing with the removal replaced
- WHEN `OrganisationGroupCleanup::handle(obj)` fires
- THEN the organisation's Nextcloud group MUST be removed, unless another organisation still names it or that cannot be checked, and no user account is deleted

### Requirement: The system SHALL react to gebruiker lifecycle events and manage account access (REQ-003)

A gebruiker has no account of its own in Stackiq: the Nextcloud account belongs to the contact person. `ContactpersoonService::enableUserForContactpersoon` and `disableUserForContactpersoon` MUST switch that account on and off, and `handleContactDeletion` MUST disable it instead of deleting it. The account is created, with its welcome email, by `ContactPersonHandler::createUserAccount`. `handleNewGebruiker`, `handleGebruikerUpdate`, `sendGebruikerWelcomeEmail`, `blockUserForGebruiker`, `temporarilyBlockUserForGebruiker`, `restoreUserAccessForGebruiker`, `syncUserWithRevertedContact` and `updateUserFromRevertedGebruiker` do not exist and are not promised.

#### Scenario: REQ-003 case 1
@e2e exclude covered by tests/Unit/Service/Stackiq/ContactPersonHandlerAccountsTest.php testAccountsAreEnabledAndDisabledWhenTheyExist and ContactpersoonServiceUserAccountTest.php testEnableAndDisableSwitchTheUser (the account of a contact person is enabled and disabled, and refused when it cannot be resolved)
- WHEN `enableUserForContactpersoon(id)` or `disableUserForContactpersoon(id)` is called
- THEN the linked Nextcloud account MUST be enabled or disabled, and a contact person without a username or account MUST be refused with an error

#### Scenario: REQ-003 case 2
@e2e exclude covered by tests/Unit/Service/ContactpersoonServiceUserAccountTest.php testContactDeletionDisablesTheUser and testContactDeletionWithoutAUserOnlyWarns (a deleted contact person's account is disabled, never deleted, and a missing account only warns)
- WHEN a contact person is deleted and `handleContactDeletion(obj)` fires
- THEN the linked account MUST be disabled and MUST NOT be deleted

#### Scenario: REQ-003 case 3
@e2e exclude covered by tests/Unit/Service/Stackiq/OrganisationAccountAccessTest.php testBlockingDisablesTheContactAccounts and testABeheerderStaysActive, and tests/Unit/EventListener/StackiqEventListenerContactAccountsTest.php testLeavingActiefDisablesTheContactAccounts (the organisation update event hands its contact persons to `OrganisationAccountAccess`)
- WHEN an organisation's status changes from `actief` to anything else
- THEN the Nextcloud accounts of its contact persons MUST be disabled, never deleted, and the accounts of its beheerders MUST stay enabled

#### Scenario: REQ-003 case 4
@e2e exclude covered by tests/Unit/Service/Stackiq/OrganisationAccountAccessTest.php testRestoringEnablesTheContactAccounts and tests/Unit/EventListener/StackiqEventListenerContactAccountsTest.php testReturningToActiefEnablesTheContactAccounts
- WHEN an organisation's status changes back to `actief`
- THEN the Nextcloud accounts of its contact persons MUST be enabled again

### Requirement: The system SHALL expose user-group, hierarchy and structure helpers (REQ-004)

`getGenericUserGroups`/`setGenericUserGroups`/`ensureGenericUserGroupsExist`, `getUserHierarchy(username)`, and `getOrganizationStructure(orgUuid)` MUST read/maintain the generic user groups and report the user-manager hierarchy and organisation structure.

#### Scenario: REQ-004 case 1
@e2e exclude covered by tests/Unit/Service/Stackiq/GroupHandlerGroupsGoldenTest.php testMissingGroupsAreCreated (every missing generic and role-based group is created, existing ones are kept); seen failing with the creation removed
- WHEN `ensureGenericUserGroupsExist()` is called
- THEN the generic user groups MUST be created if missing

#### Scenario: REQ-004 case 2
@e2e exclude covered by tests/Unit/Service/Stackiq/HierarchyHandlerReadsTest.php testOrganizationStructure (the structure holds the organisation, its beheerders, the primary manager and the hierarchy); seen failing with the primary manager removed
- WHEN `getOrganizationStructure(orgUuid)` is called
- THEN the organisation's structure MUST be returned

