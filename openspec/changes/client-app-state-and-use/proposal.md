# Client app state and use line

## Why

Board conduction/PtHome draws each app under "Je omgeving" with a state pill (up to date, update available, planned, on trial) and a short line on what the client uses it for. Portaliq can draw both (client-environment-status REQ-CES-005): it marks each line against the Nextcloud app store when the collection declares `appStore`, and reads a line's own `state`, `plannedFor` and `usage`. Stackiq's `clientEnvironments` collection did not declare `appStore`, and its app lines had no place for those three fields. The portal therefore showed a bare name and version.

## What changes

- The `clientEnvironments` portal collection declares `appStore: {field: apps, platformField: nextcloudVersion}`.
- An installed app line may carry `usage` (one short line), `state` (`planned` or `trial`) and `plannedFor` (a day).
- The conduction example set gives Gemeente Zuiddrecht's apps their use lines, so the seeded portal shows the board.

## Impact

Additive. A report that leaves the new fields out still validates. Portals that do not draw the apps block do not change.
