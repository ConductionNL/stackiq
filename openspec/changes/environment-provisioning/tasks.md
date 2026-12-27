# Tasks: environment provisioning

- [ ] 1. `provisioningRequest` schema and order form (REQ-EPR-001). Verify: `ProvisioningRequestServiceTest`, Playwright once the board is drawn.
  - [x] 1a. Schema `provisioningRequest` (`lib/Settings/register.d/environment-provisioning.json`) and `ProvisioningRequestService::order()`: checks the order, refuses a taken address with 422 (environment main or other address, or an order that has not failed), stores status `requested`.
  - [ ] 1b. Order route and form page, after `conduction/StEnvironmentOrder` is drawn.
- [x] 2. Integriq flow to platform.commonground.nu with client credentials; no credential in stackiq (REQ-EPR-002). Verify: flow template test.
  - [x] 2a. Flow template `lib/Settings/flows/environment-provisioning-order.json`: a new `provisioningRequest` in `requested` is posted to the portal source (`POST /tenant/order`); an answer with a pull request number moves it to `pr-open` with that number. Verify: `ProvisioningOrderFlowTemplateTest`.
  - [x] 2b. Install the order flow with the platform source set-up (`EnvironmentFeedService::KINDS`), so one portal source carries both the inventory and the order flow.
- [x] 3. Status flow from PR, Argo and S3 probe (REQ-EPR-003). Verify: `ProvisioningStatusTest`.
  - [x] 3a. `ProvisioningStatus::decide()` (design D2 as a pure decision) and `ProvisioningRequestService::advance()`, which stores the patch and records a ready request's environment as `active`.
  - [x] 3b. Read the signals: flow template `lib/Settings/flows/environment-provisioning-status.json`, installed with the platform source (`EnvironmentFeedService::KINDS`), reads `/tenant/pr-status` and `/tenant/argo-status` every five minutes for each request that is not ready or failed and stores them on the request as `signals`; Verify: `ProvisioningStatusFlowTemplateTest`.
  - [x] 3c. Status job `ProvisioningStatusJob` (every five minutes) runs `ProvisioningStatusRun`: for each request that is not ready or failed and has stored signals, it probes `https://{host}/status.php` once the PR is merged (public addresses only) and calls `advance()`. Verify: `ProvisioningStatusRunTest`, `ProvisioningStatusJobTest`.
- [ ] 4. Named administrator shown on the environment (REQ-EPR-004). Verify: live run in the PR; depends on openwoo-app-config `machine-api-and-deposit`.
- [ ] 5. keepiq secret request and customer-service task (REQ-EPR-005). Verify: `ProvisioningHandoverTest`; depends on keepiq `client-admin-handover`.
- [x] 6. environment-status-feed S1 reads the portal inventory (design D5): `lib/Settings/flows/environment-platform-inventory.json`, kind `platform` in the feed set-up.
- [ ] 7. Nextcloud-base proposal handed to Robert (design.md); not done by an agent.
