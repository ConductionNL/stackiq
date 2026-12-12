---
kind: code
depends_on: []
---

# A supplier answers claimed usage on the portal, and contacts sign in through Portaliq

## Summary

The old tilburg-woo-ui single-page app is retired; Portaliq replaces it. Three things stackiq still
only offered through that app, or not at all:

- A supplier accepting or declining the usage another organisation claims of its product. Inside
  Nextcloud this is `claimedUsage#accept` / `#decline` on the organisation page (REQ-010). Supplier
  contacts work in Portaliq, so the same answer must be possible there.
- A way in for a new contact. The `user_creation` mail advertises `login_url` and
  `password_reset_url`, but stackiq never fills them, and the default mail promises a separate mail
  with password instructions that is never sent.
- A portal account for the contact. Stackiq's portal collections are scoped by the claim
  `organisationId`, but nothing ever writes that claim, so the vendor and participant portal pages
  are empty for everyone.

## What changes

- **Portal actions.** The `vendor-org` contribution declares two endpoint row actions on
  `vendorGebruik`: `acceptClaimedUsage` and `declineClaimedUsage` (`POST`, `rowField: usageId`).
  Portaliq proves the row through the collection's scope and forwards it with its signed
  `X-Portal-Subject` assertion to `POST /api/portal/claimed-usage/accept|decline`.
  `PortalClaimedUsageController` verifies the assertion (`PortalAssertionVerifier`, a copy of the
  fleet reference), requires audience `vendor-org`, and asks `ClaimedUsageService::answerAsMember()`
  to record the answer. The service reads the provider from the usage and accepts the answer only
  when the asserted user is a member of that provider in OpenRegister and another organisation owns
  the usage, before anything is written. The answer is recorded exactly as on the organisation page.
- **Sign-in path.** New app setting `portal_sign_in_portal` names the Portaliq portal contacts sign in
  to. `PortalSignIn` builds:
  - `login_url`: that portal's Nextcloud account route (`portaliq.session.nextcloud?portal=<slug>`),
    or Nextcloud's login page without a portal or without portaliq;
  - `password_reset_url`: Nextcloud's own reset form with a token from `IVerificationToken`
    (subject `lostpassword`, bound to the user's address), the same token Nextcloud's "forgot
    password" uses. Stackiq keeps no token or secret of its own.
  The `user_creation` mail fills both, the `organization_activation` and `user_organisation` mails
  fill `login_url`, and the default new-account text links both instead of promising a second mail.
- **Portal account.** When stackiq creates a contact's Nextcloud user and a portal is set, it asks
  Portaliq (typed events, looked up by name) for an active `nextcloud`-mode account on that portal,
  audience `vendor-org` for a Supplier and `participant-org` for a Municipality, Collaboration or
  Community, and writes the claim `organisationId`. The portal's organisation is left to Portaliq
  (portaliq change `an-app-provisions-on-the-portals-organisation`). A refusal is logged and never
  stops the account creation.

## Participant claims (cleanup item K2)

The old app also let a participant organisation take over (`set-self`) or delete (`deny`) a usage a
supplier registered on its behalf. The current stackiq has no board or screen for that direction:
board SkOrganisation draws only the supplier answering a usage the participant registered itself,
which this change brings to the portal. So no participant portal action is built here; the old
routes are removed in a separate change once this lands. Decision for Ruben: confirm that
supplier-registered usage on behalf of a participant is no longer a flow.

## Out of scope

- A settings field for `portal_sign_in_portal`; until then: `occ config:app:set stackiq portal_sign_in_portal --value=<slug>`.
- Portal accounts for contacts that already have a Nextcloud user (only new users get one).
- A Softwarecatalogus site configuration in Portaliq (search, product detail, GEMMA views, standards, FAQ).

## Depends on

- portaliq `an-app-provisions-on-the-portals-organisation` (portaliq PR #4171). Without it the
  account request is refused and logged; the actions and the mail links work regardless.
