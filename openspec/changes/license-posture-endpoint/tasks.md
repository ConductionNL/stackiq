## 1. Backend

- [x] 1.1 Write the OpenSpec change `openspec/changes/license-posture-endpoint/` with the story's scenarios.
- [x] 1.2 Port `portfolioPosture` from `src/utils/licensePosture.js` to `LicensePostureService` (the vendor and organisation parts follow in stackiq#3739).
- [x] 1.3 Route `GET /api/license-posture` with an optional `organisation` parameter.
- [x] 1.4 Unit tests with parity fixtures against the JS util.

## 2. Vendor rollup and organisation report (stackiq#3739)

- [x] 2.1 Port `perVendorRollup` and `perOrganisationPosture` into `LicensePostureFigures`.
- [x] 2.2 Read the contracts in `LicensePostureService` and add `vendors` (and `organisation` for an organisation) to the answer.
- [x] 2.3 Parity tests against the JS util on the 80 seeded catalogues (now with contracts), and service tests.
