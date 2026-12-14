---
kind: spec
depends_on:
  - client-environment-installation
  - environment-status-feed
---

# Environment provisioning

## Why

Ruben (14 Dec 2026): customer environments are managed from stackiq, and above all spun up by changing the tenant files in GitHub. Today a new environment means a person opening platform.commonground.nu, which offers three apps and reveals the `admin` password once to whoever is looking. Nobody records the order, nobody hands the client a login of their own, and stackiq only learns about the environment when the status feed finds it.

## What changes

- **An order form in stackiq** for a new environment: client, organisation slug, accept or production, apps with optional version pins, hostname, size and outgoing mail.
- **A provisioning request** object with a status flow: `requested`, `pr-open`, `approved`, `syncing`, `ready`, `failed`. Stackiq sends the order to platform.commonground.nu through integriq with a machine login (Keycloak client credentials). The portal stays the single writer to Nextcloud-base and opens the tenant PR.
- **Readiness from three signals**: the PR state, the Argo application status and the `status.php` probe of environment-status-feed S3.
- **A named client admin.** When the environment is ready the portal creates an administrator for the client contact with a random password. It does this itself, after ready, over the new environment's provisioning API (design D3 says why not a tenant hook).
- **The keepiq deposit and the handover task.** Stackiq creates a keepiq secret request for the login with the order. The portal fills it, and stackiq gives customer service a task to hand it over (keepiq change `client-admin-handover`).
- **environment-status-feed S1 changes source**: the platform inventory is read from the portal's inventory endpoint, not from an Argo API (answers Q4).
- **A proposal for Nextcloud-base** (CODEOWNERS on `values/tenants/`, required code-owner review, a GitHub App identity outside the bypass list, optional `tenant.size`) in design.md, for Robert to apply by hand.

## Capabilities

### New capabilities

- `environment-provisioning`: order, request and status flow, readiness, named client admin, deposit and handover task.

### Modified capabilities

- `environment-status-feed` (open change, not archived): its design S1 row and Q4 are amended in place by this PR; S1 reads the portal's inventory endpoint.

## Impact

- stackiq: order form, `provisioningRequest` schema, integriq flow to the portal, task for customer service.
- integriq: a source for platform.commonground.nu with client credentials (no credential in stackiq).
- keepiq: change `client-admin-handover` (keepiq#2236).
- openwoo-app-config: change `machine-api-and-deposit` (machine API, inventory, named admin, deposit). Robert Zondervan reviews.
- Nextcloud-base: hand-applied proposal in design.md. No agent touches it.
- Boards: reuses existing stackiq environment boards; boards to draw are listed in design.md.
