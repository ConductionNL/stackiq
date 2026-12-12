# Design: environment status feed

## Context

Stackiq owns the environment data (`client-environment-installation`, `environment-health-and-backups`, `environment-maintenance-windows`). This change specifies how it gets in and how it gets out. Integriq does every outbound call and holds every credential (as in `sharing-itsm-exchange`). Stackiq stores, diffs, rolls up and serves.

## Integration contract: integriq to stackiq

### Sources

| Id | Integriq source | Auth | Endpoints read | Kind written |
| --- | --- | --- | --- | --- |
| S1 | Argo platform API | platform service token, read-only | tenant list; per tenant: hosts, Nextcloud version, apps, storage, users, checks, back-up runs (shape to confirm, Q4) | `platform` |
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
| serverinfo users, active users | `usersTotal`, `usersActive30d` (Q12) |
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

A self-hosted client gets a token per environment from staff (shown once, stored hashed). Its instance posts `{nextcloudVersion, apps: [{id, version, enabled}]}`. Stackiq checks the token before it reads the body, accepts only those fields, rate-limits per environment and uses Nextcloud's brute-force protection on failures. What sends the report on the client's side is open (Q5). Without a report, integriq's daily `status.php` probe keeps at least the Nextcloud version current.

## Read API

### portaliq: contribution collections, audience `client`

All collections declare `scopeClaim: "pipelinq.clientId"` and `scopeField: "client"`. Every row stores `client` (D4 of `client-environment-installation`), so no join is needed. An absent claim returns zero rows (portal-contribution-contract). Rows of environments with status `planned` or `retired` are left out.

| Collection | Schema | Fields projected | Answers |
| --- | --- | --- | --- |
| `clientEnvironments` | `environment` | host, otherHosts, testHost, kind, hostingParty, hostingLocation, nextcloudVersion, nextcloudEdition, packageName, supportTier, clientSince, apps, storageUsedBytes, usersTotal, usersActive30d, certificateValidUntil, identityProvider, groupSync, secondFactorForAdmins, backup policy fields, lastReportedAt, freshness | REQ-CES-002, 005, 006 (in use), 008 (policy), 010, 012 |
| `clientEnvironmentChecks` | `environmentCheck` | service, state, text, latencyMs, checkedAt | REQ-CES-003 |
| `clientEnvironmentAvailability` | `availabilityDay` | date, uptimePercent, downMinutes, incidents | REQ-CES-004 |
| `clientEnvironmentBackups` | `backupRun` | kind, startedAt, finishedAt, result, sizeBytes | REQ-CES-008 |
| `clientMaintenance` | `maintenanceWindow` with `environment` | startsAt, endsAt, release, changes, downtimeMinutes, runbookUrl, testedOnTestEnvironmentAt, impact, status, agreement | REQ-CES-007 |
| `clientEnvironmentEvents` | `environmentEvent` | type, label, occurredAt, tone, appId, fromVersion, toVersion | REQ-CES-009 |

The newest version per app stays the portal's own read of the app store (REQ-CES-005); stackiq does not mirror it. Contracted storage and licences stay with shillinq (REQ-CES-006, CES Q4). `hostingParty` is in the projection for mijn.conduction.nl; the `mijn-commonground` site does not render it, because commonground.nu surfaces never name an operator or hosting partner.

### keepiq: `ClientEnvironmentsRequestedEvent`

Stackiq registers a listener for `OCA\Keepiq\Event\ClientEnvironmentsRequestedEvent`, by class name and only when the class exists, so stackiq works without keepiq. For the client organisation id in the event it answers `{ref, label}` per environment with that `client` and status `active` or `suspended`: `ref` is the environment UUID, `label` the host. keepiq passes the pipelinq client id, the same id its client list (`ClientOrganisationsRequestedEvent`, answered by pipelinq) returns.

### launchpad: staff summary

`GET /apps/stackiq/api/environments/summary`, `#[NoAdminRequired]` with a group check on `environment_staff_groups` before any read, returns:

| Field | Meaning | Board |
| --- | --- | --- |
| `environments` | active environments, per kind | LpToday "31 omgevingen" |
| `uptime30d` | time-weighted mean availability over active hosted environments, with the count included and the count stale | LpToday "Uptime klanten 99,97%" |
| `releasePlan` | per open release: planned against total (REQ-MSR-007) | LpToday "Upgrades gepland 12 van 31" |
| `installsPerDay` | count of `app-installed` events per day for the last 7 days, and the top app | LpToday "Installaties deze week" (only environments stackiq knows, Q13) |
| `clients[]` | per client: environments, apps, usersTotal, next window | LpToday "Mijn klanten" (tickets stay pipelinq's) |
| `upcomingWindows[]` | windows starting in the next 7 days | LpToday "Installatie Dossiq bij Zuiddrecht" |

## Open questions

- **Q4.** The Argo platform API: does Nextcloud-base expose a read-only tenant inventory, checks and back-up runs? Which endpoint and token? No agent touches the platform; this needs Robert or Ruben.
- **Q5.** Self-hosted sender: a small reporter (a background job in a Conduction app the client already runs, for example OpenRegister, with the client's consent), a documented cron `curl`, or only the public `status.php` version? Each changes what PtHomeMkb can show.
- **Q11.** cloud.conduction.nl runs Nextcloud AIO. AIO's back-up result lives in the mastercontainer and has no API integriq can read. Options: AIO's daily back-up notification mail parsed by integriq, a script on the box posting to S4, or "unknown" for back-ups on AIO. Only Ruben touches that box.
- **Q12.** serverinfo reports active users over 5 minutes, 1 hour and 24 hours, not 30 days. Accept the 24-hour figure, or count from the instance's last-login data through a report?
- **Q13.** "Installaties deze week, app store, 312" on LpToday counts installs across the whole app store. Stackiq only sees environments it knows. Is the widget meant to show fleet-wide app store installs (a different source, for example the app store's download counts) or installs in Conduction's client environments?
