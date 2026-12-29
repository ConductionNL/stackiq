---
status: done
---

# open-data-publishing Specification

## Purpose
Lets catalogue maintainers publish and depublish software entries and organisation profiles as open data by setting the OpenRegister publicatiedatum, with anonymous visibility governed by the public RBAC read rule and the published representation sanitized of PII and internal fields while carrying reuse metadata such as license and publisher. Published entries are served through the existing OpenCatalogi public read surface, and an anonymous organisation self-registration flow is validated, throttled, and moderated through an admin approval queue.
## Requirements
### Requirement: Catalog entries can be marked as published open data

Catalogue maintainers SHALL be able to publish and depublish software entries
(applicaties/voorzieningen, modules, koppelingen) and organisation profiles
from the stackiq UI. Publishing SHALL set the OpenRegister
`publicatiedatum` field (and clear any `depublicatiedatum`) via a normal
`ObjectService::saveObject()`; depublishing SHALL set `depublicatiedatum` and
clear `publicatiedatum`. Anonymous (public group) visibility SHALL be governed
by the schema RBAC read rule `{group:public, match:{publicatiedatum:{$lte:$now}}}`.
The app SHALL NOT use the removed `@self.published` predicate, SHALL NOT call the
removed `ObjectService::publish()`, and SHALL NOT introduce an app-local
published flag. The action SHALL be available only to users with manage
permission on the entry.

#### Scenario: Maintainer publishes a software entry

@e2e exclude Authenticated write action on the OR object store; covered by PHPUnit PublicationServiceTest (publish sets publicatiedatum) + PublishGateRbacTest (the resulting anon visibility). The publish control is a detail-view action, not its own in-app route the e2e suite drives.

- **WHEN** a user with manage permission chooses "Publish as open data" on a software entry
- **THEN** the entry's `publicatiedatum` is set to now (or a chosen moment) and `depublicatiedatum` is cleared
- **AND** the entry's list/detail view shows a published indicator

#### Scenario: Depublication removes the entry from the public surface

@e2e exclude Authenticated write action + anonymous-visibility contract; covered by PHPUnit PublicationServiceTest (depublish clears publicatiedatum) + PublishGateRbacTest (no longer anon-visible).

- **WHEN** a maintainer depublishes a previously published entry
- **THEN** the entry's `depublicatiedatum` is set and `publicatiedatum` is cleared
- **AND** subsequent anonymous reads of the public surface no longer contain the entry

#### Scenario: User without manage permission cannot publish

@e2e exclude covered by tests/Unit/Controller/PublicationControllerTest.php::testUserWithoutManagePermissionIsRefusedOnForgedPublishAndDepublish (phpunit) — a forged publish or depublish from a user in no publishing group gets 403 and never reaches the service; a server-side contract, not reachable from the in-app router.

- **WHEN** a user without manage permission on an entry attempts the publish action
- **THEN** the action is refused (not offered in the UI; HTTP 403 on a forged request)

### Requirement: Published entries are exposed through the existing public read surface

Published entries SHALL be readable anonymously through the OpenCatalogi
publications API (`/api/{catalogSlug}` family) backed by the
`publicatiedatum<=$now` public RBAC read rule. The app SHALL NOT add bespoke
public catalog-read endpoints. Anonymous discoverability (listing, single read,
search/facets) SHALL be whatever the OC public surface provides — the app
contributes only the catalog mapping and the schema read gate.

#### Scenario: Anonymous consumer lists the published catalog

@e2e exclude Anonymous HTTP contract on the OC publications API; covered by Newman (anonymous GET list/single/negative) per the Playwright-UI-only / Newman-API convention.

- **WHEN** an unauthenticated client requests the catalog through the OpenCatalogi publications API
- **THEN** the response contains exactly the entries whose `publicatiedatum` is set and not in the future
- **AND** each entry is retrievable individually by its stable identifier

#### Scenario: Unpublished entry is not anonymously retrievable

@e2e exclude Anonymous HTTP negative contract; covered by Newman.

- **WHEN** an unauthenticated client requests an entry whose `publicatiedatum` is not set or is in the future (draft, internal, scheduled, or pending registration)
- **THEN** the entry is absent from list responses and a direct fetch returns not-found

### Requirement: Open-data serialization strips internal fields and carries reuse metadata

The published (anonymous-visible) representation of an entry SHALL be a
sanitized projection: no RBAC/ownership metadata, no internal notes, and no
contact-person PII (names, email addresses, phone numbers). It SHALL retain
stable identifiers (UUID, slug) and SHALL carry reuse metadata: a license
(default CC0, configurable via `stackiq/open_data_license`), the
publishing organisation's public name, and a last-modified timestamp. The
projection SHALL be applied at the publication boundary so every consumer of
the published surface (API, federation, sitemap) sees the same shape.

#### Scenario: Published entry contains no PII or internal fields

@e2e exclude Serialization contract; covered by Newman field-level assertions on the anonymous response and PHPUnit serializer tests.

- **WHEN** an entry with contact persons and internal notes is published and read anonymously
- **THEN** the response contains no contact-person names, email addresses, or phone numbers, and no RBAC/ownership metadata
- **AND** the response retains the entry's UUID and slug

#### Scenario: Reuse metadata is present

@e2e exclude Serialization contract; covered by Newman.

- **WHEN** any published entry is read anonymously
- **THEN** the response carries the configured license, the publisher's public organisation name, and a last-modified timestamp

### Requirement: Anonymous organisation self-registration is validated, throttled, and moderated

The anonymous organisation self-registration flow SHALL be validated,
throttled, and moderated. The flow
(`StackiqueService` anonymous path, entering via the OpenConnector
API per `docs/ANONYMOUS_USER_REGISTRATION_USECASE.md`) is governed as a
public intake: input is validated against the organisation and contactpersoon
schemas with caller-supplied ownership/RBAC/published fields stripped; the
intake is rate-limited per remote address via Nextcloud's brute-force
throttler; duplicate pending registrations (same organisation name or contact
email) are refused. A successful registration SHALL create the organisation
with `registratiestatus: 'pending'`, owned by admin, **unpublished** and
invisible to the open-data surface and federation; Nextcloud accounts
provisioned for nested contact persons SHALL be created **disabled**.

#### Scenario: Valid anonymous registration lands in the pending queue

@e2e exclude Unauthenticated intake API flow; covered by Newman (replacing the test_anonymous_registration*.sh harnesses) and PHPUnit service tests.

- **WHEN** an anonymous client submits a valid organisation registration with nested contact persons
- **THEN** the organisation and contact objects are created with pending status, admin ownership, and no `publicatiedatum`
- **AND** the provisioned contact-person Nextcloud accounts are disabled
- **AND** the registration does not appear in any anonymous read surface

#### Scenario: Caller-controlled privileged fields are stripped

@e2e exclude covered by tests/Unit/Service/IntakeModerationTest.php::testEveryForbiddenKeyIsDiscardedAndPendingDefaultsHold (phpunit) — ownership, identity, moderation and publication keys from the caller are dropped and the registration is stored with the pending defaults.

- **WHEN** an anonymous registration payload includes ownership, RBAC, status, or published fields
- **THEN** those fields are discarded server-side and the registration is created with the server-assigned pending defaults

#### Scenario: Repeated submissions are throttled

@e2e exclude covered by tests/Unit/Controller/IntakeControllerTest.php::testASpentBudgetIs429 and ::testADuplicateIs409 (phpunit) — a spent per-address budget is refused with 429 and a duplicate of a pending registration with 409.

- **WHEN** the same remote address submits registrations beyond the throttle limit
- **THEN** further submissions are delayed/rejected by the brute-force throttler
- **AND** a duplicate of a still-pending registration (same organisation name or contact email) is refused with a conflict response

### Requirement: Admins moderate pending registrations through an approval queue

The admin settings SHALL include an approval queue listing pending anonymous
registrations (organisation name, contact persons, submitted date). Approving
a registration SHALL set the organisation to a normal active state (still
unpublished — publication is a separate maintainer decision) and enable the
provisioned contact accounts. Rejecting SHALL remove the registered objects
and delete the disabled accounts. Both outcomes SHALL be logged and SHALL
notify the registrant via the existing email-delivery capability when an
email address was provided.

#### Scenario: Admin approves a pending registration

@e2e exclude DEFERRED — the admin approval-queue UI + approve/reject service paths are the deferred intake-hardening leg (tasks 4.x/5.x); admin settings are admin-only (ADR-004), outside the in-app router the e2e suite drives. To be covered by Playwright/Newman when the queue is built.

- **WHEN** an admin approves a pending registration in the approval queue
- **THEN** the organisation's status becomes active and its contact accounts are enabled
- **AND** the organisation remains unpublished until a maintainer explicitly publishes it

#### Scenario: Admin rejects a pending registration

@e2e exclude DEFERRED — see the approve scenario; the approval queue is the deferred intake-hardening leg, admin-only and outside the e2e router.

- **WHEN** an admin rejects a pending registration
- **THEN** the registration's organisation and contact objects are removed and the disabled accounts are deleted
- **AND** the rejection is recorded in the log

### Requirement: Using the catalogue asks for no payment

Stackiq SHALL be distributed under the EUPL-1.2 licence. Reading the published catalogue and signing an organisation up SHALL ask for no payment, licence key or subscription.

#### Scenario: A municipality uses the catalogue without paying

<!-- @e2e exclude covered by tests/Unit/NoPaymentRequiredTest.php (phpunit) — no price in the app store listing, no licence check or payment step in the code, no payment page in the manifest -->

- **GIVEN** an instance with stackiq installed from the app store
- **WHEN** a municipality signs up and its users browse the catalogue
- **THEN** no step asks for payment, a licence key or a subscription

#### Scenario: The licence is EUPL-1.2

<!-- @e2e exclude covered by tests/Unit/LicenceDeclarationTest.php::testTheAppStoreLicenceIsTheShippedLicence (phpunit) — the licence is a property of the repository files; the test asserts LICENSE is the EUPL 1.2 text and info.xml declares EUPL-1.2 -->

- **GIVEN** the stackiq repository
- **WHEN** a reader opens `LICENSE` and `appinfo/info.xml`
- **THEN** both name EUPL-1.2

### Requirement: Selected entries are published, withdrawn or locked together from the list (REQ-ODP-010)

On the Applications and Services lists, a user who selects entries SHALL get a selection bar with the count and the actions Publish, Withdraw, Lock and Delete. Publish and Withdraw SHALL call the publication endpoint once per entry, so its ownership guard runs for each one. The bar SHALL report how many entries succeeded and list the ones refused with the reason. Lock SHALL lock the selected objects through OpenRegister's lock for the chosen duration.

#### Scenario: A supplier publishes three entries

<!-- @e2e exclude covered by tests/vitest/publicationActions.spec.js::'calls the endpoint once per entry and splits succeeded from refused with the reason' (vitest), tests/vitest/publicationAction.spec.js::'publishes now through the endpoint and shows the Published badge' (vitest) and tests/Unit/Service/PublicationServiceTest.php::testPublishSetsPublicatiedatum (phpunit) — the first publishes three entries and asserts one call each, the second asserts the Published badge after a publish, and the third asserts the publication date is set; each goes red when its part is broken -->
- GIVEN a supplier selects three of its own applications
- WHEN it chooses Publish in the selection bar and confirms
- THEN all three get a publication date of now and show the Published badge

#### Scenario: One entry belongs to someone else
<!-- @e2e exclude covered by tests/vitest/publicationActions.spec.js::runPublication calls the endpoint once per entry and splits succeeded from refused with the reason (vitest) — the ownership refusal is the endpoint's 403; the split into published and refused is the unit under test, and no API this suite can call sets the organisation of a non-admin user -->
- GIVEN a selection of two own applications and one of another supplier
- WHEN the user chooses Publish
- THEN two are published, and the bar says one was refused because the user may not publish it

#### Scenario: Locking for editing
<!-- @e2e exclude covered in part by tests/vitest/publicationSelectionBar.spec.js::opens the withdraw and lock dialogs and tests/vitest/massObjectActions.spec.js::mass object dialogs (vitest): the selection bar opens the lock dialog and the dialog locks each selected object through the store. Not asserted: that others see the objects as locked until the hour has passed, which OpenRegister's lock decides -->
- GIVEN three selected applications
- WHEN the user chooses Lock for 1 hour
- THEN the three objects are locked and others see them as locked until it expires

### Requirement: An entry's page publishes or withdraws that entry (REQ-ODP-011)

An application's or service's detail page SHALL offer Publish when the entry is not published and Withdraw when it is, in its actions menu, for users the publication endpoint allows. Publish SHALL accept "now" or a date. The page SHALL show the publication state as a badge.

#### Scenario: Withdrawing a published application

<!-- @e2e exclude covered by tests/vitest/publicationAction.spec.js::'withdraws through the endpoint and shows Not published' (vitest) and tests/Unit/Service/PublicationServiceTest.php::testDepublishClearsPublicatiedatum (phpunit) — the first withdraws a published entry and asserts the endpoint call and the Not published badge, the second asserts the publication date is cleared and the depublication date set; each goes red when its part is broken -->
- GIVEN a published application of the user's organisation
- WHEN the user chooses Withdraw in the actions menu and confirms
- THEN the endpoint sets the depublication date, the badge changes to Not published and the entry leaves the public catalogue

#### Scenario: A reader without rights

<!-- @e2e exclude covered by tests/vitest/publicationAction.spec.js::'offers no actions to a reader the page does not let edit' and 'offers no actions on a read-only copy from another instance' (vitest) — the tests mount the action for a reader without edit rights and assert the badge shows and no Publish or Withdraw action is rendered -->
- GIVEN a user who may not publish the entry
- WHEN they open its actions menu
- THEN Publish and Withdraw are not offered

### Requirement: Approving a self-registered organisation makes it active (REQ-CLR-010)

Approving a pending registration SHALL set the organisation's registration status and its status to active in one save. User provisioning SHALL then treat the organisation as active.

#### Scenario: An approved organisation can provision its users
@e2e exclude The approval runs through ModerationService; tests/Unit/Service/ModerationServiceTest.php asserts both fields read active after approve.

- **GIVEN** a pending self-registration of Gemeente Voorbeeld
- **WHEN** an admin approves it in the moderation queue
- **THEN** its registration status and its status SHALL both read active

### Requirement: Selected entries are deleted together from the list (REQ-CLR-011)

The catalogue index pages SHALL let a user select several entries and delete them in one action, after a confirmation that names how many entries go.

#### Scenario: An information manager deletes three entries at once
@e2e tests/e2e/workflows/bulk-actions.spec.ts

- **GIVEN** three selected applications on the Applications page
- **WHEN** an information manager chooses Delete and confirms
- **THEN** the three applications SHALL be gone from the list

### Requirement: A new organisation signs itself up on a public form (REQ-CLR-019)

The public sign-up form is the one board SkPublic draws on the portal site; it SHALL post to stackiq's intake endpoint (`POST /api/intake/register`, rate limited, duplicate checked) without an account, and the intake SHALL store the registration without depending on RBAC. The registration SHALL land in the moderation queue as pending. The organisation schema SHALL NOT grant public create outside the intake (decision 29 Nov 2026, option b).

#### Scenario: A supplier signs up without an account
@e2e tests/e2e/workflows/self-registration.spec.ts

- **GIVEN** a visitor who is not signed in
- **WHEN** they fill in the portal's sign-up form for Leverancier B.V. and send it, which posts to the intake
- **THEN** Leverancier B.V. SHALL appear as pending in the admin's moderation queue

#### Scenario: A generic create cannot skip the intake
@e2e exclude An authorisation rule held by OpenRegister; tests/Unit/Settings/OrganisationCreateRuleTest.php asserts the organisation schema grants no public create.

- **GIVEN** an anonymous caller
- **WHEN** it creates an organisation through the OpenRegister objects API
- **THEN** the create SHALL be refused
