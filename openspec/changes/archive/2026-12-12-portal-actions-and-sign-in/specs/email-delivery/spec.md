# email-delivery Specification (delta)

## ADDED Requirements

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
@e2e exclude covered by tests/Unit/Portal/PortalSignInTest.php::testTheLoginAddressIsThePortalsAccountRoute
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
@e2e exclude covered by tests/Unit/Portal/PortalSignInTest.php::testNothingIsAskedWhenItCannotBeGiven
- GIVEN no portal is set, the organisation has another type, or portaliq is too old
- WHEN stackiq creates a user
- THEN no portaliq event is dispatched
