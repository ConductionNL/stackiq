---
kind: spec
depends_on:
  - client-environment-installation
  - environment-health-and-backups
  - environment-maintenance-windows
---

# Feed client environment data in through integriq, and serve it to the portals, keepiq and launchpad

## Summary

Two contracts around the environment data that stackiq owns:

**In: integriq.** Integriq reads three kinds of source and writes stackiq's environment objects. Stackiq never holds a source credential.

| Source | Kind | What integriq reads | How often |
| --- | --- | --- | --- |
| Argo platform (platform.commonground.nu, tenants on Nextcloud-base) | `platform` | tenant list, hosts, versions, apps, usage, checks, back-ups, read-only | inventory hourly, checks every 5 min, back-ups daily 07:00 |
| Operator-run Nextcloud (cloud.conduction.nl on AIO, and each `*.conduction.cloud` instance) | `instance` | `status.php`, the OCS app list and serverinfo, with an app password held in integriq; certificate end from the TLS handshake | inventory hourly, workplace and certificate probe every 5 min |
| Self-hosted client | `self-hosted` | a report the client's instance sends to stackiq, or only the public `status.php` | on report, at most hourly; probe of `status.php` daily |

**Out: one read surface, three consumers.**

| Consumer | How it reads | Scope |
| --- | --- | --- |
| portaliq (both client portals) | contribution collections for the `client` audience | the pipelinq client of the signed-in person, claim `pipelinq.clientId` |
| keepiq (credential handover) | stackiq answers `ClientEnvironmentsRequestedEvent` in-process | the client organisation id keepiq passes |
| launchpad (Conduction dashboard) | `GET /apps/stackiq/api/environments/summary` | staff in `environment_staff_groups` |

## Why

Ruben decided on 12 Dec 2026 that stackiq owns client environment data, fed by integriq from the platform, cloud.conduction.nl and self-hosted clients. This change answers portaliq CES Q1, Q2, Q3 and Q5 and keepiq `client-organisation-scope` Q (environment owner), and gives launchpad its missing numbers (upgrades planned, uptime, installations per week).

## What changes

- Integriq synchronization templates and mappings shipped by stackiq (`lib/Settings/flows/environment-*.json`, `lib/Settings/connections.json` entry), set up from stackiq's admin settings like the ITSM exchange.
- A public report endpoint for self-hosted clients, guarded by a per-environment token.
- New collections in `OCA\Stackiq\Portal\PortalContributionProvider` for the `client` audience.
- A listener for keepiq's `ClientEnvironmentsRequestedEvent`.
- A staff summary endpoint for launchpad.

## Boards

conduction/PtEnvironment, conduction/PtHome, conduction/PtHomeMkb, conduction/LpToday, commonground/PtEnvironment, commonground/PtStart.

## Impact

- portaliq: the CES design table gets stackiq as owner (separate PR in portaliq).
- keepiq: its environment field gets an owner; the free-text fallback stays for when stackiq is absent.
- launchpad: widgets "Upgrades gepland", "Uptime klanten", "Installaties deze week" and "Mijn klanten" get a source.
- No agent touches Nextcloud-base, the cluster or cloud.conduction.nl to build this; the live set-up of sources is a human step.
