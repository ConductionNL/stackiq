# tests/postman: the collections CI runs

The Code Quality caller runs every `*.postman_collection.json` in this folder
(`enable-newman: true`, `newman-collection-path: tests/postman`) against a clean
Nextcloud with openregister main and integriq development. `newman-seed-command`
runs `tests/e2e/ci-seed.sh` first, which imports the stackiq register over the
admin API. Nothing here depends on demo data.

The two older collections, `tests/integration/stackiq.postman_collection.json`
and `tests/magic-mapper-import.postman_collection.json`, stay where they are with
an `@newman exclude` reason: they were written for a developer container's
paths and test OpenRegister's API, not stackiq's routes.

Both collections here cover every route in `appinfo/routes.php` under `/api`
(178 of 178, measured 7 Dec 2026); the ten environment routes added after that
measure are in `stackiq-api-environments.postman_collection.json`. `00 setup` creates the non-admin user
`newman-reach-user` and an app password per user; `99 teardown` revokes them.
Basic auth with the login password costs a slow password hash per request, an
app password does not, which keeps the requests inside the request budget
(`tests/performance/budget.json`, which lists the few routes that need longer and why).

## stackiq-api-read.postman_collection.json

Every GET route. Each route gets:

- the admin call: status and body shape. Routes with an id are called with a
  made-up id, so they assert the error path (404 or 400). Routes that need a
  query parameter answer 400 without it, and that is asserted too.
- an anonymous call that must be refused (401/403) and return no data. The
  `@PublicPage` routes (`/api/openapi.json`, `/api/health`,
  `/api/reviews/aggregate`) assert their anonymous answer instead.
- a non-admin call: 403 where the route is admin-only, otherwise its answer.

`success paths` adds real answers: the module and catalogService CSV exports,
both facet sets, the four organisation reports and the landscape comparison
(admin 200 for the asked organisation, non-admin 403 because they are not a
member), the review aggregate of a subject without reviews, a preference
written, read back, invisible to another user and cleared, and the heartbeat.

## stackiq-api-write-guards.postman_collection.json

Every POST, PUT and DELETE route. It never calls a write that could succeed:

- an anonymous call with an empty JSON body that must be refused (401/403);
  `POST /api/intake/register` is public and asserts its 400 (or 429 once its
  per-address rate limit is reached);
- a non-admin call with an empty body: 403 where the route is admin-only,
  otherwise the 400/404 error path. A non-admin write that would succeed is
  left out;
- where the route takes an id: the admin call with a made-up id, asserting the
  error path (400, 403, 404, or 503 for contract approval, which needs the
  decision-event contract that a clean instance does not have). Both admin
  calls were made twice on the same instance and answered the same.

A write without an id is not called as admin: with an empty body it could
change settings for real.

The `portalClaimedUsage` folder covers the two public portal routes
(`POST /api/portal/claimed-usage/accept` and `/decline`). They only answer a
signed `X-Portal-Subject` assertion, so the folder stores a test signing secret
as portaliq's `jwt_signing_secret` through the provisioning API, signs its own
HS256 assertions in pre-request scripts, and deletes the secret at the end. It
asserts every refusal: no, forged or expired assertion 401, a Nextcloud login
without an assertion 401, another audience 403, no or blank `usageId` 400, an
unknown usage 404. Each 401/404 registers a brute-force attempt for the route
(5 per run); more than 10 within the window answer 429, so reset with
`occ security:bruteforce:reset 127.0.0.1` before re-running locally.

## stackiq-api-environments.postman_collection.json

The ten environment routes that came after the 7 Dec measure: the staff groups
(`/api/settings/environment-staff-groups`), release plans
(`/api/environments/release-plans/{release}`), the self-hosted report and its
token, the feed set-up (`/api/environments/feed`), the staff summary and the
health read (`/api/environments/{id}/health`). Per route:

- the admin answer: the body shape of the reads (staff groups, release plan
  counts, feed status, summary), and the error path of every write (a groups
  value that is no list or names an unknown group, a window that is no object or
  has no environments, a feed set-up without a kind, a report token or health
  read for an unknown environment, a health period outside 1..366).
- the non-admin answer: 403 on the admin-only and staff-only routes, the 404 of
  an unreadable environment on the health read, and 403 for planning a complete
  window (the role check runs after the input check, so the body is valid).
- the anonymous refusal (401, no data). The public report route gets one
  anonymous call without a token (401 `Unknown report token`): it is
  brute-force protected.

Nothing is stored: every write call is refused before it saves. Measured on NC34
(sqlite) with openregister main, 14 Dec 2026: 36 requests, 69 assertions, green
twice; red under each of four mutants (summary staff check off, report-token
staff check inverted, window type check off, health period bound raised).

## Bugs found and fixed (clean NC34 + PG16, 7 Dec 2026)

These answered 500 to a made-up id and now have their calls in
`stackiq-api-write-guards`:

| Route | Was | Now |
|---|---|---|
| `POST /api/compliancy/{id}/verify` | 500 "Could not mark the claim verified", for admin AND for a non-admin | 404 "Claim not found" for admin; 403 for a non-reviewer, checked before any lookup |
| `POST /api/access-review/{contactPersonId}/confirm` | 500 "The access review could not be saved." | 404 "Contact person not found." |
| `POST /api/access-review/{contactPersonId}/withdraw` | 500 "The access review could not be saved." | 404 "Contact person not found." |

OpenRegister throws its `DoesNotExistException` for an unknown id; both catch-alls
now answer it as a missing record instead of a failed save.

## stackiq-api-user-groups-depth.postman_collection.json

Success-path depth for the three role-group setters (`generic`, `organization-admin`,
`super-user` under `/api/settings/user-groups/`): remember the current list, an admin
write echoes the stored list, a read returns it, a string instead of a list is a 400
that changes nothing, and the remembered list is written back so the instance is left
as found. Run locally 13 Dec 2026: 18 of 18 assertions pass; with the controller guard
removed the three malformed-body calls answer 500 and go red.

| Route | Was | Now |
|---|---|---|
| `POST /api/settings/user-groups/{generic,organization-admin,super-user}` with `groups` not a list | 500 (TypeError from the typed service, not caught by `catch (\Exception)`) | 400 `{"success":false,"message":"groups must be a list of group names"}` |

The same collection also covers `POST /api/settings/sync/config` and
`POST /api/settings/general/config` (stored and read back, restored at the end).
Run locally 13 Dec 2026: 29 of 29 assertions pass; with the controller guards removed
the four malformed-body calls go red.

| Route | Was | Now |
|---|---|---|
| `POST /api/settings/sync/config` with `syncTimeWindow` text or a list | 200, stored `abc` or the text `Array` | 400 `syncTimeWindow must be a number` |
| `POST /api/settings/general/config` with `catalogLocation` a list | 500 (TypeError) | 400 `catalogLocation must be a string` |
