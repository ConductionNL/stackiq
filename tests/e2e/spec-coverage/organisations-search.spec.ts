// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * The Organisations page narrows its list by name (fe-organizations).
 *
 * Two organisations are seeded with a run-unique token in their name, one
 * supplier and one municipality, so the search can select exactly them out of
 * whatever else the instance holds.
 *
 * @spec openspec/specs/fe-organizations/spec.md
 */
import type { APIRequestContext } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import { APP_MAIN, gotoAppRoute } from './_helpers.ts'

const TOKEN = `org${RUN_ID.replace(/[^a-z0-9]/gi, '')}`
const SUPPLIER = `${TOKEN} Leverancier BV`
const MUNICIPALITY = `${TOKEN} Gemeente Zuiddrecht`

let ctx: APIRequestContext
let config: VoorzieningenConfig
const seeded: string[] = []

test.beforeAll(async () => {
	ctx = await newApiContext()
	config = await resolveConfig(ctx)
	seeded.push(
		await createObject(ctx, config.register, config.organisatie_schema, {
			naam: SUPPLIER,
			type: 'Leverancier',
		}),
	)
	seeded.push(
		await createObject(ctx, config.register, config.organisatie_schema, {
			naam: MUNICIPALITY,
			type: 'Gemeente',
		}),
	)
})

test.afterAll(async () => {
	if (!ctx || !config) return
	for (const id of seeded) {
		await deleteObject(ctx, config.register, config.organisatie_schema, id)
	}
	await ctx.dispose()
})

// @e2e fe-organizations::a-search-narrows-the-list
test('organisations: typing part of a supplier name leaves only that organisation', async ({
	page,
}) => {
	await gotoAppRoute(page, '/organisaties')
	const main = page.locator(APP_MAIN).first()

	await page.getByRole('button', { name: 'Search and columns' }).first().click()
	const search = page.locator('.app-sidebar').getByRole('textbox').first()
	await expect(search).toBeVisible({ timeout: 30000 })

	await search.fill(TOKEN)
	await expect(main.getByText(SUPPLIER).first()).toBeVisible({ timeout: 30000 })
	await expect(main.getByText(MUNICIPALITY).first()).toBeVisible()

	await search.fill(`${TOKEN} Leverancier`)
	await expect(main.getByText(MUNICIPALITY)).toHaveCount(0, { timeout: 30000 })
	await expect(main.getByText(SUPPLIER).first()).toBeVisible()
})
