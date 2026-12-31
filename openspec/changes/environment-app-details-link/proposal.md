# Each app on the client's environment page links to its details

## Why

Board conduction/PtEnvironment ends every row of the apps table with an action under "Actie": "Details" for an app that is up to date. The apps table has no such column, so a client has no way from the row to read what an app does or which release it is on.

## What changes

- The `apps` table of the `clientEnvironments` contribution gets a last column `appId`, labelled "Actie", drawn as a link that reads "Details" and points to the app's page in the Nextcloud app store (`https://apps.nextcloud.com/apps/{value}`).
- No new field: every app line already stores `appId` from the environment's own report.
- It needs portaliq's link column (ConductionNL/portaliq change `line-column-link`). Without it the portal drops the unknown render and would show the raw app id, so this merges after that change.

## Out of scope

- The board's other actions ("Bekijk het plan", "Plan de update"), which need a planned-update page per app.

Refs ConductionNL/portaliq#5242
