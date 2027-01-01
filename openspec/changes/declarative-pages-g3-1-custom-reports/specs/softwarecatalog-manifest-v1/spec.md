## ADDED Requirements

### Requirement: The Custom reports page is manifest config

The Custom reports page on `/reports/custom` MUST be declared in the manifest as a shared page type (`type: "reports"`) with a card per saved report, a define and run form dialog and a CnDataTable result. It MUST NOT be a routed `type: "custom"` page rendered by `CustomReportsView`.

#### Scenario: The page is declared, not hand-written
- GIVEN the page `CustomReports` on `/reports/custom`
- WHEN it loads
- THEN the manifest declares it as a `type: "reports"` page with cards for the saved reports, a define and run form dialog and a CnDataTable result
- AND `CustomReportsView` is no longer a routed `type: "custom"` page

#### Scenario: Every function stays reachable with the same rights check
- GIVEN any function the Custom reports page offers today (list, define, run and delete a report over one catalogue schema)
- WHEN the new page is live
- THEN it is still reachable from the page
- AND OpenRegister applies the same rights check to it as before
