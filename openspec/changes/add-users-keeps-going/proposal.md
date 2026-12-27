## Why

Adding users to an organisation lost the whole change when one supplied username had no Nextcloud user (an error escaped the service) or when one user update mail failed (nothing was saved). After removing a duplicate the merged list could also keep gaps in its keys, so it was stored as a JSON object instead of a list.

## What Changes

- Only supplied usernames that belong to an existing Nextcloud user are added; an unknown one is logged as a warning and left out.
- The merged users list is re-indexed before it is saved, so it stays a list.
- The users are saved before any mail is sent, and a failing mail is logged for that user without stopping the others or undoing the save.
- Each added user gets one mail, also when the same username was supplied twice.

## Impact

- `lib/Service/OrganisationMemberAdder.php`
- `tests/fixtures/organisatie/add-users.json` (re-recorded golden)
- Spec `organisatie-service`, REQ-004

Story: ConductionNL/stackiq#3148
