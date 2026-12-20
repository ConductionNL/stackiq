import type { APIRequestContext, Page } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * The portfolio rationalization report for a seeded organisation: TIME quadrant
 * counts, the gebruik rows with rationale and review date, and the Unclassified
 * group that is shown rather than hidden.
 *
 * @spec openspec/specs/portfolio-rationalization-time/spec.md
 */
import { expect, test } from '@playwright/test'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import { APP_MAIN, gotoAppRoute } from './_helpers.ts'

const orgName = `Portfolio ${RUN_ID.slice(-4)}`
const day = 24 * 60 * 60 * 1000
function isoDay(offset: number): string {
	return new Date(Date.now() + offset * day).toISOString().slice(0, 10)
}
const appName = (suffix: string): string => `${RUN_ID} ${suffix}`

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

/**
 * Open the report through Reports and pick the seeded organisation.
 *
 * @param page The page.
 * @return The report's main region.
 */
async function openReport(page: Page) {
	await gotoAppRoute(page, '/')
	const nav = page.locator('[data-testid="cn-nav"]').first()
	await nav.locator('[data-testid="cn-nav-settings"]').click()
	await nav.locator('[data-testid="cn-nav-entry-ReportsMenu"] a').first().click()
	const main = page.locator(APP_MAIN).first()
	await main
		.locator('[data-testid="cn-report-card"]')
		.filter({
			has: page.locator(
				'.cn-reports-page__card-title:text-is("Portfolio rationalization")',
			),
		})
		.click()
	await main.getByRole('combobox', { name: 'Organisation' }).click()
	await page.getByRole('option').filter({ hasText: orgName }).first().click()
	await expect(main.locator('[data-testid="pr-rows"]')).toBeVisible({
		timeout: 30000,
	})
	return main
}

test.describe('portfolio report with classified usages', () => {
	test.describe.configure({ mode: 'serial' })

	test.beforeAll(async () => {
		api = await newApiContext()
		config = await resolveConfig(api)
		ids.org = await seed('organization', {
			name: orgName,
			type: 'Municipality',
			status: 'Active',
			contactsUid: `${RUN_ID}-portfolio`,
		})
		const base = { consumer: ids.org, provider: ids.org }
		for (const key of ['migrate', 'invest', 'plain']) {
			ids[key] = await seed('module', {
				name: appName(`${key} suite`),
				provider: ids.org,
			})
		}
		ids.oldVersion = await seed('moduleVersion', {
			module: ids.migrate,
			version: '1.0',
			status: 'in use',
			dateEndSupport: isoDay(-30),
		})
		await seed('usage', {
			...base,
			module: ids.migrate,
			moduleVersion: ids.oldVersion,
			timeClassification: 'Migrate',
			timeRationale: `Platform is out of support ${RUN_ID}`,
			timeReviewDate: '2027-03-01',
			startDateInProduction: isoDay(-100),
		})
		await seed('usage', {
			...base,
			module: ids.invest,
			timeClassification: 'Invest',
			startDateInProduction: isoDay(-100),
		})
		await seed('usage', {
			...base,
			module: ids.plain,
			startDateInProduction: isoDay(-100),
		})
	})

	test.afterAll(async () => {
		if (!api) return
		for (const [schema, id] of seeded.reverse()) {
			await deleteObject(api, config.register, schema, id)
		}
		await api.dispose()
	})

	// @e2e portfolio-rationalization-time::user-classifies-a-gebruik-as-migrate-with-a-rationale
	test('a usage classified Migrate sits in the Migrate group with its rationale and review date', async ({
		page,
	}) => {
		const main = await openReport(page)
		const group = main.locator('.pr-group', {
			has: page.locator('.pr-badge', { hasText: /^\s*Migrate\s*$/ }),
		})
		const row = group.locator('[data-testid="pr-row"]', {
			hasText: appName('migrate suite'),
		})
		await expect(row).toBeVisible()
		await expect(row).toContainText(`Platform is out of support ${RUN_ID}`)
		await expect(row).toContainText('2027-03-01')
		// The Invest usage is not in this group.
		await expect(
			group.locator('[data-testid="pr-row"]', {
				hasText: appName('invest suite'),
			}),
		).toHaveCount(0)
	})

	// @e2e portfolio-rationalization-time::unclassified-gebruiken-are-visible-not-hidden
	test('a usage without a classification is listed under Unclassified', async ({
		page,
	}) => {
		const main = await openReport(page)
		const group = main.locator('.pr-group', {
			has: page.locator('.pr-badge', { hasText: /^\s*Unclassified\s*$/ }),
		})
		await expect(
			group.locator('[data-testid="pr-row"]', {
				hasText: appName('plain suite'),
			}),
		).toBeVisible()
	})

	// @e2e portfolio-rationalization-time::report-shows-quadrant-counts-with-eol-and-cost-overlay
	test('the quadrant summary counts each quadrant and flags the usage past end of support', async ({
		page,
	}) => {
		const main = await openReport(page)
		const summary = main.locator('[data-testid="pr-summary-row"]')
		const rowFor = (label: string) =>
			summary.filter({
				has: page.locator('.pr-badge', {
					hasText: new RegExp(`^\\s*${label}\\s*$`),
				}),
			})
		// Columns: quadrant, count, EOL exposed.
		await expect(rowFor('Migrate').locator('td').nth(1)).toHaveText('1')
		await expect(rowFor('Migrate').locator('td').nth(2)).toHaveText('1')
		await expect(rowFor('Invest').locator('td').nth(1)).toHaveText('1')
		await expect(rowFor('Invest').locator('td').nth(2)).toHaveText('0')
		await expect(rowFor('Unclassified').locator('td').nth(1)).toHaveText('1')
		await expect(rowFor('Tolerate').locator('td').nth(1)).toHaveText('0')
	})
})
