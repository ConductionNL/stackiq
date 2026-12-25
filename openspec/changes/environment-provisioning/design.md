# Design: environment provisioning

## Facts (read-only, 14 Dec 2026)

- A tenant is `nextcloud-platform/values/tenants/tenant-<org>-<env>.yaml` in Nextcloud-base (public repository).
- ApplicationSet `nextcloud-tenants` follows ref `release`; `promote-tenant-changes.yaml` fast-forwards `release` right after a tenant-only push, with no canary.
- An ExternalSecret makes `nextcloud-secrets` with user `admin` and a generated password.
- main has one ruleset: 3 required checks, no required review, the Developers team bypasses, CODEOWNERS covers only `docs/`.
- platform.commonground.nu (openwoo-app-config `webgui/`) opens `add-tenant/<name>` PRs with a maintainer PAT, has `/tenant/pr-status` and `/tenant/argo-status`, reveals the admin password once (burnstore), and offers 3 apps.

## Decisions

### D1. The portal is the single writer (Ruben, decision 2)

Stackiq never holds a GitHub token and never writes to Nextcloud-base. It sends the order to platform.commonground.nu through an integriq source that logs in with Keycloak client credentials. The portal turns the order into a tenant file and opens the PR. Its 3-app limit is lifted: it takes the generic apps list from the order.

### D2. Status flow

| Status | Set when | Source |
|---|---|---|
| `requested` | staff submit the order | stackiq |
| `pr-open` | the portal answers with a PR number | portal `/tenant/pr-status` |
| `approved` | the PR is merged | portal `/tenant/pr-status` |
| `syncing` | Argo has the application, not yet Healthy and Synced | portal `/tenant/argo-status` |
| `ready` | Argo Healthy and Synced and `https://{host}/status.php` answers `installed: true` (S3 probe) | portal + S3 |
| `failed` | the PR is closed unmerged, Argo is Degraded for 30 minutes, or no ready within 2 hours of `approved` | portal + S3 |

A `failed` request keeps its reason and can be retried, which opens a new PR.

### D3. The named client admin is made by the portal after ready, not by a tenant hook

Chosen: the portal, once the request is `ready`, calls the new environment's provisioning API (`POST /ocs/v2.php/cloud/users`) as the platform `admin` it already reads from `nextcloud-secrets`, creates the named user in group `admin` with a random password, and sets the "change password at first login" preference where the environment supports it.

Why not `occ user:add` in a tenant post-install hook: the hook would need the client contact's name and mail in the tenant file, and Nextcloud-base is public. It would also need the password in the cluster at install time and a second secret per tenant. The portal already holds the admin it needs, and runs after `ready` when the API is known to answer.

### D4. The deposit and the handover task

With the order, stackiq asks keepiq for a secret request for the environment (fields username, password, url; keepiq change `client-admin-handover`, REQ-ELH-003) and passes the fill URL and the requester's certificate to the portal with the order. The portal fills it once, encrypted with RSA-OAEP. Stackiq then creates a task for customer service, "Geef de eerste beheerderslogin van {host} aan {contact}", linked to the environment. The `admin` password is never revealed by the portal any more (burnstore retired, see the openwoo-app-config change).

### D5. S1 reads the portal (answers environment-status-feed Q4)

Nextcloud-base exposes no read-only tenant API. The portal already reads PR and Argo state, so it gets one more endpoint, `GET /tenant/inventory`, with per tenant: host, Nextcloud version, apps, Argo health. environment-status-feed S1 reads that through integriq with the same machine login. Storage, users and back-up runs stay with S2 per instance.

## Proposal for Nextcloud-base (Robert applies by hand)

1. `CODEOWNERS`: `nextcloud-platform/values/tenants/ @ConductionNL/platform @ConductionNL/customer-service-leads`.
2. Ruleset on `main`: require a pull request with one approving review from a code owner for `values/tenants/**`; keep the 3 required checks.
3. A GitHub App "Conduction provisioning" for the portal, replacing the maintainer PAT. Contents and pull requests write. The app is NOT in the bypass list and never merges; a human code owner merges.
4. Optional `tenant.size` (`s`, `m`, `l`) in the tenant values, mapped to resource requests in the chart; absent means today's defaults.

## Boards

Reused: conduction/PtEnvironment, commonground/PtEnvironment (environment detail), conduction/LpToday (staff summary). To draw (design lane): `conduction/StEnvironmentOrder` (order form), `conduction/StProvisioningRequest` (request detail with the status flow and the PR, Argo and probe signals), and the customer-service task card for the first login.

## Open questions

- Does every environment honour the "change password at first login" preference? keepiq shows the advice either way.
- Which Keycloak realm issues the machine client for stackiq's integriq source?
