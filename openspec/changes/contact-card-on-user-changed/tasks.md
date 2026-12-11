# Tasks

- [x] 1. Map `eMailAddress` to `EMAIL` and `displayName` to `FN` in `ProfileFieldMapper`; keep the legacy `e-mailadres` mapping.
- [x] 2. Add `ContactCardUpdater::update()`: find the card by exact UID, skip system address book cards and address books without update permission, write through `IManager::createOrUpdate()`.
- [x] 3. Add `ContactCardChange` for the new property value: replace the previous address and keep the others, leave `FN` alone on an empty name.
- [x] 4. Call the card update from `UserChangedContactSyncListener` before the legacy patch, in its own try/catch.
- [x] 5. Unit tests: card value rules, card update guards, listener card sync for e-mail and display name, no linked card, failing card update.
