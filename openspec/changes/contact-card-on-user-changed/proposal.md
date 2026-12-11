# Contact card on UserChangedEvent

## Why

Since `softwarecatalog-contacts-to-nc` a contact person's identity lives in
Nextcloud Contacts (REQ-SCNC-001): the contactpersoon record links a contact
card by `contactsUid`, and the card carries the name and the e-mail address.

`profile-sync-on-user-changed` copies a changed account e-mail address only to
the record's legacy `e-mailadres` field. The linked card keeps the old address
and the old name, so the identity in Contacts drifts from the account.

Ruben decided on 11 December 2026 that a changed e-mail address and display
name SHALL also reach the linked contact card.

## What changes

- `ProfileFieldMapper` maps `eMailAddress` to the card's `EMAIL` and
  `displayName` to the card's `FN`. `eMailAddress` keeps its mapping to the
  legacy `e-mailadres` field, because `ContactPersonEmail` still reads it as a
  fallback when a record links no card.
- `UserChangedContactSyncListener` finds the contactpersoon as before, then
  writes the card property through
  `ContactCardUpdater::update()`, which uses
  `OCP\Contacts\IManager` (exact-UID search, then `createOrUpdate()`) the same
  way `StackiqContactSyncService` reads and writes cards.
- On `EMAIL` the previous address is replaced and keeps its type; every other
  address on the card stays. An empty display name leaves `FN` alone.
- The card is written only in an address book the acting user may update. A
  card in the local system address book is left to Nextcloud, which keeps it in
  step with the account.
- A failing card update is logged as a warning and does not stop the legacy
  field patch or the account change.

## Out of scope

- A card in an address book the acting user cannot see. The contacts manager
  only searches the address books of the signed-in user, so such a card is not
  found and the miss is logged.
- Removing the legacy `e-mailadres` field. That waits until nothing reads it.
