// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * An organisation is registered with its type on the Organisations page
 * (fe-organizations, "An organisation is registered with its type").
 *
 * The organisation is named with a run-unique token and removed in afterAll,
 * so the spec does not depend on demo data.
 *
 * @spec openspec/specs/fe-organizations/spec.md
 */
import type { APIRequestContext, Page } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

import { expect, test } from '@playwright/test'
import {
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import { APP_MAIN, gotoAppRoute } from './_helpers.ts'

const TOKEN = `reg${RUN_ID.replace(/[^a-z0-9]/gi, '')}`
const COOPERATION = `${TOKEN} Samenwerking Rijnstreek`

let ctx: APIRequestContext
let config: VoorzieningenConfig

test.beforeAll(async () => {
	ctx = await newApiContext()
	config = await resolveConfig(ctx)
})

test.afterAll(async () => {
	if (!ctx || !config) return
	const res = await ctx.get(
		`/index.php/apps/openregister/api/objects/${config.register}/${config.organisatie_schema}?_search=${TOKEN}`,
	)
	for (const row of res.ok() ? ((await res.json()).results ?? []) : []) {
		await deleteObject(
			ctx,
			config.register,
			config.organisatie_schema,
			row.id ?? row['@self']?.id,
		)
	}
	await ctx.dispose()
})

/**
 * Open the create dialog of the Organisations page.
 *
 * @param page The page.
 * @return The dialog.
 */
async function openCreate(page: Page) {
	await gotoAppRoute(page, '/organisaties')
	await page
		.locator(APP_MAIN)
		.first()
		.getByRole('button', { name: 'Add Organization' })
		.click()
	const dialog = page.getByRole('dialog', { name: 'Create Organization' })
	await expect(dialog).toBeVisible({ timeout: 30000 })
	return dialog
}

// @e2e fe-organizations::the-type-is-required
test('organisations: without a type the form refuses to save and points at the type field', async ({
	page,
}) => {
	const dialog = await openCreate(page)
	await dialog.getByRole('textbox', { name: 'Name' }).fill(`${TOKEN} Zonder type`)

	const create = dialog.getByRole('button', { name: 'Create', exact: true })
	await expect(create).toBeDisabled()
	const hint = dialog.getByRole('button', { name: 'Fill in: Organization type' })
	await expect(hint).toBeVisible()
	await hint.click()
	await expect(
		dialog.getByRole('combobox', { name: 'Organization type *' }),
	).toBeFocused()
	await expect(create).toBeDisabled()
})

// @e2e fe-organizations::a-functional-administrator-registers-a-cooperation
test('organisations: a cooperation added with type Collaboration shows that type', async ({
	page,
}) => {
	const dialog = await openCreate(page)
	await dialog.getByRole('textbox', { name: 'Name' }).fill(COOPERATION)
	await dialog.getByRole('combobox', { name: 'Organization type *' }).click()
	await page
		.getByRole('option', { name: /^(Collaboration|Samenwerking)$/ })
		.first()
		.click()

	const create = dialog.getByRole('button', { name: 'Create', exact: true })
	await expect(create).toBeEnabled()
	await create.click()
	await expect(dialog).toBeHidden({ timeout: 30000 })

	await gotoAppRoute(page, '/organisaties')
	const main = page.locator(APP_MAIN).first()
	await page.getByRole('button', { name: 'Search and columns' }).first().click()
	await page
		.locator('.app-sidebar')
		.getByRole('textbox', { name: 'Search' })
		.fill(TOKEN)
	const card = main.getByRole('button').filter({ hasText: COOPERATION })
	await expect(card).toHaveCount(1, { timeout: 30000 })
	await expect(card).toContainText('Collaboration')
})
