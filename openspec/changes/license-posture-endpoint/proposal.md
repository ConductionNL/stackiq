## Why

The `LicensePosture` page derives all its figures in the browser, over several schemas, in a 774-line view. The shared dashboard widgets bind to one endpoint answer, and none exists for this page, so it cannot become manifest config (stackiq#3729).

## What changes

- A read-only route `GET /api/license-posture`, with an optional `organisation` parameter, answers the portfolio open, closed and unknown counts, the open share and the licence mix, weighted by in-production deployment.
- `LicensePostureService` reads the usages and modules with the caller's own rights and `LicensePostureFigures` counts them exactly as `portfolioPosture` in `src/utils/licensePosture.js` does.
- The vendor and organisation parts of the page follow in stackiq#3739.

## Impact

One new controller, service and figures class, one route and its OpenAPI entry. No stored data, no change to the page yet.
