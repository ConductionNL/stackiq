# Each installed app carries its application's icon and colour

## Why

The portal draws a client's apps as a grid of tiles. Without an icon and colour per app it can only show a letter mark, so a client cannot tell apps apart at a glance (ConductionNL/portaliq#5122, task 3.1).

## What changes

- A catalogue application gets an optional `icon` and `color`.
- When stackiq links an installed app to its application, it copies the icon and colour onto the app row of the environment. The `clientEnvironments` portal collection already returns the `apps` list, so the portal reads them with no new field.
- An application without an icon or colour leaves its row without one; the portal falls back to its letter mark.

## Out of scope

Rows already stored get their icon and colour at the next save of the environment, not when the application changes.
