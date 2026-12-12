---
kind: spec
depends_on:
  - client-environment-installation
---

# Record the health, availability and back-ups of a client environment

## Summary

Stackiq records, per client environment (`client-environment-installation`):

- **health**: the latest state of each service (workplace, sign-in, mail, back-up, test environment, certificate) with a short text and the time of the check;
- **availability**: one row per day with the share of time the workplace answered, the minutes down and the incidents, so a portal shows 30 or 90 days and launchpad averages over all clients;
- **back-ups**: the policy (schedule, retention, location, encryption, restore target) on the environment, and each run (daily, database, copy to the second site, restore test) with its result.

A failed check that ends in an outage writes an `incident` event in the environment's change log.

## Why

Portaliq `client-environment-status` REQ-CES-003, 004 and 008 draw health, availability and back-ups, and its CES Q2 asked where they come from. Launchpad's Conduction dashboard shows "Uptime klanten 99,97%, laatste 30 dagen, 31 omgevingen" (conduction/LpToday). Ruben decided on 12 Dec 2026 that stackiq owns this data, fed by integriq.

## What changes

- New schemas `environmentCheck`, `availabilityDay` and `backupRun`; back-up policy fields on `environment`.
- Stackiq keeps one current `environmentCheck` per environment and service, and rolls probe results up to `availabilityDay`.
- Honest absence: a check older than its expected interval is reported as `stale`, never as passing.

## Boards

conduction/PtEnvironment (Beschikbaarheid, Back-ups), conduction/PtHome (tile Omgeving 99,98%), conduction/LpToday (Uptime klanten), commonground/PtStart (Gezondheid van je omgeving), commonground/PtEnvironment (tab Back-ups).

## Impact

- The sources and their frequency are in `environment-status-feed`. Stackiq stores and rolls up; it does not probe by itself.
- No feature code in this change.
