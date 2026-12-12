# Tasks: portal actions and sign-in

- [x] 1. `PortalAssertionVerifier`: copy of the fleet reference (petstore/pipelinq), namespace and log prefix changed.
- [x] 2. `ClaimedUsageService::answerAsMember()`: the provider from the usage, membership through OpenRegister's `OrganisationMapper`, the check before the write; `write()` takes the answering user.
- [x] 3. `PortalClaimedUsageController` and routes `POST /api/portal/claimed-usage/accept|decline` (public page, rate limited, brute-force throttled); documented in `openapi.json`.
- [x] 4. `PortalContributionProvider`: `acceptClaimedUsage` and `declineClaimedUsage` row actions on `vendorGebruik`; golden manifest updated.
- [x] 5. `PortalSignIn`: `loginUrl()`, `firstPasswordUrl()` (Nextcloud `IVerificationToken`), `grantAccount()` (portaliq provision and claim events by name).
- [x] 6. `SymfonyEmailService` fills `login_url` and `password_reset_url`; default new-account and activation texts link them; mail goldens updated.
- [x] 7. `ContactPersonHandler` asks for the portal account and passes the first-password link when it creates a user.
- [x] 8. Tests: `PortalClaimedUsageControllerTest`, `ClaimedUsagePortalAnswerTest`, `PortalSignInTest`, `SymfonyEmailSignInLinksTest`, `ContactPersonHandlerCreationMailTest`.
- [x] 9. Settings field for `portal_sign_in_portal`: "Sign-in portal" on the email settings (`portalSignInPortal`, stored as a trimmed slug, anything else clears it); `EmailSettingsGoldenTest::testSignInPortalIsAStoredSlug`, golden re-recorded.
- [x] 10. Remove the old SPA routes K1, K2 and the anonymous reads S6: moved to its own change `retire-old-portal-routes` (open), as this task named.
