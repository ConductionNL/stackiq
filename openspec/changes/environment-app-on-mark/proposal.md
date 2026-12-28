# Each app on the client's environment page says whether it is on

## Why

Board commonground/PtEnvironment shows the apps under "Aan in je omgeving", each with a switch. A client cannot change their environment from the portal today (client-environment-status REQ-CES-007). On 27 Dec 2026 Ruben decided on ConductionNL/portaliq#5269 that the page shows a read-only on/off mark for now, and that a change goes through a ticket. The switch itself is ConductionNL/stackiq#3348.

Every app line already stores `enabled`, from the environment's own report. The apps table only does not show it.

## What changes

- The `apps` table of the `clientEnvironments` contribution gets a column `enabled`, labelled "In je omgeving". It is drawn as a chip that reads "Aan" (success tone) for an enabled app and "Uit" (neutral tone) for a disabled one.
- No new field: `enabled` is already part of every app line and already returned with `apps`.

## Out of scope

- Turning an app on or off from the portal (ConductionNL/stackiq#3348).
- The board's tag per app ("Standaard", "Voor gemeenten") and the "Beschikbaar in je pakket" grid, which need the plan catalogue (client-plan-order Q1).
