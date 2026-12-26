# Design: environment status feed

## Context

Stackiq owns the environment data (`client-environment-installation`, `environment-health-and-backups`, `environment-maintenance-windows`). This change specifies how it gets in and how it gets out. Integriq does every outbound call and holds every credential (as in `sharing-itsm-exchange`). Stackiq stores, diffs, rolls up and serves.

## Integration contract: integriq to stackiq

### Sources

| Id | Integriq source | Auth | Endpoints read | Kind written |
| --- | --- | --- | --- | --- |
| S1 | platform.commonground.nu inventory (`GET /tenant/inventory`, change environment-provisioning D5) | portal machine login (Keycloak client credentials), read-only | per tenant: host, Nextcloud version, apps, Argo health | `platform` |
| S2 | one source per operator-run instance | Nextcloud app password of a dedicated admin account, stored in integriq | `GET /status.php` (version, maintenance); `GET /ocs/v2.php/cloud/apps?filter=enabled` plus `GET /ocs/v2.php/cloud/apps/{id}` for each version; `GET /ocs/v2.php/apps/serverinfo/api/v1/info` (storage, users, active users) | `instance` |
| S3 | HTTP probe (integriq generic HTTP source) | none | `GET https://{host}/status.php`, TLS certificate end date | checks for `instance`, version only for `self-hosted` |
| S4 | stackiq report endpoint (push, no integriq) | per-environment token | `POST /apps/stackiq/api/environments/report` | `self-hosted` |

### Mapping (integriq mappings shipped by stackiq)

| Source field | Stackiq field |
| --- | --- |
| tenant id (S1), source id (S2) | `environment.sourceRef`, the match key; a second run updates, never duplicates |
| primary host, aliases, test host | `host`, `otherHosts[]`, `testHost` |
| `versionstring` (status.php), platform version | `nextcloudVersion`; `edition` to `nextcloudEdition` |
| enabled apps with version | `apps[]` (`appId`, `name`, `installedVersion`, `enabled`) |
| serverinfo `storage` used, platform storage | `storageUsedBytes` |
| serverinfo users, active users | `usersTotal`, `usersActiveToday` (serverinfo's 24-hour figure, D-Q12) |
| TLS `notAfter` | `certificateValidUntil` and the `certificate` check |
| status.php answered, latency | `workplace` check |
| platform checks (sign-in, mail, back-up, test) | the matching `environmentCheck` rows |
| platform back-up runs | `backupRun` rows |

Integriq never writes `client`, `clientName`, `status`, `packageName`, `subscription`, `supportTier` or `hostingParty`: staff own those. A new `sourceRef` creates an environment with status `planned` and no client; it is not offered to any portal or to keepiq until staff link a client.

### Frequency and freshness

| Data | Interval | Stale after |
| --- | --- | --- |
| inventory (S1, S2) | 60 min | 120 min |
| workplace and certificate probe (S3) | 5 min | 10 min |
| platform checks (S1) | 5 min | 10 min |
| back-up runs (S1) | daily 07:00 | 26 hours |
| self-hosted report (S4) | when sent, at most once per 60 min | 8 days |

Each write sets `lastReportedAt` and `reportSource`. Reads mark anything past its "stale after" as stale (REQ-EHB-002), so a source that stops never shows as healthy.

### Self-hosted reporting

A self-hosted client gets a token per environment from staff (shown once, stored hashed). Its instance posts `{nextcloudVersion, apps: [{id, version, enabled}]}`. Stackiq checks the token before it reads the body, accepts only those fields, rate-limits per environment and uses Nextcloud's brute-force protection on failures. The report is the opt-in (D-Q5): by default integriq pulls `status.php` and the capabilities of a self-hosted instance, which keeps at least the Nextcloud version current. An instance whose back-up integriq cannot read (Nextcloud AIO) gets a token too and posts only `{backup: {kind, startedAt, finishedAt, result, sizeBytes}}` (D-Q11).

## Read API

### portaliq: contribution collections, audience `client`

All collections declare `scopeClaim: "pipelinq.clientId"` and `scopeField: "client"`. Every row stores `client` (D4 of `client-environment-installation`), so no join is needed. An absent claim returns zero rows (portal-contribution-contract). Rows of environments with status `planned` or `retired` are left out.

| Collection | Schema | Fields projected | Answers |
| --- | --- | --- | --- |
| `clientEnvironments` | `environment` | host, otherHosts, testHost, kind, hostingParty, hostingLocation, nextcloudVersion, nextcloudEdition, packageName, supportTier, clientSince, apps, storageUsedBytes, usersTotal, usersActive30d, usersActiveToday, certificateValidUntil, identityProvider, groupSync, secondFactorForAdmins, backup policy fields, lastReportedAt, freshness | REQ-CES-002, 005, 006 (in use), 008 (policy), 010, 012 |
| `clientEnvironmentChecks` | `environmentCheck` | service, state, text, latencyMs, checkedAt | REQ-CES-003 |
| `clientEnvironmentAvailability` | `availabilityDay` | date, uptimePercent, downMinutes, incidents | REQ-CES-004 |
| `clientEnvironmentBackups` | `backupRun` | kind, startedAt, finishedAt, result, sizeBytes | REQ-CES-008 |
| `clientMaintenance` | `maintenanceWindow` with `environment` | startsAt, endsAt, release, changes, downtimeMinutes, runbookUrl, testedOnTestEnvironmentAt, impact, status, agreement | REQ-CES-007 |
| `clientEnvironmentEvents` | `environmentEvent` | type, label, occurredAt, tone, appId, fromVersion, toVersion | REQ-CES-009 |

The newest version per app stays the portal's own read of the app store (REQ-CES-005); stackiq does not mirror it. Contracted storage and licences stay with shillinq (REQ-CES-006, CES Q4). `hostingParty` is in the projection for mijn.conduction.nl; the `mijn-commonground` site does not render it, because commonground.nu surfaces never name an operator or hosting partner.

### keepiq: `ClientEnvironmentsRequestedEvent`

Stackiq registers a listener for `OCA\Keepiq\Event\Handover\ClientEnvironmentsRequestedEvent`, by class name and only when the class exists, so stackiq works without keepiq. For the client organisation id in the event it answers `{ref, label}` per environment with that `client` and status `active` or `suspended`: `ref` is the environment UUID, `label` the host. keepiq passes the pipelinq client id, the same id its client list (`ClientOrganisationsRequestedEvent`, answered by pipelinq) returns.

### launchpad: staff summary

`GET /apps/stackiq/api/environments/summary`, `#[NoAdminRequired]` with a group check on `environment_staff_groups` before any read, returns:

| Field | Meaning | Board |
| --- | --- | --- |
| `environments` | active environments, per kind | LpToday "31 omgevingen" |
| `uptime30d` | time-weighted mean availability over active hosted environments, with the count included and the count stale | LpToday "Uptime klanten 99,97%" |
| `releasePlan` | per open release: planned against total (REQ-MSR-007) | LpToday "Upgrades gepland 12 van 31" |
| `installsPerDay` | count of `app-installed` events per day for the last 7 days, and the top app | LpToday "Installaties deze week": installs in client environments only (D-Q13) |
| `clients[]` | per client: environments, apps, usersTotal, next window | LpToday "Mijn klanten" (tickets stay pipelinq's) |
| `upcomingWindows[]` | windows starting in the next 7 days | LpToday "Installatie Dossiq bij Zuiddrecht" |

## Decisions (13 Dec 2026)

- **D-Q5.** Self-hosted clients are read by integriq by default: it pulls `GET /status.php` and `GET /ocs/v2.php/cloud/capabilities` of the instance, which need no credential. The report endpoint (S4) is the opt-in for a client that wants its apps shown. Openconnector has no raw-URL flow step by design, so each environment host gets its own Source; the set-up action creates that Source and fills the flow template for it (task 1).
- **D-Q11.** Back-ups of a Nextcloud AIO box read as unknown ("onbekend") until a script on the box posts its result to the report endpoint. An `instance` environment can get a report token; its report carries only `backup`, which becomes a `backupRun` and replaces the environment's back-up check (stable id, interval one day, so a script that stops turns the check stale). A self-hosted environment keeps no back-up rows (REQ-EHB guard).
- **D-Q12.** Active users are serverinfo's 24-hour figure, stored in `usersActiveToday` and shown as "actief vandaag". `usersActive30d` stays on the schema for a manual value; no feed fills it.
- **D-Q13.** "Installaties" counts `app-installed` events in client environments stackiq knows, not app store downloads.

## Open questions

- **Q4.** The Argo platform API: does Nextcloud-base expose a read-only tenant inventory, checks and back-up runs? Which endpoint and token? No agent touches the platform; this needs Robert or Ruben. Answered 14 Dec 2026 (change environment-provisioning D5): Nextcloud-base has no read-only API; S1 reads the portal's inventory endpoint instead.
