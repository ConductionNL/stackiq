## MODIFIED Requirements

### Requirement: The system SHALL add users to an OpenRegister organisation and notify each one (REQ-004)

`addUsersToOrganization(organizationUuid, usernames)` MUST find the OR `Organisation` by SC UUID, keep only the supplied usernames that belong to an existing Nextcloud user (logging a warning for each one that does not), merge those into the existing `users` array without duplicates and as a list (re-indexed after `array_unique`), and persist via `OrganisationMapper::save` before any mail is sent. It MUST then call `SymfonyEmailService::sendUserUpdateEmail` once for each added user with the user's `{username, email, name}` + the organisation's `jsonSerialize()`; a failing mail MUST be logged as a warning for that user and MUST NOT stop the other mails or undo the save. On success it MUST return `true`; when finding or saving the organisation throws, it MUST log + return `false` (never propagate).

#### Scenario: User assignment merges and dedups
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceAddUsersGoldenTest.php::testAddUsersMatchesGolden 'new users' and 'overlap' (phpunit) — the recorded setUsers call holds the existing users first and every new user once, as a list, followed by save; the test goes red when a duplicate is kept or the keys are not re-indexed -->
- GIVEN the OR organisation already has users `['anne', 'bob']`
- WHEN `addUsersToOrganization('uuid', ['bob', 'dirk', 'dirk'])` is called
- THEN the OR organisation's `users` MUST equal `['anne', 'bob', 'dirk']` (order preserved, dedup applied, a list)
- AND `setUsers` + `save` MUST be called

#### Scenario: Notification is sent per new user
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceAddUsersGoldenTest.php::testAddUsersMatchesGolden 'new users' and 'overlap' (phpunit) — every added user gets one recorded sendUserUpdateEmail call after the save, also when the username was supplied twice; the test goes red when a mail is sent before the save -->
- GIVEN the merge added 2 users
- WHEN the method runs
- THEN `sendUserUpdateEmail` MUST be invoked once per added user with the user payload, after `save`

#### Scenario: An unknown username is left out
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceAddUsersGoldenTest.php::testAddUsersMatchesGolden 'unknown user' (phpunit) — the unknown username is logged as a warning, the known one is saved and mailed, and the result is true; the test goes red when the unknown username is saved or an error escapes -->
- GIVEN a supplied username that no Nextcloud user has
- WHEN `addUsersToOrganization` is called with it and a known username
- THEN the known user MUST be added and mailed
- AND the unknown username MUST NOT be added, a warning MUST be logged, and no error MUST escape

#### Scenario: A failing mail does not lose the added users
<!-- @e2e exclude covered by tests/Unit/Service/OrganisatieServiceAddUsersGoldenTest.php::testAddUsersMatchesGolden 'mail fails' (phpunit) — the users are saved before the mails, the failing mail is logged as a warning for that user, and the result is true; the test goes red when the save moves after the mails or the failure ends the call -->
- GIVEN the mail to one added user fails
- WHEN `addUsersToOrganization` runs
- THEN all added users MUST be saved
- AND the failure MUST be logged for that user only and the method MUST return `true`
