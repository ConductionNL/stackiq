# portal-contribution Specification (delta)

## ADDED Requirements

### Requirement: A supplier answers a claimed usage from the portal (REQ-PORT-006)

The `vendor-org` manifest SHALL declare the endpoint row actions `acceptClaimedUsage` and
`declineClaimedUsage` (`type: endpoint-forward`, method `POST`, `rowField: usageId`, endpoints
`/apps/stackiq/api/portal/claimed-usage/accept` and `/decline`), and `vendorGebruik` SHALL list both
in `rowActions`. The endpoints SHALL answer 401, and record nothing, without a valid `X-Portal-Subject`
assertion signed with portaliq's `jwt_signing_secret`, and 403 for a subject whose audience is not
`vendor-org`. They SHALL take the user from the assertion's `sub`, never from the request body. The
answer SHALL be recorded only when that user is a member of the usage's `provider` organisation in
OpenRegister and another organisation owns the usage; the check SHALL run before the write. It SHALL
be recorded as on the organisation page (REQ-010): `providerResponse` `accepted` or `declined`, the
date, and the answering user, without deleting the usage. A usage that is not found SHALL answer 404,
a refused answer 403, a missing `usageId` 400.

#### Scenario: A Centric contact accepts a claim on the portal
@e2e exclude server-to-server receiver; the portal button is portaliq's row action. Covered by tests/Unit/Controller/PortalClaimedUsageControllerTest.php::testTheAssertedUserAnswersTheForwardedUsage and tests/Unit/Service/ClaimedUsagePortalAnswerTest.php::testAMemberOfTheProviderAnswers
- GIVEN Gemeente Zuiddrecht registered that it uses Suite4Gemeenten of Centric, and Carla is a member of Centric
- WHEN Carla chooses "Accept claim" on that row in the supplier portal
- THEN the usage records `providerResponse: accepted` by `carla`, and stays Zuiddrecht's record

#### Scenario: Someone outside the provider cannot answer
@e2e exclude a forged forward needs a second organisation's portal session; covered by tests/Unit/Service/ClaimedUsagePortalAnswerTest.php::testAnyoneElseIsRefusedBeforeAWrite
- GIVEN a portal subject who is not a member of the usage's provider, or a usage the provider owns itself
- WHEN the answer is forwarded
- THEN the answer is 403 and nothing is written

#### Scenario: A call without portaliq's assertion
@e2e exclude an API-level refusal; covered by tests/Unit/Controller/PortalClaimedUsageControllerTest.php::testWithoutAValidAssertionNothingIsAnswered
- GIVEN no assertion, a forged, expired or session token
- WHEN the endpoint is called
- THEN the answer is 401, the attempt is throttled, and nothing is answered

## MODIFIED Requirements

### Requirement: Contribution is a declarative, organisatie-scoped read manifest (REQ-PORT-003)

`getContribution(array $subject): ?array` MUST return `null` unless
`$subject['audience']` is `'vendor-org'` or `'participant-org'`. For a served
audience it MUST return a declarative manifest labelled `'Stackiq'` with
READ `collections` scoped by the subject's organisation UUID (each collection
carrying `scopeClaim: organisationId`), an `actions` list that is empty for
`participant-org` and holds the claimed-usage row actions of REQ-PORT-006 for
`vendor-org`, and an empty `notifications` list. The manifest MUST be pure data:
no callbacks, no service calls; all subject identity (subjectRef, audience,
organisation, trust) is server-derived by portaliq and MUST NOT be echoed back or
trusted from the client.

For `vendor-org` the collections MUST be, in order: `vendorDiensten`
(schema `catalogService`, scopeField `provider`); `vendorGebruik` (schema `usage`,
scopeField `provider`, `rowActions` `acceptClaimedUsage` and `declineClaimedUsage`);
`vendorContracts` (schema `catalogContract`, `via: service`, scopeField `provider`,
`minTrust: substantial`); `vendorCompliancy` (schema `compliancy`, `via: module`,
scopeField `provider`).

For `participant-org` the collections MUST be, in order: `participantGebruik`
(schema `usage`, scopeField `consumer`); `participantContracts`
(schema `catalogContract`, `via: usage`, scopeField `consumer`, `minTrust: substantial`).

#### Scenario: Vendor subject receives the vendor manifest

- GIVEN a subject array whose `audience` is `'vendor-org'` with a subjectRef, organisation and trust level
- WHEN `getContribution($subject)` is called
- THEN it returns a manifest labelled `'Stackiq'` whose collections are exactly `vendorDiensten`, `vendorGebruik`, `vendorContracts`, `vendorCompliancy`
- AND `vendorContracts` declares `via: service`, scopeField `provider`, and `minTrust: substantial`
- AND `vendorCompliancy` declares `via: module` and scopeField `provider`
- AND `actions` holds exactly `acceptClaimedUsage` and `declineClaimedUsage`, and `notifications` is empty
- @e2e exclude manifest is consumed and rendered by portaliq, not by any stackiq UI — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

#### Scenario: Participant subject receives the participant manifest

- GIVEN a subject array whose `audience` is `'participant-org'`
- WHEN `getContribution($subject)` is called
- THEN it returns a manifest whose collections are exactly `participantGebruik` (scopeField `consumer`) and `participantContracts` (`via: usage`, scopeField `consumer`)
- AND `actions` and `notifications` are both empty
- @e2e exclude manifest consumed by portaliq, no stackiq UI surface — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

#### Scenario: Unserved audience receives null

- GIVEN a subject array whose `audience` is `'client'` (or any unserved value, or absent)
- WHEN `getContribution($subject)` is called
- THEN it returns `null`
- @e2e exclude backend-only fail-closed filter with no stackiq UI surface — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)
