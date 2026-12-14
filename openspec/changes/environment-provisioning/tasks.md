# Tasks: environment provisioning

- [ ] 1. `provisioningRequest` schema and order form (REQ-EPR-001). Verify: `ProvisioningRequestServiceTest`, Playwright once the board is drawn.
- [ ] 2. Integriq flow to platform.commonground.nu with client credentials; no credential in stackiq (REQ-EPR-002). Verify: flow template test.
- [ ] 3. Status flow from PR, Argo and S3 probe (REQ-EPR-003). Verify: `ProvisioningStatusTest`.
- [ ] 4. Named administrator shown on the environment (REQ-EPR-004). Verify: live run in the PR; depends on openwoo-app-config `machine-api-and-deposit`.
- [ ] 5. keepiq secret request and customer-service task (REQ-EPR-005). Verify: `ProvisioningHandoverTest`; depends on keepiq `client-admin-handover`.
- [ ] 6. environment-status-feed S1 reads the portal inventory (design D5).
- [ ] 7. Nextcloud-base proposal handed to Robert (design.md); not done by an agent.
