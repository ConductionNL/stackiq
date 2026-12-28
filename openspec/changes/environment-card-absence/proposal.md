# Environment card absence wording

## Why

The client portal's environment page shows stackiq's cards for availability, maintenance, back-ups and changes. An environment without rows of one of them showed portaliq's generic "Nothing here right now.", so a client could not tell whether nothing was planned or nothing was reported. Portaliq's client-environment-status (task 6, REQ-CES-011) waited on stackiq for the per-block wording. Story: ConductionNL/stackiq#3018.

## What changes

- Each environment card in `PortalContributionProvider` carries its own absence sentence, in Dutch and English (`empty`, `empties`), which portaliq's collection blocks already read.
