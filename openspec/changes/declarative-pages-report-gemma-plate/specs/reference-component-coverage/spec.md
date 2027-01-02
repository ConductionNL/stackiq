## MODIFIED Requirements

### Requirement: REQ-RCC-002 A GEMMA plate shall show the components with their applications, with filters for gaps and overlaps

The GEMMA plate SHALL be a manifest `type: "dashboard"` page over the shared widgets, bound to one
`GET /api/reference-component-coverage` answer, and SHALL NOT be a routed `type: "custom"` page.

#### Scenario: The plate is manifest config
- **Given** the page `GemmaPlate` on `/gemma-plaat`
- **When** it loads
- **Then** the manifest declares it as type:dashboard with the grouped coverage as a grouped-cards widget plus a stat grid, bound to one `GET /api/reference-component-coverage` answer, and `GemmaPlateView` is no longer a routed `type: "custom"` page.

#### Scenario: Every function is still reachable
- **Given** any function the old plate offered (organisation picker, GEMMA view picker kept in the address, four state filters, the peers layer, the download, the truncation warning, the coverage map)
- **When** the new page is live
- **Then** it is still reachable from the page, with the same rights check on the endpoint.

#### Scenario: The plate follows the picked GEMMA view
- **Given** a GEMMA view named in `?view=`
- **When** the endpoint answers
- **Then** the cards sit in the view's own named boxes, and a view that cannot be read leaves the plate on the model's groups.
