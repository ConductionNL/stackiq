// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * Stackiq frontend bootstrap.
 *
 * Mounts CnAppRoot with the bundled manifest, registers icons/translations,
 * and primes the router from the manifest pages.
 *
 * @spec openspec/specs/softwarecatalog-manifest-v1/spec.md
 */

import {
	buildManifest,
	createLeanWebHistory,
	defaultPageTypes,
	registerBuiltinDashboardWidgets,
	registerDashboardWidget,
	registerIcons,
	registerTranslations,
	resolveManifestSentinels,
} from '@conduction/nextcloud-vue'
import {
	loadTranslations,
	translatePlural as n,
	translate as t,
} from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { createApp, h } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import ApiDocumentationWidget from './components/api/ApiDocumentationWidget.vue'
import CatalogPanels from './components/CatalogPanels.vue'
import UpcomingMaintenanceWidget from './components/maintenance/UpcomingMaintenanceWidget.vue'
import PortfolioValueFitWidget from './components/portfolio/PortfolioValueFitWidget.vue'
import LandscapeComparisonView from './views/architecture/LandscapeComparisonView.vue'
import CmdbOverview from './views/cmdb/CmdbOverview.vue'
import CoverageViewMapWidget from './views/organisaties/CoverageViewMapWidget.vue'
import customComponents from './customComponents.js'
import appIcons from './icons.js'
import bundledManifest from './manifest.json'
import { loadManifest } from './manifestOverride.js'
import menuLayout from './menu-layout.json'
import pinia from './pinia.js'
import registry from './registry.js'
import { routesFromManifest } from './router.js'
import {
	pointOrganisationPages,
	readOrganisationSource,
} from './utils/organisationSource.js'
import { whenLibraryTranslated } from './utils/whenLibraryTranslated.js'

// Library CSS — must be explicit import (webpack tree-shakes side-effect imports from aliased packages)
// Library CSS: templates/index.php links css/nextcloud-vue.css (LibraryStylesheetCopy in
// webpack.config.js), so the sheet stays parsed between page loads instead of being
// inserted from this bundle as text.
// gridstack is a peerDependency of @conduction/nextcloud-vue that no consumer
// declares. The stylesheet is the silent half: v12 sizes dashboard items with
// `width: var(--gs-column-width)`, so without it every widget renders 0 px wide
// with no console error.
import 'gridstack/dist/gridstack.min.css'
// Global (unscoped) app styles
import './assets/app.css'

// Register library-side icon set + lib translations once at bootstrap.
registerIcons(appIcons)

// nc-vue's `sideEffects: ["**/*.css"]` lets webpack drop the bare imports that
// register the built-in `stat` / `object-table` dashboard widgets, which then
// render "Widget not available". This app uses `stat` and `stats-block` widgets
// in detail-page widget slots, so the explicit call is load-bearing.
registerBuiltinDashboardWidgets()

// The dashboard's info box + the two object-statistics tables, moved out of the
// old hand-written Dashboard view so the dashboard could become a declarative
// `type:"dashboard"` page. The KPI tiles beside it are manifest `stat` widgets.
//
// ⚠️ A dashboard widget TYPE resolves against the LIBRARY's widget catalog (this
// call), not the app's `registry` prop — that one is for page components and
// slot overrides. An unregistered type renders "Widget not available" and logs
// nothing at all.
registerDashboardWidget('catalog-panels', {
	renderer: CatalogPanels,
	defaultContent: {},
	displayName: 'Catalogue panels',
	icon: 'DatabaseOutline',
	card: true,
})
// The portfolio report's value-against-fit plot (declarative-pages-g3-1-portfolio-report):
// no shared scatter widget exists, so the PortfolioReport dashboard mounts this one.
registerDashboardWidget('portfolio-value-fit', {
	renderer: PortfolioValueFitWidget,
	defaultContent: {},
	displayName: 'Business value against technical fit',
	icon: 'ChartBoxOutline',
	card: true,
})
// Planned maintenance on the applications the active organisation uses
// (lifecycle-maintenance-and-supplier-roadmap): it joins the organisation's
// usages to the maintenance windows of their applications.
registerDashboardWidget('upcoming-maintenance', {
	renderer: UpcomingMaintenanceWidget,
	defaultContent: {},
	displayName: 'Planned maintenance',
	icon: 'Calendar',
	card: true,
})
// The CMDB page's body (sharing-itsm-exchange): what stackiq records and does
// not, the service desk exchange status and the admin file import.
registerDashboardWidget('cmdb-overview', {
	renderer: CmdbOverview,
	defaultContent: {},
	displayName: 'CMDB',
	icon: 'Sitemap',
	card: true,
})
// The Compare with the plan page (architecture-future-state-scenarios): today's
// landscape next to the plan on a date, from GET /api/landscape-comparison.
registerDashboardWidget('landscape-comparison', {
	renderer: LandscapeComparisonView,
	defaultContent: {},
	displayName: 'Compare with the plan',
	icon: 'CompareHorizontal',
	card: true,
})
// The API documentation page (sharing-generated-api-docs): the catalogue
// register's OpenRegister document and the app's own, rendered in tabs.
registerDashboardWidget('api-documentation', {
	renderer: ApiDocumentationWidget,
	defaultContent: {},
	displayName: 'API documentation',
	icon: 'Api',
	card: true,
})
// The GEMMA plate page's map (architecture-reference-component-coverage): the
// organisation's coverage drawn on one GEMMA view, under the plate.
registerDashboardWidget('coverage-view-map', {
	renderer: CoverageViewMapWidget,
	defaultContent: {},
	displayName: 'Coverage on a GEMMA view',
	icon: 'Sitemap',
	card: true,
})
// With the app id, a library that reads its strings from stackiq's own
// l10n/<lang>.js (or fetches only the reader's catalogue) can do so; the
// mount waits for a returned promise, because t() is not reactive.
let libraryTranslationsReady = null
try {
	libraryTranslationsReady = registerTranslations({ appId: 'stackiq' })
} catch (e) {
	// Non-fatal — lib translations fall back to English source.
	// eslint-disable-next-line no-console
	console.warn('[stackiq] registerTranslations failed; falling back to English', e)
}

// Fire-and-forget translation load. Some Nextcloud installs (including
// this repo's standard dev container) only allow the JS/CSS allowlist
// through Apache and rewrite everything else to index.php — there's no
// route for /custom_apps/<app>/l10n/<locale>.json so the request 404s.
// `loadTranslations` rejects on 404, so wrapping the Vue mount inside
// its callback meant boot silently failed when translations couldn't
// load. Strings just fall back to their English source on miss; boot
// MUST not depend on this resolving.
/**
 *
 */
function tryLoadTranslations() {
	try {
		const result = loadTranslations('stackiq', () => {})
		if (result && typeof result.then === 'function') {
			result.then(
				() => {},
				() => {},
			)
		}
	} catch {
		// no-op
	}
}

// `require.context` is a WEBPACK build-time API, not CommonJS `require`: the
// bundler rewrites this call at compile time and no `require` exists at
// runtime. eslint's browser globals therefore report `no-undef` correctly —
// the code is right and the linter is right. Scoped to this one identifier so
// a genuinely undefined name elsewhere in the file still fails.
/* global require */
const fragmentCtx = require.context('./manifest.d/', false, /\.json$/)
const fragments = fragmentCtx
	.keys()
	.sort()
	.map((key) => fragmentCtx(key))
const mergedManifest = buildManifest(bundledManifest, fragments, menuLayout)

tryLoadTranslations()

// Pass shallow copies of the registry maps to CnAppRoot. The lib exports
// `defaultPageTypes` (and consumers' `customComponents`) as FROZEN module
// objects, and anything that writes a cache key onto a component definition
// throws "Cannot add property …, object is not extensible" against them.
// Cloning here yields extensible objects without changing the values the lib
// resolves at render time.
const pageTypesProp = { ...defaultPageTypes }
const customComponentsProp = { ...customComponents }
const registryProp = { ...registry }

/**
 * The router base for THIS page load.
 *
 * ⚠️ `generateUrl('/apps/stackiq')` alone is not enough. Nextcloud serves the
 * same app under BOTH `/apps/stackiq/...` and `/index.php/apps/stackiq/...`,
 * but `generateUrl()` returns only the form the instance is configured for. If
 * a visitor arrives on the other form — a bookmark, an emailed deep link, an
 * integration that hardcodes `/index.php` — the path no longer starts with the
 * router base, vue-router cannot resolve it, and the catch-all redirects to
 * `/`. The user lands on the Dashboard with no error: the deep link is
 * silently swallowed.
 *
 * Hash routing never had this, because the route travelled in the fragment and
 * the path prefix was irrelevant. Measured on this app before the fix:
 * `/apps/stackiq/komplianties` rendered Compliance, while
 * `/index.php/apps/stackiq/komplianties` rendered the Dashboard — and that is
 * the form the e2e suite uses, which is how it was caught.
 *
 * So derive the base from the URL actually being served, falling back to
 * `generateUrl()` when the app segment is absent.
 *
 * @return {string} The base path vue-router should strip from the URL.
 */
function routerBase() {
	const match = window.location.pathname.match(/^(.*\/apps\/stackiq)(?:\/|$)/)
	return match ? match[1] : generateUrl('/apps/stackiq')
}

/**
 * Resolve `@resolve:<key>` IAppConfig sentinels in `manifest.pages[].config`
 * (e.g. `@resolve:voorzieningen_register`) APP-SIDE, before the router and
 * CnAppRoot ever read a page's `config.register`.
 *
 * Why we resolve here instead of relying on `useAppManifest`'s built-in
 * backend-merge resolution: this app has no real `/api/manifest` JSON
 * endpoint — Nextcloud's catch-all rewrites that path to the SPA's index
 * HTML (HTTP 200). The lib's legacy `loadFromBackend` branch deep-merges
 * that HTML, fails schema validation, and returns WITHOUT setting the
 * resolved manifest — so the bundled manifest keeps its literal
 * `@resolve:` sentinels and every CnIndexPage fires
 * `GET .../objects/@resolve:voorzieningen_register/<schema>` (404).
 *
 * `resolveManifestSentinels` reads each key from `@nextcloud/initial-state`
 * (zero-network) first; `Application::boot()` provisions
 * `voorzieningen_register` there with the numeric register id. We pass the
 * resolved manifest into the in-memory `useAppManifest({ manifest })`
 * branch, which mounts it synchronously and issues NO backend fetch — so
 * nothing can clobber the resolved sentinels afterwards. When Buildiq is
 * enabled, `loadManifest` merges its stored override delta over the resolved
 * manifest instead (buildiq openbuild-inline-edit-persistence 5.1).
 *
 * @return {Promise<void>}
 * @spec openspec/specs/softwarecatalog-manifest-v1/spec.md
 */
async function bootstrap() {
	const { manifest: sentinelManifest } = await resolveManifestSentinels(
		mergedManifest,
		'stackiq',
	)
	// Once organisations are OpenRegister's shared organisation, the
	// organisation pages read it instead of this app's `organization` schema
	// (stackiq-uses-the-shared-organisation 4.3). Unchanged while they are local.
	const resolvedManifest = pointOrganisationPages(
		sentinelManifest,
		readOrganisationSource(),
	)

	const router = createRouter({
		// History mode: clean path URLs and working deep-links
		// (/apps/stackiq/organisaties/{id}). This relies on the AppHost SPA
		// catch-all serving the SPA index on any sub-path — verified before
		// the switch: /apps/stackiq/organisaties, /contracten and
		// /organisaties/abc-123 all return 200 with the app shell. Without
		// that route a deep link 404s at the SERVER on reload, which is the
		// reason apps fell back to hash mode (fleet #133).
		// The lean history saves the scroll position without a forced layout when the page is left.
		history: createLeanWebHistory(createWebHistory, routerBase()),
		routes: routesFromManifest(resolvedManifest),
	})

	// Without Buildiq: the in-memory branch mounts the already-resolved
	// manifest synchronously, no backend fetch (see bootstrap() docblock for
	// why this app's own /api/manifest is unusable). With Buildiq enabled: the
	// stored Buildiq override delta merges over it (manifestOverride.js).
	const { manifest: manifestRef } = loadManifest(resolvedManifest)

	const app = createApp({
		render() {
			return h(App, {
				manifest: manifestRef.value,
				customComponents: customComponentsProp,
				pageTypes: pageTypesProp,
				registry: registryProp,
			})
		},
	})

	// Vue 3 has no global `Vue.mixin` — `t`/`n` are installed on the app
	// instance so every component still resolves them in templates.
	app.mixin({ methods: { t, n } })
	app.use(pinia)
	app.use(router)

	// ⚠️ Vue 2's `$mount('#content')` REPLACED the matched element; Vue 3's
	// `mount()` renders INSIDE it. `#content` is Nextcloud core's own
	// `layout.user.php` wrapper — under Vue 2 the app replaced it outright,
	// but under Vue 3 the same selector would nest the whole app inside core's
	// chrome. `templates/index.php` already emits the app's own host element,
	// so mount onto that and stop reasoning about which div wins.
	whenLibraryTranslated(libraryTranslationsReady, () => app.mount('#stackiq'))
}

bootstrap()
