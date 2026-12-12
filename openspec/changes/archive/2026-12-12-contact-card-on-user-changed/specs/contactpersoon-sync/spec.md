# contactpersoon-sync

## ADDED Requirements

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

- **GIVEN** a contact person of alice with `contactsUid` `c-1`
- **AND** card `c-1` carries `old@example.com` as a work address and `home@example.com`
- **WHEN** alice's account address changes from `old@example.com` to `new@example.com`
- **THEN** card `c-1` carries `new@example.com` as a work address and `home@example.com`
- **AND** the contact person's `e-mailadres` is `new@example.com`

#### Scenario: A new display name becomes the card's name

- **GIVEN** a contact person of alice with `contactsUid` `c-1`
- **WHEN** alice's display name changes from `Alice` to `Alice Doe`
- **THEN** the `FN` of card `c-1` is `Alice Doe`
- **AND** the contact person record is not written

#### Scenario: A contact person without a linked card keeps the legacy update

- **GIVEN** a contact person of alice without `contactsUid`
- **WHEN** alice's account address changes to `new@example.com`
- **THEN** no contact card is written
- **AND** the contact person's `e-mailadres` is `new@example.com`

#### Scenario: A card the user may not update is left alone

- **GIVEN** card `c-1` sits in the local system address book or in an address book the acting user may only read
- **WHEN** alice's account address changes
- **THEN** card `c-1` is not written

#### Scenario: A failing card update does not fail the account change

- **GIVEN** the card update throws
- **WHEN** alice's account address changes
- **THEN** a warning is logged
- **AND** the contact person's `e-mailadres` is still updated
- **AND** the account change completes
