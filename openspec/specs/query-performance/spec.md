# query-performance Specification

## Purpose

How stackiq keeps its OpenRegister reads bounded, so that no request, event listener or background job loads a whole register table into memory. Synced from the change bound-unbounded-searchobjects-scans.

## Requirements

### Requirement: Every `searchObjects()` call MUST set an explicit `_limit`
Every call to `OCA\OpenRegister\Service\ObjectService::searchObjects()` from stackiq's `lib/` MUST pass an explicit `_limit` key in its query array.
Omitting `_limit` causes `MagicSearchHandler::searchObjects()` to
call `setMaxResults(null)`, which removes the LIMIT clause entirely and
fetches every row in the target register/schema table into PHP memory.

#### Scenario: A view-index query is bounded

<!-- @e2e exclude covered by tests/Unit/Service/QueryLimitBoundingTest.php::testViewServiceViewIndexQueryCarriesLimit (phpunit) — the query shape is not visible from a page; the test captures the view-index query and asserts a positive _limit -->

- GIVEN `ViewService` builds a query for "all view objects" to populate
  the ArchiMate view index
- WHEN the query array is constructed
- THEN it MUST include an explicit `_limit` value
- AND the value MUST NOT be silently omitted or left to default

#### Scenario: A user-profile event listener does not scan the whole register

<!-- @e2e exclude covered by tests/Unit/EventListener/UserChangedContactSyncListenerTest.php::testANewAddressIsPatchedOntoTheContactFoundByUsername (phpunit) — the test fires an account change and asserts the lookup query filters on the user's username with a bounded _limit -->

- GIVEN a Nextcloud account change event fires for one user
- WHEN `UserChangedContactSyncListener` looks up that user's contact-person
  record
- THEN the query MUST filter directly on the updated user's identifier
- AND MUST NOT rely on an unbounded full-table scan to find the match

#### Scenario: A sync tick that must cover every object pages instead of scanning unbounded

<!-- @e2e exclude covered by tests/Unit/Service/QueryLimitBoundingTest.php::testOrganizationSyncServiceTimeWindowQueryCarriesLimit (phpunit) — the test captures the sync tick's organisation query and asserts the explicit _limit ceiling -->

- GIVEN `OrganizationSyncService` must process every organisation or
  contact-person object during a sync tick
- WHEN more objects exist than fit in one bounded page
- THEN the service MUST page through results via `searchObjectsPaginated()`
  (or an explicit, documented `_limit` ceiling)
- AND MUST NOT issue a single unbounded `searchObjects()` call to cover
  the whole table
