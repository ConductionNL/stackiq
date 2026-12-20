// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Data quality (board SkDataQuality): an organisation with one complete and
 * one incomplete application in use, and the page that names what to fix.
 *
 * Seeds an organisation, two applications, a contact person and two usages
 * carrying this run's RUN_ID through the objects API, and removes exactly
 * those rows afterwards. The counting is covered by
 * tests/Unit/Service/DataQualityDerivationTest.php.
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-completeness-score/specs/catalogue-data-quality/spec.md#requirement-req-cdq-003-a-data-quality-page-shows-how-complete-and-current-an-organisation-s-register-is
 */
import type { APIRequestContext } from '@playwright/test'
import type { VoorzieningenConfig } from './_fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from './_fixtures.ts'
import { dismissSupportDialog, gotoAppRoute } from './_ui.ts'

let apiCtx: APIRequestContext
let cfg: VoorzieningenConfig
const seeded: Array<[string, string]> = []
const ids: Record<string, string> = {}
const organisation = `${RUN_ID} municipality`
const incomplete = `${RUN_ID} incomplete application`
const supplierOnly = `${RUN_ID} name and supplier only`
const stale = `${RUN_ID} stale application`

/**
 * Create a row and remember it for cleanup.
 *
 * @param schema The schema slug.
 * @param data The object.
 * @return The new id.
 */
async function seed(schema: string, data: Record<string, unknown>): Promise<string> {
	const id = await createObject(apiCtx, cfg.register, schema, data)
	seeded.push([schema, id])
	return id
}

test.beforeAll(async () => {
	apiCtx = await newApiContext()
	cfg = await resolveConfig(apiCtx)
	ids.org = await seed('organization', {
		name: organisation,
		type: 'Municipality',
	})
	ids.owner = await seed('contactPerson', {
		firstName: 'Marloes',
		lastName: `${RUN_ID} Bakker`,
		organization: ids.org,
	})
	ids.complete = await seed('module', { name: `${RUN_ID} complete application` })
	ids.incomplete = await seed('module', { name: incomplete })
	await seed('usage', {
		consumer: ids.org,
		module: ids.complete,
		status: 'In production',
		businessOwner: ids.owner,
		technicalOwner: ids.owner,
		lastConfirmedAt: new Date().toISOString(),
	})
	await seed('usage', {
		consumer: ids.org,
		module: ids.incomplete,
		status: 'In production',
	})
	ids.supplier = await seed('organization', {
		name: `${RUN_ID} supplier`,
		type: 'Supplier',
	})
	ids.supplierOnly = await seed('module', {
		name: supplierOnly,
		provider: ids.supplier,
	})
	const fourteenMonthsAgo = new Date()
	fourteenMonthsAgo.setMonth(fourteenMonthsAgo.getMonth() - 14)
	ids.stale = await seed('module', {
		name: stale,
		provider: ids.supplier,
		licentietype: 'Open source',
		licence: 'MIT License',
		lastConfirmedAt: fourteenMonthsAgo.toISOString(),
	})
})

/**
 * The stored data quality of an application.
 *
 * @param id The application id.
 * @return Its score, status and last confirmation.
 */
async function quality(
	id: string,
): Promise<{ score: number; status: string; confirmed: string }> {
	const res = await apiCtx.get(
		`/index.php/apps/openregister/api/objects/${cfg.register}/module/${id}`,
	)
	expect(res.ok()).toBe(true)
	const body = await res.json()
	return {
		score: Number(body.qualityScore),
		status: String(body.qualityStatus),
		confirmed: String(body.lastConfirmedAt ?? ''),
	}
}

test.afterAll(async () => {
	if (!apiCtx) return
	for (const [schema, id] of seeded.reverse()) {
		await deleteObject(apiCtx, cfg.register, schema, id)
	}
	await apiCtx.dispose()
})

// @e2e catalogue-data-quality::an-information-manager-finds-what-to-fix-first
test('the Data quality page names the least complete application and what it misses', async ({
	page,
}) => {
	await gotoAppRoute(page, '/datakwaliteit')
	await dismissSupportDialog(page)
	await page.getByRole('combobox', { name: 'Organisation' }).fill(organisation)
	await page
		.locator('.vs__dropdown-option', { hasText: organisation })
		.first()
		.click()

	await expect(page.getByTestId('data-quality-kpis')).toContainText(
		'Register score',
		{ timeout: 30000 },
	)
	await expect(page.getByTestId('data-quality-rules')).toContainText(
		'of 2 meet it',
	)
	const firstRow = page.getByTestId('data-quality-lowest').getByRole('row').nth(1)
	await expect(firstRow).toContainText(incomplete)
	await expect(firstRow).toContainText('Business owner')
})

// @e2e catalogue-data-quality::an-incomplete-application-scores-poor
test('an application saved with only a name and a supplier shows data quality poor in the list', async ({
	page,
}) => {
	await gotoAppRoute(page, `/modules?_search=${encodeURIComponent(supplierOnly)}`)
	await dismissSupportDialog(page)
	const row = page
		.locator('main')
		.first()
		.getByRole('row')
		.filter({ hasText: supplierOnly })
	await expect(row).toHaveCount(1, { timeout: 30000 })
	await expect(row).toContainText(/poor/i)
	expect((await quality(ids.supplierOnly)).status).toBe('poor')
})

// @e2e catalogue-data-quality::an-application-owner-confirms-a-stale-entry
test('confirming a stale fair entry shows today as last confirmed and raises its score', async ({
	page,
}) => {
	const before = await quality(ids.stale)
	expect(before.status).toBe('fair')

	await gotoAppRoute(page, `/modules/${ids.stale}`)
	await dismissSupportDialog(page)
	const main = page.locator('main').first()
	await expect(main.getByText(stale).first()).toBeVisible({ timeout: 30000 })

	const confirm = page
		.getByRole('button', { name: 'Confirm this entry is current' })
		.or(page.getByRole('menuitem', { name: 'Confirm this entry is current' }))
	if (!(await confirm.first().isVisible())) {
		await main.getByRole('button', { name: 'Actions' }).first().click()
	}
	await confirm.first().click()
	await expect(page.getByText('Confirmed as current').first()).toBeVisible({
		timeout: 30000,
	})

	const after = await quality(ids.stale)
	const today = new Date().toISOString().slice(0, 10)
	expect(after.confirmed.slice(0, 10)).toBe(today)
	expect(after.score).toBeGreaterThan(before.score)

	await page.reload()
	await dismissSupportDialog(page)
	// The Data quality card reads `Last confirmed` with today's date (en-US, as the page shows it).
	const shown = new Date().toLocaleDateString('en-US')
	await expect(page.locator('main').first()).toContainText(
		`Last confirmed${shown}`,
		{ timeout: 30000 },
	)
})
