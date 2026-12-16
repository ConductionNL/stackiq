import type { APIRequestContext, Page } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Behavioural e2e coverage for the dashboard overview tiles.
 *
 * Surface under test: the "/" dashboard of the manifest shell (the
 * Organisations / Modules / Services / Contracten stat tiles). The tiles are read
 * before and after seeding known objects, so a tile that stopped counting its
 * register fails here.
 *
 * @spec openspec/specs/fe-shell-navigation/spec.md
 */
import { expect, test } from '@playwright/test'
import {
	cleanupByToken,
	createObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import { gotoAppRoute } from './_helpers.ts'

let ctx: APIRequestContext
let config: VoorzieningenConfig

test.beforeAll(async () => {
	ctx = await newApiContext()
	config = await resolveConfig(ctx)
})

test.afterAll(async () => {
	if (!ctx || !config) return
	await cleanupByToken(ctx, config, RUN_ID)
	await ctx.dispose()
})

/** The number a stat tile shows, read off the rendered dashboard. */
async function tileValue(page: Page, label: string): Promise<number> {
	const tile = page
		.locator('div')
		.filter({ hasText: new RegExp(`^${label}\\s*\\d+$`) })
		.last()
	await expect(tile).toBeVisible({ timeout: 30000 })
	const text = (await tile.innerText()).replace(label, '').trim()
	return Number(text)
}

// @e2e fe-shell-navigation::an-information-manager-opens-the-dashboard
test('the dashboard tiles read the number of organisations and applications in the catalogue', async ({
	page,
}) => {
	await gotoAppRoute(page, '/')
	const orgsBefore = await tileValue(page, 'Organisaties')
	const modulesBefore = await tileValue(page, 'Modules')

	await createObject(ctx, config.register, config.organisatie_schema, {
		name: `Tile org ${RUN_ID}`,
		type: 'Supplier',
		status: 'Active',
		contactsUid: `${RUN_ID}-tile`,
	})
	await createObject(ctx, config.register, config.module_schema, {
		name: `Tile app one ${RUN_ID}`,
	})
	await createObject(ctx, config.register, config.module_schema, {
		name: `Tile app two ${RUN_ID}`,
	})

	await gotoAppRoute(page, '/')
	expect(await tileValue(page, 'Organisaties')).toBe(orgsBefore + 1)
	expect(await tileValue(page, 'Modules')).toBe(modulesBefore + 2)
	// The tiles for the other registers keep rendering a number.
	expect(await tileValue(page, 'Services')).toBeGreaterThanOrEqual(0)
	expect(await tileValue(page, 'Contracten')).toBeGreaterThanOrEqual(0)
})
