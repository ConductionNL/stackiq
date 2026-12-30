---
status: done
---

# contactpersoon-sync Specification

## Purpose
Synchronises contact-person records into managed Nextcloud user accounts, creating, updating, and removing the linked user as contacts change and assigning group membership and the organisation beheerder role. Also lists and looks up contacts' account details (individually and in bulk) and toggles their linked accounts' enabled state.

## Requirements

### Requirement: The system SHALL process a contact person into a managed Nextcloud user (REQ-001)

`processContactpersoon(contactpersoonObject,isUpdate)` MUST create or update the linked Nextcloud user from the contact record; `handleContactpersoonUpdate(new,old)` MUST reconcile changes; `handleContactDeletion(contactObject)` MUST handle removal. `updateUserGroups(contact,username)` and `ensureOrganizationBeheerder(contact,username)` MUST set group membership / beheerder role. `getUserManager(username)` MUST resolve the user's configured manager.

#### Scenario: REQ-001 case 1
<!-- @e2e exclude covered by tests/Unit/Service/ContactpersoonProcessTest.php::testAContactOfAnActiveOrganisationGetsAnAccount (phpunit) — the account is created, linked to the organisation and owns the contact object -->
- WHEN `processContactpersoon(obj, false)` is called for a new contact
- THEN a linked user MUST be created and configured

#### Scenario: REQ-001 case 2
<!-- @e2e exclude covered by tests/Unit/Service/ContactpersoonProcessTest.php::testAnExistingAccountIsRefreshedAndItsUsernameWrittenBack (phpunit) — ensureOrganizationBeheerder is called once with the contact and its username -->
- WHEN `ensureOrganizationBeheerder(obj, username)` is called
- THEN the user MUST be granted the organisation beheerder role

### Requirement: The system SHALL list and look up contact persons' user details and toggle their accounts (REQ-002)

`getContactPersonsForOrganization(orgUuid)` and `getContactPersonsWithUserDetailsForOrganization(orgUuid)` MUST list an organisation's contacts (the latter enriched with account details); `getBulkUserInfo(ids)` MUST batch-resolve account details; `enableUserForContactpersoon(id)` / `disableUserForContactpersoon(id)` MUST toggle the linked account's enabled state.

#### Scenario: REQ-002 case 1
<!-- @e2e exclude covered by tests/Unit/Service/ContactpersoonUserDetailsGoldenTest.php::testUserDetailsAreSplicedIntoEachContactPerson (phpunit) — each contact is returned with its account details -->
- WHEN `getContactPersonsWithUserDetailsForOrganization(orgUuid)` is called
- THEN each contact MUST be returned with its linked account details

#### Scenario: REQ-002 case 2
<!-- @e2e exclude covered by tests/Unit/Service/ContactpersoonServiceUserAccountTest.php::testEnableAndDisableSwitchTheUser (phpunit) — disabling switches the linked account off -->
- WHEN `disableUserForContactpersoon(id)` is called
- THEN the linked account MUST be disabled

### Requirement: The system SHALL only accept a contact person from someone who may add members to its organisation (REQ-003)
The contact sync turns a contact person into an account in the contact's organisation, resets the role group of an existing account named by its e-mail address, and writes names and e-mail address to the account named by `username`. A create, or an update that changes any of `organisation`, `organization`, `email`, `e-mailadres` or `username`, SHALL be refused unless the caller is an administrator, or a member of the contact's OpenRegister organisation in `gebruik-beheerder` or `aanbod-beheerder`. Every one of these keys SHALL be checked on its own, and a contact whose two organisation keys or two e-mail keys hold different values SHALL be refused. A contact person SHALL NOT name an existing account other than the caller's own, in its e-mail keys or in `username`, unless that account already belongs to the contact's organisation, and `username` only when it is the caller's own account. A member MAY change the e-mail address of their own contact person in the same organisation. A contact for an organisation that has no OpenRegister organisation yet (a registration under review) is accepted when it names no existing account. Only the writes stackiq's own contact sync job and contact migration mark as system writes are not checked; other command line writes are.

@e2e exclude Enforced in an OpenRegister pre-save listener; tests/Unit/EventListener/ContactPersonOrganisationListenerTest.php drives it with the real guard.

#### Scenario: REQ-003 another organisation
<!-- @e2e exclude covered by tests/Unit/EventListener/ContactPersonOrganisationListenerTest.php::testASignedInUserOutsideTheOrganisationCannotAddAnAccountToIt (phpunit) — the pre-save listener stops the create with an error, so the save and the account sync never run -->
- GIVEN a signed-in user who is not a member of organisation X
- WHEN they create a contact person for organisation X
- THEN the create MUST be refused and no account is made

#### Scenario: REQ-003 an existing account
<!-- @e2e exclude covered by tests/Unit/EventListener/ContactPersonOrganisationListenerTest.php::testAContactCannotNameAnExistingAccountOfAnotherOrganisation (phpunit) — a member manager of X naming an account of organisation A is stopped before the save, so the account's groups are never reset -->
- GIVEN an existing account that belongs to organisation A
- WHEN a member manager of organisation X creates a contact person for X with that account's e-mail address
- THEN the create MUST be refused and the account's groups are left alone

#### Scenario: REQ-003 own organisation
<!-- @e2e exclude covered by tests/Unit/EventListener/ContactPersonOrganisationListenerTest.php::testAMemberManagerAddsAContactToTheOwnOrganisation (phpunit) — the listener lets the create through with no errors -->
- GIVEN a member of organisation X in `gebruik-beheerder`
- WHEN they create a contact person for X with a new e-mail address
- THEN the create MUST be accepted

### Requirement: Converting a contact person takes the email address from its linked Nextcloud contact

When a contact person is turned into a user account, manually or automatically, stackiq SHALL read the email address from the Nextcloud contact its `contactsUid` names. The account SHALL get the role group that matches the organisation's type.

#### Scenario: A contact made with the current form becomes a user
<!-- @e2e exclude covered in part by tests/Unit/Controller/ContactpersonenControllerConvertToUserTest.php::testTheLinkedContactsEmailIsValidated and ::testASuccessfulConvertLinksSavesAndAnswersWithTheCatalogueGroups, and tests/Unit/Service/Stackiq/ContactPersonHandlerRoleMappingTest.php::testANewContactGetsTheRoleGroupOfTheirOrganisationType (phpunit): converting a contact whose `contactsUid` names a Nextcloud contact validates the linked contact's current address (not the stale one on the record), creates the account, links it and derives the groups, and a contact of a Supplier organisation gets the aanbod-beheerder role group through the real handler. The account creation itself is mocked in the controller tests, so no test creates a real Nextcloud account for anna@leverancier.nl -->

- **GIVEN** a contact person of a supplier whose `contactsUid` names a Nextcloud contact with email anna@leverancier.nl
- **WHEN** a beheerder chooses Convert to user
- **THEN** a Nextcloud account exists for anna@leverancier.nl
- **AND** the account is in the role group for suppliers

#### Scenario: A contact without an email address is reported

<!-- @e2e exclude covered by tests/Unit/Controller/ContactpersonenControllerConvertToUserTest.php::testALinkedContactWithoutAnEmailAddressIsReportedAndNoAccountIsCreated (phpunit), tests/Unit/Service/Stackiq/ContactPersonHandlerAccountsTest.php (the empty address message) and tests/Unit/Service/ContactpersoonServiceTest.php::testAContactWithoutAnAddressIsNotConverted (phpunit) — the test converts a contact whose linked Nextcloud contact has no address through the real address resolver and asserts the 400 with the no-address message, and that no account or record write happens -->

- **GIVEN** a contact person whose linked contact has no email address
- **WHEN** a beheerder chooses Convert to user
- **THEN** stackiq answers with a message that the contact has no email address
- **AND** no account is created

### Requirement: A changed account e-mail address SHALL reach the user's contact person (REQ-004)

When Nextcloud dispatches `OCP\User\Events\UserChangedEvent` with feature
`eMailAddress`, the system SHALL store the new address in `e-mailadres` on the
contact person of that account. It SHALL keep every other field of the contact
person.

The contact person SHALL be found by `username` equal to the account's user id,
scoped to the user's organisation. Without a match the system SHALL try, in
order, the previous address, the current address and the user id as an e-mail
address, and SHALL backfill `username` on the contact person it finds that way.

Any other feature, except `displayName` (REQ-005), SHALL be ignored before a service is resolved. A failure
SHALL be logged and SHALL NOT fail the account change.

#### Scenario: The contact person found by username gets the new address
<!-- @e2e exclude covered by tests/Unit/EventListener/UserChangedContactSyncListenerTest.php::testANewAddressIsPatchedOntoTheContactFoundByUsername (phpunit) — the contact found by username gets the new address -->

- **GIVEN** a contact person with `username` `alice` and `e-mailadres` `old@example.com`
- **WHEN** alice's account address changes to `new@example.com`
- **THEN** the contact person's `e-mailadres` is `new@example.com`
- **AND** its other fields are unchanged

#### Scenario: The e-mail fallback finds the contact person by the previous address
<!-- @e2e exclude covered by tests/Unit/EventListener/UserChangedContactSyncListenerTest.php::testTheEmailFallbackFindsTheContactByThePreviousAddress (phpunit) — the previous address finds the contact -->

- **GIVEN** a contact person without a `username` and with `e-mailadres` `OLD@example.com`
- **WHEN** alice's account address changes from `old@example.com` to `new@example.com`
- **THEN** that contact person's `e-mailadres` is `new@example.com`
- **AND** its `username` is `alice`

#### Scenario: Another account change is ignored
<!-- @e2e exclude covered by tests/Unit/EventListener/UserChangedContactSyncListenerTest.php::testAnUnmappedFeatureResolvesNothing and tests/Unit/EventListener/UserChangedContactSyncListenerTest.php::testAnotherEventIsIgnored (phpunit) — quota, enabled state, managers and avatar changes read and write nothing -->

- **GIVEN** any contact person
- **WHEN** an account's quota, enabled state, managers or avatar changes
- **THEN** no contact person is read or written

#### Scenario: A missing OpenRegister does not fail the account change
<!-- @e2e exclude covered by tests/Unit/EventListener/UserChangedContactSyncListenerTest.php::testAMissingOpenRegisterIsLoggedNotThrown (phpunit) — the failure is logged as an error and the change completes -->

- **GIVEN** OpenRegister's object service cannot be resolved
- **WHEN** an account address changes
- **THEN** the failure is logged as an error
- **AND** the account change completes

### Requirement: A changed account e-mail address or display name SHALL reach the linked contact card (REQ-005)

When Nextcloud dispatches `OCP\User\Events\UserChangedEvent` with feature
`eMailAddress` or `displayName`, the system SHALL find the contact person of
that account as REQ-004 describes and SHALL write the new value to the
Nextcloud contact card the contact person links by `contactsUid`: the e-mail
address to `EMAIL`, the display name to `FN`.

On `EMAIL` the system SHALL replace the previous address and keep its type,
SHALL keep every other address of the card, and SHALL put the new address first
when the card does not carry the previous one. An empty display name SHALL
leave `FN` unchanged.

The system SHALL write the card only in an address book the acting user may
update, and SHALL NOT write a card of the local system address book. The system
SHALL keep updating the legacy `e-mailadres` field while it is read as a
fallback. A display name change SHALL NOT write the contact person record. A
failing card update SHALL be logged and SHALL NOT stop the legacy field update
or fail the account change.

#### Scenario: A new address replaces the previous one on the linked card
<!-- @e2e exclude covered by tests/Unit/EventListener/UserChangedContactSyncListenerTest.php::testANewAddressReachesTheLinkedContactCard (phpunit) — the card gets the new address and the legacy field is still patched -->

- **GIVEN** a contact person of alice with `contactsUid` `c-1`
- **AND** card `c-1` carries `old@example.com` as a work address and `home@example.com`
- **WHEN** alice's account address changes from `old@example.com` to `new@example.com`
- **THEN** card `c-1` carries `new@example.com` as a work address and `home@example.com`
- **AND** the contact person's `e-mailadres` is `new@example.com`

#### Scenario: A new display name becomes the card's name
<!-- @e2e exclude covered by tests/Unit/EventListener/UserChangedContactSyncListenerTest.php::testANewDisplayNameReachesTheLinkedContactCardOnly (phpunit) — the card FN becomes the new display name -->

- **GIVEN** a contact person of alice with `contactsUid` `c-1`
- **WHEN** alice's display name changes from `Alice` to `Alice Doe`
- **THEN** the `FN` of card `c-1` is `Alice Doe`
- **AND** the contact person record is not written

#### Scenario: A contact person without a linked card keeps the legacy update
<!-- @e2e exclude covered by tests/Unit/EventListener/UserChangedContactSyncListenerTest.php::testWithoutALinkedCardOnlyTheLegacyFieldIsPatched (phpunit) — no card service is resolved and no card is written; the test goes red when the linked-card check flips -->

- **GIVEN** a contact person of alice without `contactsUid`
- **WHEN** alice's account address changes to `new@example.com`
- **THEN** no contact card is written
- **AND** the contact person's `e-mailadres` is `new@example.com`

#### Scenario: A card the user may not update is left alone
<!-- @e2e exclude covered by tests/Unit/Service/ContactCardUpdaterTest.php::testAReadOnlyAddressBookIsNotWritten (phpunit) — a card in a read-only address book is not written; the test goes red when the update-permission check flips -->

- **GIVEN** card `c-1` sits in the local system address book or in an address book the acting user may only read
- **WHEN** alice's account address changes
- **THEN** card `c-1` is not written

#### Scenario: A failing card update does not fail the account change
<!-- @e2e exclude covered by tests/Unit/EventListener/UserChangedContactSyncListenerTest.php::testAFailingCardUpdateIsLoggedAndTheLegacyFieldStillPatched (phpunit) — a warning is logged and the account change completes -->

- **GIVEN** the card update throws
- **WHEN** alice's account address changes
- **THEN** a warning is logged
- **AND** the contact person's `e-mailadres` is still updated
- **AND** the account change completes
