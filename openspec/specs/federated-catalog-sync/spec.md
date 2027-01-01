---
status: done
---

# federated-catalog-sync Specification

## Purpose
Federates the software catalog with other instances through an OpenCatalogi directory: it announces the local catalog, discovers and subscribes to peer catalogs, and merges peer entries read-only with source attribution. Only published entries are exposed to the federation, a scheduled background job refreshes subscribed peers and marks unreachable ones stale rather than deleting them, and all outbound requests pass the SSRF guard with a config-gated local allowlist.
## Requirements
### Requirement: Instance registers with an OpenCatalogi directory

The app SHALL register the instance's software catalog with an OpenCatalogi
directory by delegating to OpenCatalogi's `BroadcastService`/`DirectoryService`
(never a bespoke HTTP client). The directory URL SHALL come from the
`stackiq/federation_directory_url` app-config key (default
`https://directory.opencatalogi.nl`). When OpenCatalogi is not installed or
enabled, federation SHALL be reported as unavailable in the admin settings and
no directory traffic SHALL be attempted.

#### Scenario: Admin enables federation and the instance announces itself

@e2e tests/e2e/workflows/federation-settings.spec.ts
- **WHEN** an admin enables federation in the stackiq admin settings with a directory URL configured
- **THEN** the instance's catalog is announced to the directory via the OpenCatalogi broadcast machinery
- **AND** the settings UI shows the registration status (registered / failed with reason)

#### Scenario: OpenCatalogi missing degrades cleanly

<!-- @e2e exclude covered by tests/Unit/Service/Federation/FederationServiceTest.php::testStatusWithoutOpenCatalogi and tests/Unit/Service/FederationServiceTest.php::testUnavailableWithoutOpenCatalogi (phpunit) — the app manager is mocked without opencatalogi because a browser session cannot uninstall it; the test asserts available is false and the message reads unavailable, requires OpenCatalogi, and goes red when the message changes -->

- **WHEN** federation is enabled but the OpenCatalogi app is not installed or not enabled
- **THEN** the federation section reports "unavailable — requires OpenCatalogi" instead of erroring
- **AND** no outbound directory or peer request is made

### Requirement: Only published entries are exposed to the federation

The catalog published to the directory and readable by peers SHALL contain
only software entries (applicaties/voorzieningen, modules, koppelingen) and
organisation profiles whose OpenRegister `publicatiedatum` is set and not in the
future (and not superseded by a `depublicatiedatum`). Visibility SHALL be
enforced by the OpenRegister/OpenCatalogi public RBAC read gate
`{group:public, match:{publicatiedatum:{$lte:$now}}}` (NOT the removed
`@self.published` predicate) — the app SHALL NOT implement its own anonymous
filtering. Publishing an entry to the federation SHALL set `publicatiedatum`
through the app's single publish seam — `PublicationController::publish()`
(route `publication#publish`, `PUT /api/publication/{objectType}/{uuid}/publish`)
delegating to `PublicationService::publish()`, behind that controller's
per-object ownership guard. Federation SHALL NOT own a second publish entry
point: there is one publish model and federation consumes its result, because
the visibility rule above is the same rule that governs anonymous open-data
reads.

#### Scenario: Published entry is visible to a peer

@e2e exclude Cross-instance read path needs two federated NC instances (fed-testbed topology); covered by Newman against the public publications API and PHPUnit service tests.

- **WHEN** a software entry has its `publicatiedatum` set (and not in the future) and a peer pulls this instance's catalog
- **THEN** the entry is present in the peer-readable catalog response

#### Scenario: Draft entry never leaves the instance

@e2e exclude Cross-instance read path needs two federated NC instances; covered by Newman anonymous-read assertions.

- **WHEN** a software entry exists without a `publicatiedatum` (draft/internal)
- **THEN** the peer-readable catalog response does not contain the entry
- **AND** depublishing a previously published entry (set `depublicatiedatum`, clear `publicatiedatum`) removes it from the peer-readable response

### Requirement: Peer catalogs are discoverable and subscribable

The app SHALL list peer organisations' catalogs found in the configured
directory and let an admin subscribe to specific peers. Subscriptions SHALL be
stored in the `stackiq/federation_peers` app-config allowlist. The app
SHALL NOT auto-subscribe to any peer.

#### Scenario: Admin discovers and subscribes to a peer

@e2e exclude Peer discovery requires the OpenCatalogi DirectoryService to return a populated directory listing (fed-testbed topology); the no-OpenCatalogi degradation is covered by PHPUnit FederationServiceTest::testDiscoverPeersDegrades and the subscribe allowlist (federation_peers app-config) by service tests. Federation settings is admin-only (ADR-004), outside the in-app router the e2e suite drives.

- **WHEN** an admin opens the federation settings and the directory lists peer catalogs
- **THEN** the peers are shown with organisation name and instance URL
- **AND** subscribing adds the peer to the allowlist and an unsubscribe control appears

#### Scenario: Unlisted instance cannot be subscribed

@e2e exclude The "peer must be listed in the directory" check needs a populated OpenCatalogi directory to validate against (fed-testbed topology); the directory-membership guard is covered by PHPUnit service tests. Federation settings is admin-only (ADR-004), outside the in-app router the e2e suite drives.

- **WHEN** an admin attempts to add a peer URL that is not present in the directory listing
- **THEN** the subscription is rejected with a message explaining the peer must be listed in the directory

### Requirement: Peer entries are merged read-only with source attribution

Entries pulled from a subscribed peer SHALL be stored as read-only objects
with provenance metadata: `_source.instance` (peer base URL),
`_source.organisation`, and `_source.syncedAt`. All local write paths SHALL
refuse mutation of objects carrying a foreign `_source.instance`. Sync SHALL
never modify locally-created entries; peer pulls SHALL only create, update, or
remove objects originating from that same peer.

#### Scenario: Peer entry shows its source and cannot be edited

<!-- @e2e exclude covered by tests/vitest/provenanceNotice.spec.js::'keeps the organisation page of a mirror read only and shows the notice first' and ::'badges a mirror on the Organisations cards and offers it no edit or delete' (vitest) - what a peer mirrors is an organisation profile (FederationService::PEER_MIRROR_TYPE), so the entry is an organisation; the tests assert the page is read only, the notice comes first, and the cards offer View only -->

- **WHEN** a user views an organisation entry that was merged from a peer catalog
- **THEN** the entry displays the source organisation and instance attribution
- **AND** edit/delete actions are not offered for the entry

#### Scenario: Write attempt against a peer entry is refused server-side

@e2e exclude Forged-request rejection is an HTTP contract; covered by Newman (authenticated PUT/DELETE against a peer-sourced object expecting 403) and PHPUnit.

- **WHEN** a write request targets an object whose `_source.instance` is a peer
- **THEN** the request is rejected with HTTP 403 and the object is unchanged

#### Scenario: Local entries survive a sync untouched

@e2e exclude Backend merge invariant; covered by FederationMergerTest::testALocalEntryWithTheSameNameSurvivesTheSync (phpunit).

- **WHEN** a scheduled sync pulls a peer catalog containing an entry with the same name as a locally-created entry
- **THEN** the local entry is not modified
- **AND** the peer entry is stored as a separate, source-attributed object

### Requirement: Sync runs on a schedule and handles staleness

A background job SHALL pull all subscribed peer catalogs at the interval
configured in `stackiq/federation_sync_interval` (default 3600
seconds), with a per-peer timeout so one unreachable peer cannot block the
rest. After 3 consecutive failed pulls (configurable) a peer's merged entries
SHALL be marked stale (`_source.stale: true`) and surfaced as such — never
silently deleted. Entries are removed only on admin unsubscribe, or when a
healthy peer's catalog no longer lists them.

#### Scenario: Scheduled sync refreshes peer entries

@e2e exclude Background TimedJob execution; covered by FederationSyncJobRunTest::testARunAnnouncesThenPullsEverySubscribedPeer (phpunit) and verified via occ background-job:list in the deploy checklist.

- **WHEN** the federation sync job runs for a subscribed, reachable peer
- **THEN** new peer entries are created, changed entries updated, and entries no longer in the peer catalog removed
- **AND** the per-peer last-sync timestamp and result are recorded for the settings UI

#### Scenario: Unreachable peer marks entries stale instead of deleting

@e2e exclude The 3-strikes staleness transition needs a subscribed peer with merged entries plus a controllably-unreachable endpoint over repeated scheduled sync rounds (background TimedJob + two-instance fed-testbed topology); covered by PHPUnit: FederationServiceTest::testFailureAtThresholdMarksMirrorsStale (threshold crossing marks only that peer's mirrors stale) and FederationMergerTest::testMirrorNoLongerPublishedIsWithdrawn (never deleted).

- **WHEN** a peer has failed 3 consecutive sync rounds
- **THEN** that peer's entries are marked stale and the UI shows a staleness indicator with the last successful sync time
- **AND** the entries remain readable

#### Scenario: Unsubscribing removes the peer's entries

@e2e exclude Unsubscribe-cleanup operates on peer-sourced objects that only exist after a real peer pull (two-instance fed-testbed topology); the "remove that peer's _source.instance entries, leave local entries untouched" invariant is covered by PHPUnit service tests on the merge/cleanup path.

- **WHEN** an admin unsubscribes from a peer
- **THEN** all entries with that peer's `_source.instance` are removed from the local catalog
- **AND** locally-created entries are unaffected

### Requirement: Federation respects the SSRF guard with a config-gated local allowlist

All outbound federation requests (directory, broadcast, peer pulls) SHALL pass
the SSRF guard used by OpenCatalogi federation: private, loopback, and
non-resolvable hosts are refused. For local development and test federation,
the `stackiq/local_federation_hosts` app-config key (comma-separated
hostnames, **empty by default**) SHALL allowlist specific private hosts past
the guard — mirroring the proven `opencatalogi/local_federation_hosts`
pattern. The allowlist SHALL be settable only via server config/occ, not from
the web UI.

#### Scenario: Private peer host is refused by default

@e2e exclude SSRF-guard negative path; covered by PHPUnit tests on the guard and the OC-federation-testbed negative test recipe.

- **WHEN** a sync or subscription targets a private/loopback host and `local_federation_hosts` is empty
- **THEN** the request is refused before any connection is attempted
- **AND** the refusal is logged with the blocked host

#### Scenario: Allowlisted local host is permitted for test federation

<!-- @e2e exclude covered by tests/Unit/Service/FederationServiceTest.php::testLocalFederationAllowlist (phpunit): the host guard lets an allowlisted loopback host through that it refuses by default (mutation-checked); every federation request asks that guard first -->

- **WHEN** `stackiq/local_federation_hosts` contains the target host
- **THEN** federation requests to that host proceed despite it being private/loopback

### Requirement: A pull reads the peer's own published catalogue (REQ-FED-010)

Pulling a peer SHALL fetch that peer's public listing of published entries over HTTP at the peer's address, after the SSRF guard allows the host, following pages up to a configured cap. Only those entries SHALL be merged. A fetch that fails SHALL count as a failure for that peer and SHALL NOT change its mirrors.

#### Scenario: Pulling a reachable peer

<!-- @e2e exclude covered by tests/Unit/Service/FederationServiceTest.php::testPullPeerMergesNewEntries and tests/Unit/Service/Federation/FederationServiceTest.php::testSuccessfulPullAppliesThePlan (phpunit) — the pull reads a peer over HTTP and writes mirrors to the object store; the tests assert the created mirrors carry the peer as source and are not local entries, and go red when no mirror is created -->
- GIVEN the peer catalogus.drechtsteden.nl publishes 1,204 entries
- WHEN an administrator chooses Pull now
- THEN 1,204 mirrors exist for that peer, and none of them is a local entry

#### Scenario: An unreachable peer

<!-- @e2e exclude covered by tests/Unit/Service/Federation/FederationServiceTest.php::testFailedFetchCountsAFailure and tests/Unit/Service/FederationServiceTest.php::testPullPeerMarksStaleAfterFailureThreshold (phpunit) — a peer that does not answer cannot be induced from a browser session; the tests assert the failure count rises, the error is recorded and nothing is merged, and go red when the failure is not recorded -->
- GIVEN the peer apps.wshd.nl does not answer
- WHEN the scheduled pull runs
- THEN its mirrors are unchanged, its failure count rises, and the peers table shows "Error: not reachable"

#### Scenario: A blocked host

<!-- @e2e exclude covered by tests/Unit/Service/Federation/FederationServiceTest.php::testPullPeerRefusesABlockedHost and ::testABlockedHostOrAMissingClientRecordsTheError and tests/Unit/Service/FederationServiceTest.php::testPullPeerBlockedBySsrfGuard (phpunit) — the address check runs before any request leaves the server, so nothing is visible in a browser; the tests assert no request is made and the peer's error is recorded as blocked, and go red when the check is removed -->
- GIVEN a peer address that resolves to a private network
- WHEN a pull runs
- THEN no request is made and the peer shows as blocked

### Requirement: Mirrored entries show where they came from (REQ-FED-011)

The peers table SHALL show per peer its name, address, last successful pull, number of mirrored objects and last error. A mirrored entry SHALL show "From: <peer catalogue name>" with a link to the entry at the peer on its detail page and a source badge in lists, and SHALL offer no edit or delete action.

#### Scenario: A user opens a mirrored organisation
<!-- @e2e exclude covered by tests/vitest/provenanceNotice.spec.js::'says "From:" with the link on the page of a mirror' and ::'keeps the organisation page of a mirror read only and shows the notice first' (vitest) - the notice names the peer catalogue and links to the entry at the peer, and the page is read only, so no edit action is offered; what a peer mirrors is an organisation profile, not an application -->
- GIVEN an organisation mirrored from Softwarecatalogus Drechtsteden
- WHEN a user opens it
- THEN the page says "From: Softwarecatalogus Drechtsteden" with a link to the original, and the edit action is not offered

### Requirement: An admin removes a peer catalogue (REQ-CLR-015)

The exchange settings SHALL offer a remove action per peer, restricted to admins. After removal the next pull SHALL NOT read that peer.

#### Scenario: An admin removes a peer
@e2e tests/e2e/workflows/federation-settings.spec.ts

- **GIVEN** the peer catalogue of Gemeente Buurdorp in the exchange settings
- **WHEN** an admin chooses Remove for that peer
- **THEN** the peer SHALL be gone from the list
- **AND** the next pull SHALL NOT read it
