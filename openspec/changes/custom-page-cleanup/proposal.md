## Why

The `Store` page only redirected to the Features and roadmap page, and that page wrapped the library's roadmap and store pages in a hand-written two-tab component (`FeaturesRoadmapTabs`). The library already has a page type for each, so both can be declared in the manifest and the wrapper can go. This is story ConductionNL/stackiq#3615 of the fleet page cleanup.

## What changes

- `Store` (`/store`) becomes a declarative `type: "store"` page with the app, title and description it had on the Extensions tab.
- `FeaturesRoadmap` (`/features-roadmap`) becomes a declarative `type: "roadmap"` page.
- `FeaturesRoadmapTabs.vue`, its registry entry and its unit spec are deleted. The `/store` redirect is gone: the footer Store entry and old `/store` links open the store page itself.
- The manifest rules in `tests/validate-manifest.js` and the Playwright spec follow.

## Impact

Install stays visible to administrators only (the library default). No other route, menu entry or app linked to the removed redirect.
