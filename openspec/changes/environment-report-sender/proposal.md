# Environment report sender

## Why

A self-hosted client runs its own Nextcloud, so the operator's stackiq knows only the public `status.php` version of it. Stackiq already accepts a version report from such an instance with a per-environment token (environment-status-feed, REQ-ESF-004), but nothing on the client's side sends one: stackiq's Q5 left the sender open. Without it, portaliq's self-hosted variant (client-environment-status REQ-CES-012) cannot show the client's apps against the app store. Story: ConductionNL/stackiq#3018.

## What changes

- Stackiq installed on the client's own Nextcloud can send that report itself. An administrator sets the operator's report URL and the token the operator issued; a daily background job then posts `{nextcloudVersion, apps: [{id, version, enabled}]}` with `Authorization: Bearer <token>`.
- Nothing is sent while the URL or the token is empty, so an operator's own stackiq never reports anywhere.
- A failed send is logged as a warning and retried on the next run; it never breaks the cron pass.

## Out of scope

- The settings page fields for the URL and token (a follow-up; until then `occ config:app:set stackiq report_target_url` and `report_target_token`).
- The per-block absence wording on the environment pages and the ticket per planned update, which this story also names: separate follow-ups.
