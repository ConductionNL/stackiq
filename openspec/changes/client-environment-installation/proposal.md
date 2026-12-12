---
kind: spec
depends_on: []
---

# Record each client's Nextcloud environment as an installation

## Summary

Stackiq becomes the owner of a client's environment data (Ruben, 12 Dec 2026). An **environment** is one Nextcloud installation that the operator runs for a client, or that a client runs itself and reports. It records:

- which environment it is: address, other addresses, test address, kind (on the platform, on an operator-run instance, self-hosted);
- where it runs: hosting party, location;
- what runs on it: Nextcloud version and edition, the apps with their installed versions;
- what the client has: package, support tier, client since, storage and users in use, the domain and sign-in facts;
- which client it belongs to: the pipelinq client, the one client list both portals share.

Every change to the app list (installed, updated, removed) and every Nextcloud upgrade lands as an **environment event**, so the portal can show recent changes and launchpad can count installations per week.

This change holds the inventory. Health, uptime and back-ups are `environment-health-and-backups`. Planned upgrades are `environment-maintenance-windows`. Where the data comes from and who reads it is `environment-status-feed`.

## Why

Both client portals (mijn.conduction.nl, mijn.commonground.nu) open on the state of the client's environment, and no fleet app held that data. Portaliq `client-environment-status` (REQ-CES-001 to 013) left it as open question CES Q1. Keepiq `client-organisation-scope` needs the environments of a client for a credential handover (`ClientEnvironmentsRequestedEvent`, REQ-COS-002). Launchpad's Conduction dashboard needs planned upgrades, uptime and installations per week. Ruben decided on 12 Dec 2026 that stackiq installations own this data, fed by integriq.

## What stackiq has today, and what this change reuses

- `usage`: an organisation's use of an application, with an installed version (`sharing-itsm-exchange`). That is a landscape record with owners and a TIME class, written by people. An installed app on a client environment is a measured fact, rewritten on every poll. This change does **not** create a usage per installed app (design.md D2).
- `moduleVersion` and `module`: an installed app links to the catalogue application by its Nextcloud app id when the catalogue knows it.
- `technologyComponent`: the CMDB record of a server. An environment MAY link to one; it does not replace it.
- `maintenanceWindow`: extended in `environment-maintenance-windows`, not duplicated.
- `hostingLocation` vocabulary (`NL`, `EU`, `US`, `Elsewhere`) from `application-hosting-model`.

## What changes

- New schemas `environment` and `environmentEvent` in the stackiq register (`lib/Settings/register.d/client-environment-installation.json`), ADR-022: OpenRegister owns storage, RBAC, audit trail.
- A staff page **Environments** (index and detail) built from the manifest on `CnIndexPage` and `CnDetailPage`.
- A listener that turns a change of the app list or the Nextcloud version into environment events.

## Boards

conduction/PtEnvironment, conduction/PtHome, conduction/PtHomeMkb, conduction/LpToday, commonground/PtEnvironment, commonground/PtStart (design-system `screens-src/`, main at e82a1882). Stackiq's own Environments page has no board yet (design.md Q6).

## Impact

- Consumers: portaliq (`client-environment-status`), keepiq (`client-organisation-scope`), launchpad (`conduction` template). Their contracts are in `environment-status-feed`.
- No feature code in this change: it is the spec the build follows.
