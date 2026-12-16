import type { APIRequestContext } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Behavioural coverage for the dashboard overview and the organisation card.
 *
 * - The dashboard shows the four count tiles, the organisation-management
 *   widget with its link to the organisations page, and the per-object-type
 *   count table with a Manage link per row.
 * - An organisation seeded through the API appears as a card carrying its name,
 *   its type and its status.
 *
 * @spec openspec/specs/fe-shell-navigation/spec.md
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

// @e2e fe-shell-navigation::open-the-dashboard
test('the dashboard shows the count tiles, the organisation widget and the per-type counts', async ({
	page,
}) => {
	await gotoAppRoute(page, '/')
	const main = page.locator('main').first()

	// Four count tiles, each a label followed by a number.
	for (const label of ['Organisaties', 'Modules', 'Services', 'Contracten']) {
		await expect(
			main
				.locator('div')
				.filter({ hasText: new RegExp(`^${label}\\s*\\d+$`) })
				.last(),
		).toBeVisible({ timeout: 30000 })
	}

	// The organisation-management widget and the per-type count table.
	await expect(main.getByText('Beheer van Organisaties')).toBeVisible()
	await expect(main.getByText('Ga naar Organisaties').first()).toBeVisible()
	const applicationRow = main
		.locator('tr')
		.filter({ hasText: /^Application\s*\d/ })
		.first()
	await expect(applicationRow).toContainText(/^Application\s*\d+/)
	await expect(applicationRow.getByText('Manage')).toBeVisible()
})

// @e2e fe-organizations::display-an-organisation-card
test('an organisation is listed as a card with its name, type and status', async ({
	page,
}) => {
	const name = `Card org ${RUN_ID}`
	await createObject(ctx, config.register, config.organisatie_schema, {
		name,
		type: 'Supplier',
		status: 'Active',
	})
	await gotoAppRoute(page, '/organisaties')
	const search = page.getByRole('searchbox').first()
	if (await search.count()) await search.fill(name)
	const card = page
		.locator('div')
		.filter({ hasText: name })
		.filter({ hasText: 'Active' })
		.last()
	await expect(card).toBeVisible({ timeout: 30000 })
	await expect(card).toContainText('Supplier')
	await expect(card).toContainText('Active')
})
