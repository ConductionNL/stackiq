# contactpersoon-sync

## ADDED Requirements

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

- **GIVEN** a contact person with `username` `alice` and `e-mailadres` `old@example.com`
- **WHEN** alice's account address changes to `new@example.com`
- **THEN** the contact person's `e-mailadres` is `new@example.com`
- **AND** its other fields are unchanged

#### Scenario: The e-mail fallback finds the contact person by the previous address

- **GIVEN** a contact person without a `username` and with `e-mailadres` `OLD@example.com`
- **WHEN** alice's account address changes from `old@example.com` to `new@example.com`
- **THEN** that contact person's `e-mailadres` is `new@example.com`
- **AND** its `username` is `alice`

#### Scenario: Another account change is ignored

- **GIVEN** any contact person
- **WHEN** an account's quota, enabled state, managers or avatar changes
- **THEN** no contact person is read or written

#### Scenario: A missing OpenRegister does not fail the account change

- **GIVEN** OpenRegister's object service cannot be resolved
- **WHEN** an account address changes
- **THEN** the failure is logged as an error
- **AND** the account change completes
