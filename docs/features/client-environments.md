<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -->

# Client environments

A client environment is one Nextcloud installation that you run for a client, or that a client runs itself and reports to you. Stackiq records which environment it is, where it runs, which Nextcloud version and apps run on it, and which client it belongs to. Every change to its apps or its Nextcloud version becomes an entry in its change log, so you can see what changed and when.

Specification: [`openspec/specs/client-environment-installation/spec.md`](https://github.com/ConductionNL/stackiq/blob/main/openspec/specs/client-environment-installation/spec.md).

## Who can see environments

Only the staff groups an administrator chooses can read and change environments and their changes. Until an administrator chooses groups, only administrators can. Clients never read environments in stackiq directly; they see their own environment in their portal.

An administrator sets the groups through the API:

```
PUT /index.php/apps/stackiq/api/settings/environment-staff-groups
{"groups": ["beheer"]}
```

A group that does not exist is refused and nothing changes. An empty list means administrators only again. `GET` on the same address shows the current groups.

## The Environments list

![The Environments list](../images/client-environments.png)

Open **Applications** in the navigation menu, then **Environments**. The list shows each environment's client, address, kind, Nextcloud version, status and last report. The filters above the list select the active environments, the self-hosted ones and the retired ones.

An environment has:

- **Address**, **Other addresses** and **Test address**.
- **Kind**: on the platform, on an instance you run, or self-hosted by the client. A self-hosted environment holds only what the client reports: its address, its Nextcloud version and its apps. Hosting party and location stay empty.
- **Client**: the pipelinq client it belongs to. An environment can be saved without a client only while it is planned.
- **Hosting party** and **Hosting location** (NL, EU, US or elsewhere). The hosting party is shown on mijn.conduction.nl only.
- **Nextcloud version** and **edition**, **Package**, **Support tier** and **Client since**.
- **Status**: planned (ordered, not live yet), active, suspended or retired. A retired environment keeps its change log.
- What the client uses: storage in use, users in total and users active in the last 30 days, the certificate's end date, the identity provider, how groups are synchronised and whether administrators need a second step to sign in. Contracted storage and licences are not stored here; they belong to the client's subscription.

## An environment's page

The page shows the environment's data, its use and sign-in, its apps with their installed versions, and **Recent changes**, newest first.

![An environment's apps](../images/client-environment-detail.png)

## Planned maintenance

The environment's page lists its maintenance windows under **Planned maintenance**: the release, when it starts, the downtime in minutes, the client's answer and the status. **Plan maintenance** opens the window form: title, release, start and end, what changes per app or Nextcloud from one version to the next, the downtime, a link to the runbook and the date the test environment got the same versions. The window takes the environment's client by itself.

Staff record the client's answer on the window: **Agreement** (not asked, awaiting, agreed, move requested), who agreed and the pipelinq ticket that carried the answer. When a window is set to agreed without a date, the date of that save is filled in.

A window on an environment notifies no owners of the applications it changes; the client hears about it in their portal and through the ticket. When a window is set to completed, **Recent changes** gets a line naming the release and its changes. The versions on the environment change only with its next report.

To see how far a release is, `GET /index.php/apps/stackiq/api/environments/release-plans/2026.12` answers how many active environments that are not self-hosted have a window of that release, out of all of them. `POST` to the same address with `{"environments": [...], "window": {"title": ..., "startsAt": ..., "endsAt": ...}}` plans the release on those environments at once and skips the ones that already have a window of it.

## How the change log fills itself

When an environment is saved with a different app list or Nextcloud version, stackiq compares the stored and the new state and writes one change per difference:

- an app installed, with its version;
- an app updated, from the old to the new version;
- an app removed;
- Nextcloud updated, from the old to the new version.

A report that names the same apps and versions writes nothing. The changes are written in the background, just after the save, and each carries the environment's client.

Each installed app is linked to the application in the catalogue with the same Nextcloud app id. Fill in **Nextcloud app id** on an application (for example `dossiq`) to make the link.

## Health and back-ups

The environment's page shows four more blocks:

- **Health**: one line per service (workplace, sign-in, mail, back-up, test environment, certificate) with its last result, a short text such as the response time, and when it was checked. A new result replaces the old one.
- **Availability**: one line per day with the share of the day the workplace was up and the minutes it was down.
- **Back-ups**: how often a back-up is made, how long back-ups are kept, where the copy is, whether it is encrypted and within how many hours a restore is promised. Fill these in on the environment itself.
- **Back-up runs**: each back-up, database copy, copy to the second site and restore test, with its result and size.

Checks, availability and back-up runs carry the environment's client by themselves. An environment the client runs itself (self-hosted) has none of them: stackiq refuses such a row.

When the workplace check fails twice in a row, **Recent changes** gets a "Workplace outage" line from the first failure. When the check passes again, the same line gets its length, for example "Workplace outage, 50 minutes".

`GET /index.php/apps/stackiq/api/environments/{id}/health?days=30` answers the environment's health in one call. A check whose last result is older than twice its expected interval comes back as `stale`, with the time of that last result, and never counts as passing. The availability over the period (ending yesterday) is the mean over the days that have a record; days without one are listed as unknown and do not count as up. The answer also holds the back-up policy, the last back-up run and the last restore test.

Stackiq records each day itself from the workplace check: the check counts its results and failed results of the day (UTC). The first result on a later date writes the day before as an availability record, with the minutes down (failed results times the check's interval) and that day's incidents; an hourly job writes the day of a check that went quiet. A platform that reports its own figure can write the day directly with basis `platform`.

## Where the data comes from

Integriq reads the instances; stackiq never holds a source's password. Add each instance as a source in integriq first, then set up its feed in the admin settings (tab Exchange, section Environment feed) or with `POST /index.php/apps/stackiq/api/environments/feed` and `{"kind": "instance", "source": "<integriq source slug>"}`. Stackiq fills its flow templates for that source, checks them with OpenRegister's preflight and saves them; when one is refused nothing is saved. Setting up the same source again updates its flows.

| Kind | Flows | Interval |
| --- | --- | --- |
| `instance` (an instance we run) | inventory: version from status.php, enabled apps, users | every hour |
| | probe: status.php answers, how fast, TLS certificate end | every 5 minutes |
| `self-hosted` (run by the client) | public version from status.php and capabilities | once a day, 06:30 |
| `platform` (the platform portal) | inventory: every tenant on the platform with its version and apps, from the portal's `/tenant/inventory` | every hour |

The integriq source's address gives the environment's host, and the source itself is the environment's `sourceRef`: a run updates the environment with that reference, or creates it as planned without a client. A feed never writes the client, status, package, subscription, support tier or hosting party. The Integrations page shows the feed once it is set up. A platform source lists many environments, so each one's `sourceRef` is the source followed by `/` and the tenant id. The platform's checks and back-up runs are not in the portal's inventory yet.

## Uptime probes

Stackiq can check an address itself, without integriq. Give an environment a probe and a background job calls its address every minute (`intervalSeconds`, at least 30, 60 by default). The result is the environment's workplace check, so health, availability and outages work as above.

![An environment whose probe gets HTTP 500: the failed workplace check under Health, the probe's address and interval under Uptime probe](../images/environment-uptime-probe.png)

- **What counts as up**: the expected status (200 by default). A `/status.php` address also has to answer `installed: true` and `maintenance: false`; maintenance reads as a warning. A probe may also ask for a word in the answer (`keyword`) or a JSON value (`json: {path, equals}`).
- **Safety**: only `https`, unless the probe allows `http`. An address that resolves to a private, loopback or link-local address is never called and reads as failed.
- **Limits**: 20 probes per run, 5 at a time, 10 seconds per call, at most 3 redirects. The probe sends the user agent `Stackiq-Probe/<version>`.
- **Paused**: a paused probe is not called and is neither up nor down.
- An environment that integriq already feeds (an instance or platform source) is left to that feed.

### Importing a monitor list

An admin imports a list of monitors in one go. Each row creates an environment with a probe, or updates the probe of the environment that has the same probe address (for a `status.php` address: the same host). Importing the same list again changes nothing.

```json
[
  { "name": "Noorderwaard", "url": "https://noorderwaard.commonground.nu/status.php", "interval": 60, "paused": false },
  { "name": "conduction.nl", "url": "https://www.conduction.nl/", "interval": 300 }
]
```

- Command: `occ stackiq:environment:import-probes monitors.json` (add `--dry-run` to see the counts without saving).
- API: `POST /index.php/apps/stackiq/api/environments/probes/import` with `{"monitors": [...], "mode": "apply"}` (or `"preview"`), admins only.

Both answer how many environments were created, updated and unchanged, and which addresses were refused and why. A new environment starts as planned, without a client: link it to its client on its page.

## Freshness and the staff summary

Every source writes on its own interval, and each write stamps `lastReportedAt` and `reportSource`. Data older than its source's limit reads as stale, with its last time: inventory from the platform or an operator-run instance after 120 minutes, checks after 10 minutes, back-up runs after 26 hours and a self-hosted report after 8 days. An environment that nothing reports (entered by hand) is never stale.

`GET /index.php/apps/stackiq/api/environments/summary` gives launchpad's dashboard one answer: the active environments per kind, the mean availability over the last 30 days of the active hosted environments (with how many had a recorded day and how many read stale), per open release how many environments planned it out of all, app installations per day over the last 7 days with the top app, per client its environments, apps, users and next window, and the environment windows starting in the next 7 days. Only members of the environment staff groups read it (administrators when none are set); anyone else gets 403 before anything is read.

## Environments offered to keepiq

When keepiq hands secrets over to a client, it asks stackiq which environments that client has (`ClientEnvironmentsRequestedEvent`, in-process). Stackiq answers one row per environment of the client that is active or suspended: the environment's id and its address. Planned and retired environments, and environments without a client, are never offered. Without keepiq nothing changes.

## In the client portal

Portaliq reads six collections for the `client` audience: `clientEnvironments`, `clientEnvironmentChecks`, `clientEnvironmentAvailability`, `clientEnvironmentBackups`, `clientMaintenance` and `clientEnvironmentEvents`. Each is scoped on the row's `client` by the pipelinq client id of the signed-in person's portal account (`pipelinq.clientId`); a person without that id reads nothing. Only active and suspended environments are listed. The fields are a whitelist: the source reference, subscription and support contract stay with staff.

## Where the data comes from

Integriq does every outbound call and holds every credential; stackiq stores what it gets. Each source writes on its own interval:

| Source | What it gives | Interval | Stale after |
| --- | --- | --- | --- |
| The platform | inventory, checks and back-up runs of platform environments | 60 minutes, checks 5 minutes, back-ups daily | 120 minutes, 10 minutes, 26 hours |
| An instance you run | `status.php`, the enabled apps and serverinfo (storage, users, active users) | 60 minutes | 120 minutes |
| The probe | whether the workplace answers, and the certificate's end date | 5 minutes | 10 minutes |
| A self-hosted instance | `status.php` and the capabilities, without a credential | daily | 8 days |
| A report to stackiq | see below | when sent, at most once an hour | 8 days |

Integriq never writes the client, status, package, subscription, support tier or hosting party: you own those. An environment that integriq finds for the first time is planned and has no client, so no portal shows it until you link one.

**Active today** is serverinfo's count of users active in the last 24 hours. Serverinfo has no 30-day figure, so **Active users (30 days)** is only filled by hand.

## Reports to stackiq

By default integriq reads a self-hosted instance's public `status.php` and capabilities, which keeps at least its Nextcloud version current. A client that also wants its apps shown opts in to a report. Staff issue a token for the environment (self-hosted and instance environments take one):

```
POST /index.php/apps/stackiq/api/environments/{id}/report-token
```

An administrator can also run `occ stackiq:environment:report-token <environment uuid>`. The answer holds the token once; stackiq keeps only a hash of it, and a new token replaces the old one. The client's instance then posts, without a Nextcloud session:

```
POST /index.php/apps/stackiq/api/environments/report
Authorization: Bearer <token>
{"nextcloudVersion": "31.0.4", "apps": [{"id": "pipelinq", "version": "1.5.2", "enabled": true}]}
```

Only the Nextcloud version and the apps are kept; anything else in the body is ignored, and the client, status and package stay as staff set them. A wrong token answers 401 and counts for Nextcloud's brute-force protection. One report per environment per hour is accepted (a second answers 429); a report older than 8 days reads as stale.

The client does not have to write that request itself. With stackiq installed on its own Nextcloud, an administrator there sets the operator's report address and the token, and stackiq sends the report once a day:

```
occ config:app:set stackiq report_target_url --value="https://<operator>/index.php/apps/stackiq/api/environments/report"
occ config:app:set stackiq report_target_token --value="<token>" --sensitive
```

Nothing is sent while either setting is empty. A refused or failed report is logged as a warning and sent again the next day.

### Back-ups of a Nextcloud AIO box

Nextcloud AIO keeps its back-up result inside its master container, where integriq cannot read it. Until the box reports, its back-up reads as unknown. Give the instance environment a token and let a script on the box post each back-up:

```
POST /index.php/apps/stackiq/api/environments/report
Authorization: Bearer <token>
{"backup": {"kind": "daily", "startedAt": "2026-12-12T02:00:00+01:00", "finishedAt": "2026-12-12T02:41:00+01:00", "result": "succeeded", "sizeBytes": 418000000000}}
```

`kind` is `daily`, `database` or `offsite-copy` (daily when left out), `result` is `succeeded` or `failed`. Each report becomes a back-up run and replaces the environment's back-up check, which then reads ok or failed. The check expects a report every day, so a script that stops turns it stale after two days. An instance's report carries only the back-up: its versions and apps come from integriq.

## Example data

The Conduction example set holds the three client environments of the design boards: Gemeente Zuiddrecht on `zuiddrecht.conduction.cloud`, Veldhuis Engineering self-hosted on `cloud.veldhuis.nl` and Gemeente Noorderwaard on `noorderwaard.commonground.nu`, with their checks, availability, back-ups, changes and planned maintenance. Each finds its client in pipelinq's part of the same set, so install that first: `occ openregister:example-set:install conduction`.
