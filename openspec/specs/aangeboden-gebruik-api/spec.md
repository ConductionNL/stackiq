---
status: done
---

# aangeboden-gebruik-api Specification

## Purpose
Offered-usage (gebruik) records, read scoped to the caller's role, as consumer (afnemer) or as participant, and the caller's claim or removal of their consumer link. The service behind it serves the MCP tools. Its REST routes are removed: only the retired tilburg-woo-ui SPA called them.

@e2e exclude covered by tests/Unit/Service/AangebodenGebruikServiceTest.php::testGetGebruiksWhereAfnemerScopesQueryToCurrentOrg and ::testGetGebruiksWhereAfnemerReturnsEveryRecordOfferedToTheOrg, tests/Unit/Service/AangebodenGebruikTransferDeleteTest.php::testTheConsumerTakesTheUsageOver and ::testTheConsumerDeletesTheUsage (phpunit) — service-level reads and writes used by the MCP tools, with no UI surface; the tests assert the role-scoped listing and the caller's link being set or removed.

## Requirements
### Requirement: The system SHALL list offered-usage records scoped to the caller's role (REQ-001)

`AangebodenGebruikService` MUST offer role-scoped listings: `getGebruiksWhereAfnemer` and `getGebruiksWhereDeelnemers`, each querying OpenRegister with the caller's active-organisation context and returning the usage records. The REST routes that exposed them (`GET /api/aangeboden-gebruik/afnemer`, `/deelnemers` and `GET /api/koppelingen-gebruik/{uuid}`) are removed.

#### Scenario: REQ-001 case 1
@e2e exclude covered by tests/Unit/Service/AangebodenGebruikServiceTest.php::testGetGebruiksWhereAfnemerReturnsEveryRecordOfferedToTheOrg and tests/Unit/Service/AangebodenGebruikAfnemerPaginationTest.php::testEntityRowsAreFilteredByTheirObject (phpunit: the listing returns every record offered to the active organisation and drops the ones it supplies itself)
- WHEN `getGebruiksWhereAfnemer()` is called for an authenticated user
- THEN it MUST return the usage records where the active organisation is the afnemer

### Requirement: The system SHALL allow assigning and removing offered-usage for the caller's active organisation (REQ-002)

`AangebodenGebruikService::setGebruikSelfToActiveOrg(gebruikId)` MUST attach the identified usage to the caller's active organisation; `deleteGebruikAsAfnemer(gebruikId)` MUST remove the caller's consumer link to that usage. The MCP write tools call them; their REST routes (`PUT /api/aangeboden-gebruik/{gebruikId}/set-self`, `DELETE /api/aangeboden-gebruik/{gebruikId}/deny`) are removed.

#### Scenario: REQ-002 case 1
@e2e exclude covered by tests/Unit/Service/AangebodenGebruikTransferDeleteTest.php::testTheConsumerTakesTheUsageOver (phpunit: the saved usage carries the active organisation and the accepting user in `@self`)
- WHEN `setGebruikSelfToActiveOrg(id)` is called
- THEN the usage MUST be linked to the caller's active organisation

#### Scenario: REQ-002 case 2
@e2e exclude covered by tests/Unit/Service/AangebodenGebruikTransferDeleteTest.php::testTheConsumerDeletesTheUsage and ::testAThirdOrganisationCannotDelete (phpunit: the consumer's usage is deleted in its own register and schema, and a third organisation reaches no delete)
- WHEN `deleteGebruikAsAfnemer(id)` is called
- THEN the caller's afnemer link to the usage MUST be removed

