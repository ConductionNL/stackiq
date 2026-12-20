import type { APIRequestContext, Page } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Behavioural e2e coverage for filtering the Organisations list.
 *
 * Surface under test: the table of /organisaties (CnIndexPage) and the
 * per-column filter popovers in its header. Two organisations are seeded, one
 * Supplier and one Municipality; the assertions read the rendered rows.
 *
 * @spec openspec/specs/fe-organizations/spec.md
 */
import { expect, test } from '@playwright/test'
import {
	cleanupByToken,
	createObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import { indexMain, showTable } from '../workflows/_ui.ts'
import { gotoAppRoute } from './_helpers.ts'

const SUPPLIER = `Leverancier ${RUN_ID}`
const MUNICIPALITY = `Gemeente ${RUN_ID}`

let ctx: APIRequestContext
let config: VoorzieningenConfig

test.beforeAll(async () => {
	ctx = await newApiContext()
	config = await resolveConfig(ctx)
	for (const [name, type] of [
		[SUPPLIER, 'Supplier'],
		[MUNICIPALITY, 'Municipality'],
	]) {
		await createObject(ctx, config.register, config.organisatie_schema, {
			name,
			type,
			status: 'Active',
			contactsUid: `${RUN_ID}-${type}`,
		})
	}
})

test.afterAll(async () => {
	if (!ctx || !config) return
	await cleanupByToken(ctx, config, RUN_ID)
	await ctx.dispose()
})

async function openTable(page: Page): Promise<void> {
	await gotoAppRoute(page, '/organisaties')
	await showTable(page)
	await expect(indexMain(page).locator('tr', { hasText: SUPPLIER })).toBeVisible()
	await expect(
		indexMain(page).locator('tr', { hasText: MUNICIPALITY }),
	).toBeVisible()
}

async function openColumnFilter(page: Page, column: string): Promise<void> {
	await indexMain(page)
		.locator('th', { hasText: column })
		.locator('button')
		.last()
		.click()
	await expect(
		page.locator('.cn-column-filter__heading', { hasText: `Filter ${column}` }),
	).toBeVisible()
}

test.describe('fe-organizations list filters', () => {
	// @e2e fe-organizations::a-buyer-finds-the-suppliers
	test('a buyer picks the type Supplier and only suppliers remain', async ({
		page,
	}) => {
		await openTable(page)
		await openColumnFilter(page, 'Organization type')
		await page.getByText('Supplier', { exact: true }).last().click()
		await page.getByRole('button', { name: 'Apply' }).click()
		const rows = indexMain(page).locator('tbody tr')
		await expect(rows.filter({ hasText: SUPPLIER })).toHaveCount(1)
		await expect(rows.filter({ hasText: MUNICIPALITY })).toHaveCount(0)
		await expect(rows.filter({ hasText: 'Municipality' })).toHaveCount(0)
		await expect(rows.filter({ hasText: 'Collaboration' })).toHaveCount(0)
	})

	// @e2e fe-organizations::a-search-narrows-the-list
	test('typing part of a name narrows the list to the matching organisations', async ({
		page,
	}) => {
		await openTable(page)
		await openColumnFilter(page, 'Name')
		await page.getByRole('textbox').last().fill('Leverancier')
		await page.getByRole('button', { name: 'Apply' }).click()
		const rows = indexMain(page).locator('tbody tr')
		await expect(rows.filter({ hasText: SUPPLIER })).toHaveCount(1)
		await expect(rows.filter({ hasText: MUNICIPALITY })).toHaveCount(0)
		await expect(rows.filter({ hasText: 'Gemeente Leiden' })).toHaveCount(0)
	})
})
