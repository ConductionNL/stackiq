---
kind: build
depends_on:
  - environment-health-and-backups
  - environment-status-feed
---

# Stackiq probes the environments itself over HTTP

## Summary

Stackiq stores and judges health results (REQ-EHB-001 to REQ-EHB-004), but for a hosted environment nothing produces them unless integriq's source probe is set up per source. The environments Conduction watches today are watched by an outside uptime service instead: about 100 public URLs, mostly `https://<tenant>[.accept].commonground.nu/status.php`, plus WOO sites, opencatalogi and conduction.nl, every 60 seconds.

This change lets an environment carry an optional HTTP probe that stackiq runs itself, and an import that turns a monitor list into environments with probes, so the outside service can be switched off.

## Why

Ruben, 18 Dec 2026: "lets also get the monitoring part of our setup up and running and actually monitoring our env that we currently monitor from UptimeRobot".

The URLs are public (`status.php` and web pages), so a probe needs no credential. That keeps the rule of environment-status-feed: stackiq holds no source credential. Integriq stays the route for anything that needs one (inventory, app lists, back-ups).

## What changes

- `clientEnvironment` gets an optional `probe` object: url, interval (seconds, default 60, at least 30), paused, and the expectation (status code, optional keyword, optional JSON path and value). A `status.php` URL defaults to `installed: true` and `maintenance: false`.
- A background job runs the probes that are due, with a small concurrency cap and a 10 second timeout, and writes the `workplace` check of the environment through the existing store. The existing incident and availability logic does the rest: two failed results open an incident (REQ-EHB-004), the first pass closes it, the day rows count the samples (REQ-EHB-003).
- An import, as an occ command and an admin endpoint, takes `[{name, url, interval, paused}]` and creates or updates environments with probes, matched on the URL. A second import changes nothing.
- The environment pages and the "Omgevingen met storing" list show the probe state. A paused probe is neither up nor down.

## Boards

conduction/LpToday ("Omgevingen met storing"), conduction/PtEnvironment.

## Impact

- No other app changes. Integriq's `environment-probe` flow stays for instances whose source needs a credential (certificate end, app password); for one environment only one of the two should run, and the import skips an environment that already has a `sourceRef` probe flow (design D3).
- The coordinator imports the monitor list on cloud after the release; that list is not in this repository.
