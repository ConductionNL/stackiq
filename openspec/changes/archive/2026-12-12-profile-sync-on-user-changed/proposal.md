# Profile sync on UserChangedEvent

## Why

stackiq copied account changes onto the user's contactpersoon from OpenRegister's
`UserProfileUpdatedEvent`. OpenRegister dispatched that event only from
`PUT /api/user/me`, and that route is gone (openregister#14798, merged as
797cde5bcc). The listener can no longer fire, so a changed address never reaches
the contactpersoon.

Nextcloud dispatches `OCP\User\Events\UserChangedEvent` itself, for every
account change, whichever screen or API made it.

## What the event carries

One feature per event, with its new and previous value: `displayName`,
`eMailAddress`, `enabled`, `quota`, `managers` and `avatar`
(`OC\User\User::triggerChange`, `OC\Avatar\UserAvatar`).

The old listener mapped five profile keys. Against the new source:

| Old key | Contactpersoon field | Source in UserChangedEvent |
|---|---|---|
| `email` | `e-mailadres` | `eMailAddress`: kept |
| `firstName` | `voornaam` | none: dropped |
| `middleName` | `tussenvoegsel` | none: dropped |
| `lastName` | `achternaam` | none: dropped |
| `role` | `role` | none: dropped |

`displayName` is not mapped either. It is one string, and splitting it into name
parts would be a guess. The contactpersoon no longer keeps names at all: since
`softwarecatalog-contacts-to-nc` its identity lives in Nextcloud Contacts.

A changed account `role` reaches Nextcloud as `OCP\Accounts\UserUpdatedEvent`,
not as `UserChangedEvent`, so it is out of scope here.

## What changes

- `UserChangedContactSyncListener` replaces `UserProfileUpdatedEventListener`
  and listens to `UserChangedEvent`.
- `ProfileFieldMapper` maps event features, and the listener uses it. It maps
  only `eMailAddress`.
- A feature it does not map returns before any service is resolved.
  OpenRegister's object service is resolved only for a mapped feature, and a
  failure is logged, so an account change never fails on the sync.
- The e-mail fallback tries the previous address first, because the
  contactpersoon still carries it when the address changes.
