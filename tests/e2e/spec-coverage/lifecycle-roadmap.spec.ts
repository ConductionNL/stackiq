// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Behavioural e2e coverage for the portfolio lifecycle roadmap.
 *
 * Page component under test: src/views/LifecycleRoadmapView.vue.
 *
 * Drives the REAL UI of the LifecycleRoadmap manifest custom page: the nav
 * entry reaches the roadmap surface, which is organisation-first (a selector +
 * guidance until an organisation is picked). The phase-derivation, EOL window
 * and grouping/ordering logic are covered exhaustively by the vitest unit
 * tests on the lifecyclePhase utility.
 *
 * LIVE-RUN NOTE: authored against the built app but NOT deployed to the shared
 * dev instance (served app is the main checkout; deploying the worktree to the
 * shared instance is disallowed by policy). Runs green once deployed; here it
 * carries the @e2e traceability the gate requires.
 *
 * @spec openspec/specs/application-lifecycle-tracking/spec.md
 */
import { expect, test } from '@playwright/test'
import type { APIRequestContext } from '@playwright/test'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'
import {
	APP_MAIN,
	collectAppErrors,
	expectNoAppErrors,
	navClickTo,
} from './_helpers.ts'
import { LifecycleRoadmapView } from './page-components.ts'

// @e2e application-lifecycle-tracking::roadmap-groups-and-orders-the-portfolio
test('roadmap: nav entry reaches the organisation-first roadmap surface', async ({
	page,
}) => {
	const bag = collectAppErrors(page)
	await navClickTo(page, LifecycleRoadmapView)

	const main = page.locator(APP_MAIN).first()
	await expect(main).toBeVisible({ timeout: 30000 })

	// LifecycleRoadmapView's own root, not merely "some page rendered". The
	// previous assertion was an OR over two strings either of which a
	// breadcrumb or the nav entry itself satisfies, so it could pass on a page
	// that is not this component at all.
	const roadmap = main.locator('.roadmapView').first()
	await expect(roadmap).toBeVisible({ timeout: 30000 })

	// Its header: the h2 title and the intro that names what the grouping is.
	await expect(
		roadmap.getByRole('heading', { name: 'Portfolio roadmap', level: 2 }),
	).toBeVisible({ timeout: 30000 })
	await expect(roadmap.locator('.rm-intro')).toContainText(
		/grouped by lifecycle phase/i,
	)

	// The refresh control the view owns (it re-runs loadData()).
	//
	// Queried by its ACCESSIBLE NAME, which is the `aria-label` "Refresh data"
	// — not the visible label "Refresh". When an element carries aria-label,
	// that label wins over its text content, so `{ name: 'Refresh', exact: true }`
	// matches nothing. CI caught this; it is also the assertion worth making,
	// because the accessible name is what a screen-reader user hears.
	await expect(
		roadmap.getByRole('button', { name: 'Refresh data', exact: true }).first(),
	).toBeVisible()

	// Organisation-first: the organisation selector is present and, until an
	// organisation is picked, the roadmap groups are NOT rendered — the
	// "Select an organisation" empty state stands in their place.
	await expect(roadmap.locator('.rm-orgSelect')).toBeVisible({ timeout: 30000 })
	await expect(roadmap.getByText('Select an organisation').first()).toBeVisible({
		timeout: 30000,
	})
	await expect(roadmap.locator('.rm-groups')).toHaveCount(0)

	expectNoAppErrors(bag)
})

// Short on purpose: the select ellipsises a long option, so its text would no longer match the name.
const orgName = `Roadmap ${RUN_ID.slice(-4)}`
const day = 24 * 60 * 60 * 1000
/** A date `offset` days from now, as the ISO date the register stores. */
const isoDay = (offset: number): string =>
	new Date(Date.now() + offset * day).toISOString().slice(0, 10)

let api: APIRequestContext
let config: VoorzieningenConfig
const seeded: Array<[string, string]> = []
const ids: Record<string, string> = {}
const appName = (suffix: string): string => `${RUN_ID} ${suffix}`

/**
 * Create a row and remember it for cleanup.
 *
 * @param schema The schema slug.
 * @param data The object.
 * @return The new id.
 */
async function seed(schema: string, data: Record<string, unknown>): Promise<string> {
	const id = await createObject(api, config.register, schema, data)
	seeded.push([schema, id])
	return id
}

test.describe('roadmap with seeded usages', () => {
	test.describe.configure({ mode: 'serial' })

	test.beforeAll(async () => {
		api = await newApiContext()
		config = await resolveConfig(api)
		ids.org = await seed('organization', {
			name: orgName,
			type: 'Municipality',
			status: 'Active',
			contactsUid: `${RUN_ID}-roadmap`,
		})

		// Module, version past its end of support, and a successor module.
		ids.old = await seed('module', {
			name: appName('old suite'),
			provider: ids.org,
		})
		ids.oldVersion = await seed('moduleVersion', {
			module: ids.old,
			version: '1.0',
			status: 'in use',
			dateEndSupport: isoDay(-30),
		})
		ids.next = await seed('module', {
			name: appName('successor suite'),
			provider: ids.org,
		})
		ids.plain = await seed('module', {
			name: appName('plain suite'),
			provider: ids.org,
		})
		ids.undated = await seed('module', {
			name: appName('undated suite'),
			provider: ids.org,
		})

		const base = { consumer: ids.org, provider: ids.org }
		// In production since 100 days, phase-out starts in 100 days: still in production.
		ids.production = await seed('usage', {
			...base,
			module: ids.plain,
			startDateInProduction: isoDay(-100),
			startDateOutPhasing: isoDay(100),
		})
		// Phase-out began yesterday, with a planned replacement and a version whose support ended.
		ids.phasing = await seed('usage', {
			...base,
			module: ids.old,
			moduleVersion: ids.oldVersion,
			startDateInProduction: isoDay(-400),
			startDateOutPhasing: isoDay(-1),
			plannedReplacement: ids.next,
			plannedReplacementDate: isoDay(90),
		})
		// None of the five phase dates.
		ids.unknown = await seed('usage', { ...base, module: ids.undated })
	})

	test.afterAll(async () => {
		if (!api) return
		for (const [schema, id] of seeded.reverse()) {
			await deleteObject(api, config.register, schema, id)
		}
		await api.dispose()
	})

	/**
	 * Open the roadmap and pick the seeded organisation.
	 *
	 * @param page The page.
	 * @return The roadmap root.
	 */
	async function openRoadmap(page: import('@playwright/test').Page) {
		await navClickTo(page, LifecycleRoadmapView)
		const roadmap = page
			.locator(APP_MAIN)
			.first()
			.locator('.roadmapView')
			.first()
		await expect(roadmap).toBeVisible({ timeout: 30000 })
		await roadmap.getByRole('combobox', { name: 'Organisation' }).click()
		await page.getByRole('option').filter({ hasText: orgName }).first().click()
		await expect(roadmap.locator('.rm-groups')).toBeVisible({ timeout: 30000 })
		return roadmap
	}

	// @e2e application-lifecycle-tracking::phase-follows-the-most-recent-past-phase-date
	test('roadmap: a usage derives the most recent phase whose start date has passed', async ({
		page,
	}) => {
		const bag = collectAppErrors(page)
		const roadmap = await openRoadmap(page)

		const production = roadmap.locator('.rm-group', {
			has: page.getByRole('heading', { name: /^In production/ }),
		})
		await expect(
			production.locator('.rm-entry', { hasText: appName('plain suite') }),
		).toBeVisible()
		// Its phase-out date lies ahead, so it is not yet in the phasing out group.
		const phasing = roadmap.locator('.rm-group', {
			has: page.getByRole('heading', { name: /^Phasing out/ }),
		})
		await expect(
			phasing.locator('.rm-entry', { hasText: appName('plain suite') }),
		).toHaveCount(0)
		// The usage whose phase-out start has passed derives as Phasing out, not In production.
		await expect(
			phasing.locator('.rm-entry', { hasText: appName('old suite') }),
		).toBeVisible()
		await expect(
			production.locator('.rm-entry', { hasText: appName('old suite') }),
		).toHaveCount(0)

		expectNoAppErrors(bag)
	})

	// @e2e application-lifecycle-tracking::undated-gebruik-shows-as-unknown-not-hidden
	test('roadmap: a usage without phase dates is listed as Unknown, not hidden', async ({
		page,
	}) => {
		const bag = collectAppErrors(page)
		const roadmap = await openRoadmap(page)

		const unknown = roadmap.locator('.rm-group', {
			has: page.getByRole('heading', { name: /^Unknown/ }),
		})
		await expect(
			unknown.locator('.rm-entry', { hasText: appName('undated suite') }),
		).toBeVisible()

		expectNoAppErrors(bag)
	})

	// @e2e application-lifecycle-tracking::past-end-of-support-shows-an-eol-indicator
	test('roadmap: a usage whose version is past end of support carries the indicator and its date', async ({
		page,
	}) => {
		const bag = collectAppErrors(page)
		const roadmap = await openRoadmap(page)

		const entry = roadmap.locator('.rm-entry', { hasText: appName('old suite') })
		await expect(
			entry.locator('.rm-badge--eol', { hasText: 'End of support passed' }),
		).toBeVisible()
		await expect(entry.locator('.rm-entryDates')).toContainText(
			`End of support: ${isoDay(-30)}`,
		)
		// A usage with no version past its end of support carries no indicator.
		await expect(
			roadmap
				.locator('.rm-entry', { hasText: appName('plain suite') })
				.locator('.rm-badge--eol'),
		).toHaveCount(0)

		expectNoAppErrors(bag)
	})
})
