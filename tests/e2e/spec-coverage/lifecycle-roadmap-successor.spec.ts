import type { APIRequestContext } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Behavioural e2e coverage for the successor on the portfolio roadmap.
 *
 * A usage that is being phased out and names a planned replacement shows the
 * successor module and the planned date on its roadmap entry, and the
 * successor links to that module's detail page. The link used to select a
 * navigation entry that no longer exists, so clicking it did nothing.
 *
 * Page component under test: src/views/LifecycleRoadmapView.vue.
 *
 * @spec openspec/specs/application-lifecycle-tracking/spec.md
 */
import { expect, test } from '@playwright/test'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import {
	APP_MAIN,
	collectAppErrors,
	expectNoAppErrors,
	navClickTo,
} from './_helpers.ts'
import { LifecycleRoadmapView } from './page-components.ts'

// Short on purpose: the select ellipsises a long option, so its text would no longer match the name.
const orgName = `Successor ${RUN_ID.slice(-4)}`
const day = 24 * 60 * 60 * 1000
/** A date `offset` days from now, as the ISO date the register stores. */
function isoDay(offset: number): string {
	return new Date(Date.now() + offset * day).toISOString().slice(0, 10)
}
/** An application name unique to this run. */
function appName(suffix: string): string {
	return `${RUN_ID} ${suffix}`
}

let api: APIRequestContext
let config: VoorzieningenConfig
const seeded: Array<[string, string]> = []
const ids: Record<string, string> = {}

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

test.beforeAll(async () => {
	api = await newApiContext()
	config = await resolveConfig(api)
	ids.org = await seed('organization', {
		name: orgName,
		type: 'Municipality',
		status: 'Active',
		contactsUid: `${RUN_ID}-successor`,
	})
	ids.old = await seed('module', {
		name: appName('retiring suite'),
		provider: ids.org,
	})
	ids.next = await seed('module', {
		name: appName('successor suite'),
		provider: ids.org,
	})
	await seed('usage', {
		consumer: ids.org,
		provider: ids.org,
		module: ids.old,
		startDateInProduction: isoDay(-400),
		startDateOutPhasing: isoDay(-1),
		plannedReplacement: ids.next,
		plannedReplacementDate: isoDay(90),
	})
})

test.afterAll(async () => {
	if (!api) return
	for (const [schema, id] of seeded.reverse()) {
		await deleteObject(api, config.register, schema, id)
	}
	await api.dispose()
})

// @e2e application-lifecycle-tracking::replacement-is-visible-on-the-roadmap
test('roadmap: a phasing out usage shows its successor and planned date, and the successor opens its module', async ({
	page,
}) => {
	const bag = collectAppErrors(page)
	await navClickTo(page, LifecycleRoadmapView)
	const roadmap = page.locator(APP_MAIN).first().locator('.roadmapView').first()
	await expect(roadmap).toBeVisible({ timeout: 30000 })
	await roadmap.getByRole('combobox', { name: 'Organisation' }).click()
	await page.getByRole('option').filter({ hasText: orgName }).first().click()

	const phasing = roadmap.locator('.rm-group', {
		has: page.getByRole('heading', { name: /^Phasing out/ }),
	})
	const entry = phasing.locator('.rm-entry', {
		hasText: appName('retiring suite'),
	})
	await expect(entry.locator('.rm-entryDates')).toContainText(
		`Planned replacement: ${isoDay(90)}`,
	)
	const successor = entry.locator('.rm-replacement .rm-link')
	await expect(successor).toHaveText(appName('successor suite'))

	await successor.click()
	await expect(page).toHaveURL(new RegExp(`/modules/${ids.next}`), {
		timeout: 30000,
	})

	expectNoAppErrors(bag)
})
