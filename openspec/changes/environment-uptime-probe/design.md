# Design: environment-uptime-probe

ADRs: hydra 001 (data in OpenRegister), 008 (controller, service, mapper), 011 (check OpenRegister first), 012 (nextcloud-vue components), 015 (rate-limit retry), 022 (consume OpenRegister abstractions), 106 (work in a job, never in a request).

## Context

- `environmentCheck` already holds one current row per environment and service, with `checkedAt`, `latencyMs`, `expectedIntervalMinutes`, `failingSince`, `incidentEvent` and the day counters `daySamples` / `dayFailedSamples`.
- `IncidentTransition::decide()` already implements the two-failure rule for the `workplace` service: the first failure sets `failingSince`, the second opens an `incident` event, the first pass closes it with its duration (REQ-EHB-004).
- `AvailabilityDayJob` / `AvailabilityDayWriter` already turn the day counters into `availabilityDay` rows with `basis: probe` (REQ-EHB-003).
- `EnvironmentFreshness` already marks a check older than twice its interval as stale (REQ-EHB-002).
- What is missing is only the producer: nothing calls a URL unless integriq's `environment-probe` flow is set up for a source.

## Decisions

### D1. The probe lives on the environment, not in a new schema
`clientEnvironment.probe` = `{ url, intervalSeconds (default 60, min 30), paused (bool), expect: { status (default 200), keyword?, json?: { path, equals } } }`. One environment has at most one probe; the probe writes the `workplace` check. A separate schema would need its own client scoping and portal filtering, which the environment already has.

### D2. The result goes through the existing check write, so incident and availability logic is reused
`ProbeRunner` builds the check `{ environment, client, service: workplace, state, text, latencyMs, checkedAt, expectedIntervalMinutes: ceil(interval/60) }` and saves it through the same object service path the report intake uses. The object-save listeners run unchanged: `EnvironmentIncidentListener` (calls `IncidentTransition::decide()`), `EnvironmentAvailabilityListener` (day counters through `AvailabilityRollup`) and `EnvironmentHealthRowGuard` (refuses a self-hosted row, REQ-EHB-006). So "two consecutive failures before down" is REQ-EHB-004 as it stands, not new logic.

States: `ok` when every expectation holds; `failed` on a timeout, a connection error, a wrong status, a missing keyword or a JSON mismatch; `warning` when a `status.php` answers `maintenance: true` (planned maintenance is not an outage, same as integriq's flow). The text names the first expectation that failed ("HTTP 503", "maintenance on", "keyword 'Zoeken' missing", "timeout after 10 s").

### D3. One producer per environment
An environment with a `sourceRef` whose integriq probe flow is set up (environment-status-feed task 1) already gets workplace results. The importer does not add a probe to such an environment, and the job skips an environment that has both (logged once). This keeps the day counters from counting two samples per minute.

### D4. The job runs every minute and only does the due probes
`EnvironmentProbeJob` (TimedJob, interval 60 s) lists environments with an unpaused probe and a last `checkedAt` older than the probe's interval, takes at most 20 per run, and runs them through Guzzle's pool (`IClientService`) with a concurrency of 5, a 10 s timeout, no redirects past 3, and the user agent `Stackiq-Probe/<app version>`. 100 probes at 60 s fit: 20 x 5-way parallel per minute worst case is 40 s of wall time at the timeout. A probe that is due but not reached this run is taken first next run (oldest `checkedAt` first).

### D5. The importer matches on the URL and is idempotent
`EnvironmentProbeImport::import(list<{name, url, interval, paused}>)` normalises the URL (lower-case host, no trailing slash), finds the environment by `probe.url` (then by `host` for a `status.php` URL), and creates or updates it. A created environment gets `status: planned`, no client (REQ-ESF-002 still holds: nothing reaches a portal until staff link a client), `source: probe`, `kind: instance` for a `status.php` URL and `kind: website` otherwise. The answer lists created, updated, unchanged and refused rows; a refused row (no https, private address) does not stop the others.

Entry points: `occ stackiq:environment:import-probes <file.json> [--dry-run]` and `POST /api/environments/probes/import` (admin only, same body). Both call the same service.

### D6. Only public addresses
The runner refuses a URL that resolves to a private, loopback or link-local address, and any scheme but https (an admin may allow http per probe with `allowHttp`). This keeps the job from being a request forgery tool inside the cluster.

## Schema changes
- `clientEnvironment.probe` (object, as D1).
- `clientEnvironment.kind` adds `website`; `clientEnvironment.source` adds `probe`.
- No change to `environmentCheck` or `availabilityDay`.

## Open questions
- Q1. Should a probe on an `instance` environment also record the certificate end from the TLS handshake (as integriq's flow does)? Proposed: yes, as a second check `certificate`, in a follow-up; not needed to replace the uptime service.
