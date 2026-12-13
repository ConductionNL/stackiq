# Design: environment health and back-ups

## Decisions

### D1. Current state, not a time series, for checks

`environmentCheck` holds one row per environment and service, overwritten by each result: `environment`, `client`, `service` (`workplace`, `sign-in`, `mail`, `backup`, `test-environment`, `certificate`), `state` (`ok`, `warning`, `failed`, `unknown`), `text`, `latencyMs`, `checkedAt`, `expectedIntervalMinutes`. Raw probe results are not kept in OpenRegister: 31 environments probed every five minutes is about 9,000 rows a day for no reader. Rejected: a row per probe.

### D2. Availability is a daily roll-up

`availabilityDay`: `environment`, `client`, `date`, `uptimePercent` (two decimals), `downMinutes`, `incidents[]` (`{startedAt, minutes, text, withinAgreement}`), `basis` (`probe` or `platform`). Stackiq writes it from the workplace check results of that day (a 5-minute probe gives 288 samples) or takes the platform's figure as is. A period figure (30 or 90 days) is the time-weighted mean over its days, computed on read. A day without samples counts as unknown, not as up.

### D3. Back-up policy on the environment, runs as rows

Policy fields on `environment`: `backupSchedule`, `backupRetention` (text, for example "30 dagen, 12 weken, 12 maanden"), `backupLocation`, `backupEncrypted`, `restoreTargetHours`. `backupRun`: `environment`, `client`, `kind` (`daily`, `database`, `offsite-copy`, `restore-test`), `startedAt`, `finishedAt`, `result` (`succeeded`, `failed`, `running`), `sizeBytes`, `text`. The last restore test is the newest `restore-test` row; a restore test also writes a `restore-test` event in the change log.

### D4. Stale is a state

When `checkedAt` is older than twice `expectedIntervalMinutes`, the read answers `state = stale` with the last good time. The portal then shows "niet beschikbaar" with that time (REQ-CES-011). A stale check never counts as up in a roll-up.

### D5. An outage becomes an incident event

When the workplace check stays `failed` for two consecutive results, stackiq writes an `incident` event on the environment with its start; when it recovers, it adds the duration. That is the "Storing zoekserver, 50 minuten, 26 november" line on conduction/PtEnvironment.

## Open questions

- **Q3.** Mail, sign-in and back-up checks need the platform or the instance to report them. For `instance` environments on Nextcloud AIO, AIO's back-up result is not exposed through an API (see `environment-status-feed` Q11). Until it is, those services read `unknown`.
- **Q8.** "Buiten de afspraak gebleven" on conduction/PtEnvironment needs the SLA's maintenance hours to tell planned from unplanned downtime. Is an outage inside a maintenance window always within the agreement?
