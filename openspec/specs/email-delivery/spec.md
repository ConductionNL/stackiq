---
status: done
---

# email-delivery Specification

## Purpose
Sends the app's transactional notification emails — organisation registration and activation, user creation and update, and test messages — rendering each template and dispatching it via the configured transport, skipping any disabled notification type. Exposes and persists the mail transport, sender, and per-notification configuration and reports whether the email system is fully configured.

## Requirements

### Requirement: The system SHALL send the app's transactional notification emails (REQ-001)

`sendOrganizationRegistrationEmail`, `sendOrganizationActivationEmail`, `sendUserCreationEmail`, `sendUserUpdateEmail`, and `sendTestEmail` MUST render the corresponding template and dispatch the message via the configured transport, returning whether the send succeeded. Sends are skipped when the corresponding notification type is disabled.

#### Scenario: REQ-001 case 1
<!-- @e2e exclude covered by tests/Unit/Service/SymfonyEmailServiceDeliveryTest.php::testAnEnabledUserCreationMailIsDispatched (phpunit) — the mail is sent once to the user and true is returned -->
- WHEN `sendUserCreationEmail(user, org)` is called and the type is enabled
- THEN the user-creation email MUST be dispatched and true returned

#### Scenario: REQ-001 case 2
<!-- @e2e exclude covered by tests/Unit/Service/SymfonyEmailServiceDeliveryTest.php::testADisabledNotificationTypeSendsNothing (phpunit) — a disabled type sends nothing and returns false; the test goes red when the guard is removed -->
- WHEN a notification type is disabled and its send method is called
- THEN the email MUST NOT be sent

### Requirement: The system SHALL expose and persist the mail transport configuration (REQ-002)

`getSenderEmail`/`setSenderEmail`, `getSenderName`/`setSenderName`, `getEmailSettings`, `getAvailableTransports`, `setTransportConfiguration`, `setEnabled`, `setTestReceiverOverride`, the per-type enable toggles (`setOrganizationRegistrationEnabled`, `setOrganizationActivationEnabled`, `setUserCreationEnabled`), and `isEmailSystemConfigured()` MUST read/persist the transport + sender + per-notification configuration and report whether the system is fully configured.

#### Scenario: REQ-002 case 1
<!-- @e2e exclude covered by tests/Unit/Service/SymfonyEmailServiceSettingsTest.php::testSetTransportConfigurationMergesTheTypeWithTheConfig (phpunit) — the transport type and its config are written in one settings update -->
- WHEN `setTransportConfiguration('smtp', cfg)` is called
- THEN the SMTP transport configuration MUST be persisted

#### Scenario: REQ-002 case 2
<!-- @e2e exclude covered by tests/Unit/Service/SymfonyEmailServiceDeliveryTest.php::testCredentialCheckPerTransport (phpunit) — isEmailSystemConfigured reports per transport whether the credentials are present -->
- WHEN `isEmailSystemConfigured()` is called with a sender and transport set
- THEN it MUST report configured

### Requirement: An administrator edits and saves a mail template (REQ-010)

The mail settings SHALL let an administrator open a template, edit it, see the variables it may use, save it through `POST /api/email/templates/{templateName}`, and reset it to the default. Save SHALL report success only when the backend confirms it, and SHALL show the backend's error otherwise. The next mail of that kind SHALL use the saved template.

#### Scenario: Saving an edited activation mail

<!-- @e2e exclude covered by tests/vitest/emailTemplateSave.spec.js::'saves an edited template and says so only when the backend confirms it' and ::'opens each template with what the backend stores' (vitest) — the tests mount the mail section, save an edited activation template and assert the POST body and the success message, and assert a template opens with what the backend stores -->

- GIVEN an administrator edits the activation template
- WHEN they choose Save
- THEN the template is stored, a success message shows, and reopening the template shows the edit

#### Scenario: The backend refuses

<!-- @e2e exclude covered by tests/vitest/emailTemplateSave.spec.js::'shows the backend refusal and no success for an empty template' (vitest) — the test answers the save with the backend's 400 and asserts the error 'Template content is required' and no success message -->

- GIVEN the template content is empty
- WHEN the administrator chooses Save
- THEN the error "Template content is required" shows and no success message appears

#### Scenario: Reset to default

<!-- @e2e exclude covered by tests/vitest/emailTemplateSave.spec.js::'resets to the default, which a save then stores' (vitest) — the test resets the activation template, asserts the GET of its /default and that the following save posts the default text -->

- GIVEN an edited template
- WHEN the administrator chooses Reset to default and saves
- THEN the default text from `GET /api/email/templates/{templateName}/default` is stored

### Requirement: The settings say when mail is not being sent (REQ-011)

When the mail transport is `null` or not configured, the mail settings and the user and group settings SHALL show a warning that registration and activation mails are not sent until a transport is set, with a link to the transport settings.

#### Scenario: A fresh install

<!-- @e2e exclude covered by tests/vitest/emailTransportWarning.spec.js::'shows in the mail settings when the transport is null, and links to the transport' (vitest) — the test mounts the mail settings with the default null transport and asserts the warning that no mail is sent -->

- GIVEN the transport is the default `null`
- WHEN an administrator opens the mail settings
- THEN a warning says no mail is sent until a transport is configured

### Requirement: A new contact's mail leads to the portal sign-in and a first password (REQ-012)

The app setting `portal_sign_in_portal` SHALL name the Portaliq portal contacts sign in to. The mail
variable `login_url` SHALL be that portal's Nextcloud account route
(`portaliq.session.nextcloud` with `portal=<slug>`), built on the server, and Nextcloud's login page
when the setting is empty, portaliq is not installed or the route cannot be built. The
`user_creation` mail SHALL fill `password_reset_url` with Nextcloud's own reset form
(`core.lost.resetform`) and a token created by Nextcloud's `IVerificationToken` with subject
`lostpassword`, bound to the user's e-mail address; stackiq SHALL NOT keep a token or secret of its
own. The `user_creation`, `user_organisation` and `organization_activation` mails SHALL fill
`login_url`, in the default template and in a template an administrator saved, escaped for HTML.
The default new-account mail SHALL link both addresses and SHALL NOT promise a separate password mail.

#### Scenario: A new supplier contact gets a way in
@e2e exclude a mail body; covered by tests/Unit/Service/SymfonyEmailSignInLinksTest.php::testTheNewAccountMailCarriesBothLinks and tests/Unit/Portal/PortalSignInTest.php::testTheFirstPasswordLinkUsesNextcloudsResetToken
- GIVEN `portal_sign_in_portal` is `softwarecatalogus` and stackiq creates a user for Carla of Centric
- WHEN the new-account mail is sent
- THEN it links Nextcloud's form to set her first password, and the portal's sign-in address

#### Scenario: Without a portal
<!-- @e2e exclude login_url placeholder rendered into an outgoing mail; the mail lands in an outside inbox -->
- GIVEN `portal_sign_in_portal` is empty, or portaliq is not installed
- WHEN a mail is sent
- THEN `login_url` is Nextcloud's login page

### Requirement: A contact gets a portal account on the sign-in portal (REQ-013)

When stackiq creates a Nextcloud user for a contact of an organisation and `portal_sign_in_portal`
names a portal, it SHALL dispatch portaliq's `PortalAccountProvisionRequestedEvent` with the user id,
that portal, no organisation, audience `vendor-org` for a Supplier and `participant-org` for a
Municipality, Collaboration or Community, and then `PortalAccountClaimRequestedEvent` writing the
claim `organisationId` with the contact's organisation. It SHALL ask nothing for another
organisation type, without an organisation, without a portal, or when portaliq's events are absent
or predate the Nextcloud provisioning. A refusal SHALL be logged and SHALL NOT stop the user's creation.

#### Scenario: A supplier contact's account
@e2e exclude cross-app typed events; covered by tests/Unit/Portal/PortalSignInTest.php::testASupplierContactGetsAVendorAccountAndTheClaim and tests/Unit/Service/Stackiq/ContactPersonHandlerCreationMailTest.php::testANewContactGetsAPortalAccountAndAFirstPasswordLink
- GIVEN `portal_sign_in_portal` is `softwarecatalogus` and Carla is a new contact of the Supplier Centric
- WHEN stackiq creates her user
- THEN portaliq is asked for a `vendor-org` account on `softwarecatalogus` for `carla`, and the claim `organisationId` is Centric's uuid

#### Scenario: Nothing to ask
<!-- @e2e exclude no portaliq event dispatched on user creation, server-side event plumbing -->
- GIVEN no portal is set, the organisation has another type, or portaliq is too old
- WHEN stackiq creates a user
- THEN no portaliq event is dispatched
