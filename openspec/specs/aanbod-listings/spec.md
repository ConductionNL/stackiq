---
status: done
---

# aanbod-listings Specification

## Purpose
The offering (aanbod) of an organisation: the modules, services and connections it offers plus the usages it consumes, the acceptance or denial of an offer, and the supplier's answer to a usage claimed of its products. The listing, accept and deny are service operations the MCP tools call; their REST routes are removed, because only the retired tilburg-woo-ui SPA called them. The claimed-usage answer has its own routes (REQ-010).

## Requirements
### Requirement: The system SHALL list aanbod objects for the active organisation (REQ-001)

`AanbodService::getAanbod()` MUST return modules, diensten, and koppelingen where the current organisation is in the `aanbieder` property, plus gebruiks where the current organisation is in the `afnemer` property, excluding objects whose `@self.organisation` equals the current organisation, paginated by `limit`, `offset` and `page`. Without a current organisation it MUST return the empty listing. The former `GET /api/aanbod` is removed.

#### Scenario: A listing for the active organisation
<!-- @e2e exclude covered by tests/Unit/Service/AanbodServicePagingTest.php::testEveryTypeIsSearchedTaggedAndOwnObjectsAreLeftOut (phpunit) — the result carries the results array and the total -->
- GIVEN the active organisation has 5 aanbod objects assigned
- WHEN `getAanbod(['limit' => 20])` is called
- THEN the result MUST contain `results` (array) and `total` (int)

### Requirement: The system SHALL allow accepting an aanbod offer (REQ-002)

`AanbodService::acceptAanbod()` MUST set the offer's `@self.organisation` to the active organisation, allowed only when the active organisation is the offer's `afnemer` (for gebruiks) or `aanbieder` (for modules/diensten/koppelingen), and MUST answer `Operation not allowed` otherwise. The former `PUT /api/aanbod/{uuid}/accept` is removed.

#### Scenario: Another organisation cannot accept
<!-- @e2e exclude covered by tests/Unit/Service/AanbodServiceAcceptDenyTest.php::testOtherOrganisationMayNotAccept (phpunit) — success is false with the Operation not allowed error and saveObject is never called -->
- GIVEN an offer whose afnemer is not the active organisation
- WHEN `acceptAanbod()` is called for it
- THEN the result MUST carry `success: false` and an `Operation not allowed` error, and nothing is written

### Requirement: The system SHALL allow denying an aanbod offer by deletion (REQ-003)

`AanbodService::denyAanbod()` MUST delete the offer when the active organisation is the `afnemer` (for gebruiks) or `aanbieder` (for modules/diensten/koppelingen), and MUST refuse otherwise. The former `DELETE /api/aanbod/{uuid}/deny` is removed.

#### Scenario: The afnemer denies an offer
<!-- @e2e exclude covered by tests/Unit/Service/AanbodServiceAcceptDenyTest.php::testConsumerDeniesAndObjectIsDeleted (phpunit) — the offer is deleted and the result carries deleted true; the test goes red when that flag flips -->
- GIVEN an offer whose afnemer is the active organisation
- WHEN `denyAanbod()` is called for it
- THEN the offer MUST be deleted and the result MUST carry `deleted: true`

### Requirement: A supplier answers the usages claimed of its products (REQ-010)

A supplier's organisation page SHALL show, to members of that supplier, a list "Claimed usage of our offering" with every usage whose provider is the supplier, owned by another organisation and not yet answered: the claiming organisation, product, version, module and claim date, with Accept and Decline. Accept SHALL record `providerResponse: accepted`, Decline `providerResponse: declined`, each with date and user, and SHALL NOT delete the usage. Only members of the supplier SHALL be able to answer; the check SHALL run before the write.

#### Scenario: A supplier accepts a claim
<!-- @e2e exclude covered by tests/Unit/Service/ClaimedUsageServiceTest.php::testTheSupplierAcceptsAClaim (phpunit) and tests/vitest/claimedUsageList.spec.js ('accepts at once and drops the claim from the list', vitest): the service saves providerResponse accepted with the answering user and date, keeps the claimant as owner and deletes nothing, and the list drops the claim; writing another answer than the one asked for fails the unit test -->
- GIVEN Gemeente Zuiddrecht registered that it uses Suite4Gemeenten 10.4 of Centric
- WHEN a Centric user opens Centric's organisation page and chooses Accept on that claim
- THEN the usage records the acceptance and leaves the list

#### Scenario: A supplier declines a claim
<!-- @e2e exclude covered by tests/Unit/Service/ClaimedUsageServiceTest.php::testTheSupplierDeclinesAClaimWithoutDeletingIt (phpunit) and tests/vitest/claimAnswerNotice.spec.js ('says the supplier does not recognise a declined usage, with the date', vitest): the usage is saved with providerResponse declined and never deleted, and the claimant's usage page shows the notice -->
- GIVEN Gemeente Oostmaas claims Key2Financiën 2026.1 of Centric
- WHEN the Centric user chooses Decline and confirms
- THEN the usage stays Oostmaas's record with `providerResponse: declined`, and Oostmaas's usage page says the supplier does not recognise the claim

#### Scenario: Another organisation cannot answer
<!-- @e2e exclude covered by tests/Unit/Service/ClaimedUsageServiceTest.php::testOnlyTheProviderAnswersAClaimOfAnother and tests/Unit/Service/ClaimedUsagePortalAnswerTest.php::testAnyoneElseIsRefusedBeforeAWrite (phpunit): both return forbidden and saveObject is never called; removing the provider check makes each fail -->
- GIVEN a user of Gemeente Zuiddrecht
- WHEN they call accept on a claim of Centric's product
- THEN the call is refused with 403 and nothing is written
