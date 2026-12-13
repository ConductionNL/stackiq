---
kind: spec
depends_on:
  - client-environment-installation
---

# Plan upgrades and maintenance per client environment

## Summary

Stackiq already records a `maintenanceWindow` that a supplier plans on one of its products (`maintenance-and-supplier-roadmap`, REQ-MSR-001 to 004). This change extends that same schema so the operator plans a window on **one client environment**:

- the environment and its client;
- what changes: Nextcloud and each app from one version to the next;
- the release it belongs to ("release 2026.12"), so staff see how many clients have planned it;
- the downtime, the runbook link, and whether the test environment already runs the new versions;
- whether the client agreed, asked to move it, or nothing yet, with the pipelinq ticket that carries that answer.

When a window completes, stackiq writes a `maintenance-completed` event in the environment's change log.

## Why

Portaliq `client-environment-status` REQ-CES-007 shows the next window and lets the client agree or ask to move it, and its CES Q3 asked who plans maintenance. Launchpad's dashboard shows "Upgrades gepland, 12 van 31, release 2026.12" (conduction/LpToday). Ruben decided on 12 Dec 2026 that stackiq owns maintenance windows and planned upgrades. Reusing `maintenanceWindow` keeps one schema for planned maintenance, product-wide or per environment.

## What changes

- `maintenanceWindow` gains `environment`, `client`, `release`, `changes[]`, `downtimeMinutes`, `runbookUrl`, `testedOnTestEnvironmentAt`, `agreement` and `ticket`. Existing product windows stay valid: every new field is optional.
- Staff plan a window from the environment page, or for many environments at once from a release.
- The portal never writes the window. The client's answer arrives as a pipelinq ticket; staff, or a listener on that ticket (Q9), record it.

## Boards

conduction/PtHome (Volgende update, Volgende stap), conduction/PtEnvironment (Onderhoudsvenster, Gepland 18 dec), conduction/LpToday (Upgrades gepland, Installatie Dossiq bij Zuiddrecht), commonground/PtStart (Volgende update), commonground/PtEnvironment (Update gepland, Akkoord, Verplaatsen).

## Impact

- Additive to `maintenance-and-supplier-roadmap`. Notification rules of REQ-MSR-003 stay for product windows; an environment window notifies through the portal, not the usage owners.
- No feature code in this change.
