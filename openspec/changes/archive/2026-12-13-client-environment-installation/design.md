# Design: client environment installation

## Context

A client environment is a running Nextcloud. Conduction runs them in three ways, and the record must hold all three without pretending they are alike:

| Kind (`kind`) | Example (board) | Who runs it | What stackiq can know |
| --- | --- | --- | --- |
| `platform` | noorderwaard.commonground.nu (commonground/PtStart) | the Argo platform, a tenant on Nextcloud-base | everything the platform API reports, read-only |
| `instance` | zuiddrecht.conduction.cloud, cloud.conduction.nl (conduction/PtEnvironment) | the operator, one Nextcloud per instance (AIO today) | what the instance's own APIs answer to an operator credential |
| `self-hosted` | cloud.veldhuis.nl (conduction/PtHomeMkb) | the client | only what the client reports |

## Decisions

### D1. One `environment` schema, kind-aware

One schema, `environment`, with a `kind`. Fields that a kind cannot know stay empty for that kind. The portal hides a block whose field is empty and says why (REQ-CES-011, REQ-CES-012). Rejected: three schemas. Every consumer would join three.

### D2. Installed apps are a snapshot on the environment, not usages

`environment.apps` is a list of `{appId, name, installedVersion, enabled, module, firstSeenAt, updatedAt}` written whole by each poll. A usage is a landscape record that people own and classify; 31 environments times 7 to 40 apps polled hourly would bury that landscape in machine rows. The link to the catalogue is `apps[].module`, set when the app id matches a `module` with that Nextcloud app id. Rejected: one usage per installed app. Open for Ruben (Q2): should a usage be created once, on first sight, so the catalogue's landscape shows which clients run which app?

### D3. Changes become events by diff, in stackiq

Integriq writes the current state. Stackiq compares the stored and the incoming app list and Nextcloud version on `object.updated` of an environment, and writes one `environmentEvent` per difference. The source never needs to report history, so a source that only answers "now" (status.php, the app list) still yields a change log. The diff runs in a deferred listener (ADR-078), never inside integriq's write.

### D4. The client is the pipelinq client, stored on every row

`environment.client` holds the UUID of the pipelinq `client` object. Both portals share Conduction's client list, and pipelinq's portal claim `pipelinq.clientId` holds that UUID. Every child row (`environmentEvent`, and the rows of the other changes) carries the same `client`, set by stackiq from its environment on write, never from the request. Portaliq then scopes each collection directly on `client` without a join. `clientName` is a snapshot for staff lists only.

### D5. Hosting party is staff and Conduction-portal data

`hostingParty` ("Procolix, Ede" on conduction/PtEnvironment) is shown on mijn.conduction.nl. commonground.nu surfaces never name an operator or hosting partner, so the `mijn-commonground` site does not render the field (site configuration in portaliq), and the commonground scenario says so.

### D6. Status lifecycle

`status`: `planned` (ordered, not live), `active`, `suspended`, `retired`. A retired environment is kept for its history and is never offered to keepiq or shown as current in a portal.

## Schema sketch (`register.d/client-environment-installation.json`)

`environment` (`x-schema-org: schema:Service`): `name`, `host` (required), `otherHosts[]`, `testHost`, `kind` (`platform`, `instance`, `self-hosted`), `source` (`platform`, `instance`, `self-report`, `manual`), `sourceRef`, `client` (uuid, required unless `status = planned`), `clientName`, `organization` (nc-organisation, optional), `technologyComponent` (optional), `hostingParty`, `hostingLocation` (`NL`, `EU`, `US`, `Elsewhere`), `nextcloudVersion`, `nextcloudEdition`, `packageName`, `subscription` (shillinq subscription uuid), `supportTier`, `supportContract` (uuid of the contract that carries the SLA), `clientSince` (date), `status`, `apps[]`, `storageUsedBytes`, `usersTotal`, `usersActive30d`, `certificateValidUntil`, `identityProvider`, `groupSync`, `secondFactorForAdmins`, `lastReportedAt`, `reportSource`.

`environmentEvent` (`x-schema-org: schema:Event`): `environment`, `client`, `type` (`app-installed`, `app-updated`, `app-removed`, `nextcloud-updated`, `setting-changed`, `incident`, `maintenance-completed`, `restore-test`), `label`, `occurredAt`, `tone` (`change`, `incident`), `appId`, `fromVersion`, `toVersion`, `source`.

Authorization (ADR-022): read and write for the staff groups in the admin setting `environment_staff_groups`; no anonymous read; portal reads only through the contribution (`environment-status-feed`).

## Open questions

- **Q2.** Create a catalogue `usage` on first sight of an app on a client environment (D2)?
- **Q6.** Stackiq's staff Environments page has no board. Draw `stackiq/SkEnvironments` and `SkEnvironmentDetail` first, or build on the generic index and detail page and pixel-match later?
- **Q7.** Is a `self-hosted` client always a pipelinq client (Veldhuis on PtHomeMkb is), or can an app store install without a contract become an environment?
