# Tasks

- [x] 1. Read which features `UserChangedEvent` carries (server `OC\User\User::triggerChange`).
- [x] 2. Re-key `ProfileFieldMapper` to event features; drop the mappings without a source.
- [x] 3. Replace `UserProfileUpdatedEventListener` with `UserChangedContactSyncListener` and register it on `UserChangedEvent`.
- [x] 4. Keep `ProfileContactSync` as the sync state; add the e-mail candidates with the previous address first.
- [x] 5. Remove the OpenRegister event stub, its psalm entry and the baseline entries of the removed listener.
- [x] 6. Unit tests: ignored features, username match, e-mail fallback with username backfill, removed address, no match, missing configuration, missing OpenRegister, missing logger.
