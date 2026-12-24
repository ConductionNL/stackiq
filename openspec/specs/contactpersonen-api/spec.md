---
status: done
---

# contactpersonen-api Specification

## Purpose
Provides a REST API for an organisation's contact persons, listing them with their linked Nextcloud user account details and exposing the current user's own profile. Lets administrators convert a contact into a Nextcloud user and manage that account's lifecycle — password reset, group membership, and enabling or disabling.

<!-- @e2e exclude covered by tests/Unit/Controller/ContactpersonenControllerOrganisationScopeTest.php::testOwnOrganisationIsAllowedForNonAdmin, tests/Unit/Controller/ContactpersonenControllerGetMeTest.php::testDutchContactFieldsFillProfile, tests/Unit/Controller/ContactpersonenControllerConvertToUserTest.php::testASuccessfulConvertLinksSavesAndAnswersWithTheCatalogueGroups, tests/Unit/Controller/ContactpersonenControllerAccountPathsTest.php::testGroupUpdateAddsAndRemovesOnlyCatalogueGroups and tests/Unit/Service/ContactpersoonServiceUserAccountTest.php::testEnableAndDisableSwitchTheUser (phpunit) — the endpoints are an HTTP contract with no screen of their own; the tests assert the list, profile, convert, group update and enable/disable results, and go red when a group is not added or the account is not enabled -->

## Requirements
### Requirement: The system SHALL list an organisation's contact persons with their linked user details (REQ-001)

`getContactpersonen(organisationId)`, `getContactPersonsWithUserDetailsForOrganization(organizationUuid)`, `getUserInfo(contactpersoonId)`, `getBulkUserInfo()`/`testBulkUserInfo()`, and `getMe()` MUST return contact-person records — optionally enriched with the linked Nextcloud user's account details — as JSON responses.

#### Scenario: REQ-001 case 1

<!-- @e2e exclude covered by tests/Unit/Controller/ContactpersonenControllerOrganisationScopeTest.php::testForeignRecordIsAbsentFromTheBodyWhenTheQueryDoesNotScope — the endpoint is an HTTP contract with no screen of its own; the test calls getContactpersonen and asserts the response holds exactly the organisation's own contact (count 1), and goes red when a foreign contact is returned (phpunit) -->
- WHEN `getContactpersonen(orgId)` is called
- THEN it MUST return the organisation's contact persons

#### Scenario: REQ-001 case 2

<!-- @e2e exclude covered by tests/Unit/Controller/ContactpersonenControllerGetMeTest.php::testDutchContactFieldsFillProfile — getMe has no screen of its own; the test asserts the current user's contact-person profile fields in the response (phpunit) -->
- WHEN `getMe()` is called
- THEN it MUST return the current user's contact-person profile

### Requirement: The system SHALL convert a contact person into a Nextcloud user account (REQ-002)

`convertToUser(contactpersoonId)` MUST create a Nextcloud user for the contact person (if one does not already exist) and link it back to the contact record, returning the result as a JSON response.

#### Scenario: REQ-002 case 1

<!-- @e2e exclude covered by tests/Unit/Controller/ContactpersonenControllerConvertToUserTest.php::testASuccessfulConvertLinksSavesAndAnswersWithTheCatalogueGroups — convertToUser is an HTTP contract; the test asserts the account is created, linked to the contact and saved, and goes red when the link is not saved (phpunit) -->
- WHEN `convertToUser(id)` is called for a contact without a user
- THEN a Nextcloud user MUST be created and linked to the contact

### Requirement: The system SHALL manage the lifecycle of a contact person's linked user account (REQ-003)

`changePassword(username,newPassword)`, `updateUserGroups(username,groups)`, `disableUser(contactpersoonId)`, `enableUser(contactpersoonId)`, and `getAvailableGroups()` MUST apply the requested account mutation (password reset, group membership change, enable/disable) or return the available groups, each as a JSON response.

#### Scenario: REQ-003 case 1

<!-- @e2e exclude covered by tests/Unit/Service/ContactpersoonServiceUserAccountTest.php::testEnableAndDisableSwitchTheUser — the account switch is not observable from a screen; the test asserts setEnabled(false) on the linked user and goes red when the account is not disabled (phpunit) -->
- WHEN `disableUser(id)` is called
- THEN the linked user account MUST be disabled

#### Scenario: REQ-003 case 2

<!-- @e2e exclude covered by tests/Unit/Controller/ContactpersonenControllerAccountPathsTest.php::testGroupUpdateAddsAndRemovesOnlyCatalogueGroups — updateUserGroups is an HTTP contract; the test asserts the user's catalogue group membership equals the supplied groups (phpunit) -->
- WHEN `updateUserGroups(username, groups)` is called
- THEN the user's group membership MUST be set to the supplied groups

