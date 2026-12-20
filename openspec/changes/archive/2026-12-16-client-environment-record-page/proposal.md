# Client environment record page

## Why

Board commonground/PtEnvironment draws one environment on its own page: the host as the
heading, a data line under it, then the facts. The client portals link an environment from
other pages (a ticket's "Hoort bij" row, outages) to `/mijn/stackiq/clientEnvironments`, and
portaliq only draws a record heading when a contribution declares a record page for the
collection. Stackiq declares no pages, so portaliq synthesises one list page per collection
and there is no page an environment can open on.

## What changes

- The client contribution declares its pages. A declared page list turns portaliq's
  synthesis off, so stackiq declares the same list pages itself (same ids, same labels),
  and every existing route keeps working.
- A record page `environment` (out of the menu, heading `record`, title field `host`)
  shows one environment. The environment list drops its inline detail block, so a row
  opens on that page.
- Vendor and participant audiences are unchanged.

## Impact

`lib/Portal/PortalContributionProvider.php` only. No schema or register change.
