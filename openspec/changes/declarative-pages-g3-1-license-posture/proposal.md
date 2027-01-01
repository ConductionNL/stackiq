# The LicensePosture page is manifest config

The `LicensePosture` page on `/license-posture` is a routed `type: "custom"` page (`LicensePostureView`, 774 lines) that derives every figure in the browser from several schemas. Since #3736 and #3739, `GET /api/license-posture` answers the same figures in one request: the portfolio tally and open-source share (`total`, `open`, `closed`, `unknown`, `openShare`, `byLicense`), the per-vendor rollup (`vendors`) and, with `?organisation=<uuid>`, the organisation's open-source-first report (`organisation`). The endpoint checks the signed-in user and refuses an organisation the user may not read with 403.

The page becomes a `type: "dashboard"` page whose widgets all read that one endpoint (`endpointSource`, one request, ConductionNL/nextcloud-vue#3767):

- the open-source share and the open / closed / unknown counts as stat widgets over the answer's tally;
- the per-vendor rollup as a table over `vendors`;
- an organisation selector in the page header whose value (`@workspace.organisation`) is passed as the `organisation` parameter, with the organisation report as a table and stats over `organisation`.

The SaaS subscriptions section (all subscriptions, or only those bought outside IT) is not part of the endpoint's answer yet. Its rows join usages, contracts and modules (`saasSubscriptionRows` in `src/utils/licensePosture.js`), so a plain table over one schema cannot reproduce them. The endpoint answers them as `saas` (application, supplier and organisation names, buying department, bought outside IT, annual cost), and the page shows them as a table with an all / bought-outside-IT control, so no function of the old page is lost.

`LicensePostureView` and its `type: "custom"` registration are removed; its tests move to manifest assertions.

Story: ConductionNL/stackiq#3729, split from ConductionNL/stackiq#3617.

## Found while writing this change

- `vendors[]` carries `vendorId`, `deployments`, `mix` and `annualCost`, but no name; the organisation report's `closedContributors` is a list of module ids. The old view resolved both in the browser. A declared table cannot, so the endpoint answers the names too (first task).
- The pinned `@conduction/nextcloud-vue` (`^2.313.0-dev.30`, installed `dev.32`) already has what the page needs: `pageFilters` with `optionsFrom` for the organisation selector, `endpointSource` on `stat`, `stats-block` and `object-table` widgets, and `@workspace.<key>` tokens in their params.
