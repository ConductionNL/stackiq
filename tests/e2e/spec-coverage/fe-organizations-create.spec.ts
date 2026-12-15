import type { APIRequestContext } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Behavioural e2e coverage for creating an organisation through the UI.
 *
 * Surface under test: the "Create Organization" dialog opened from the
 * Organisations page (CnIndexPage create form). The type is a required field:
 * the dialog's Create button stays disabled and names the field still to fill
 * in. A created organisation is read back from the list, not from the API.
 *
 * @spec openspec/specs/fe-organizations/spec.md
 */
import { expect, test } from '@playwright/test'
import {
	cleanupByToken,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import { indexMain, openCreateDialog, showTable } from '../workflows/_ui.ts'
import { gotoAppRoute } from './_helpers.ts'

const COOPERATION = `Samenwerking ${RUN_ID}`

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

const ADD = /^Add Organi[sz]ation$/i

test.describe('fe-organizations create', () => {
	// @e2e fe-organizations::the-type-is-required
	test('the type is required: saving is refused until it is filled in', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/organisaties')
		const dialog = await openCreateDialog(page, ADD)
		await dialog.getByLabel('Name', { exact: true }).fill(COOPERATION)
		await expect(dialog.getByRole('button', { name: 'Create' })).toBeDisabled()
		await expect(dialog.getByText('Fill in: Organization type')).toBeVisible()

		await dialog.locator('#cn-form-type').click()
		await page.getByRole('option', { name: 'Collaboration' }).click()
		await expect(dialog.getByRole('button', { name: 'Create' })).toBeEnabled()
		await expect(dialog.getByText('Fill in: Organization type')).toHaveCount(0)
	})

	// @e2e fe-organizations::a-functional-administrator-registers-a-cooperation
	test('a functional administrator registers a cooperation and sees it listed with that type', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/organisaties')
		const dialog = await openCreateDialog(page, ADD)
		await dialog.getByLabel('Name', { exact: true }).fill(COOPERATION)
		await dialog.locator('#cn-form-type').click()
		await page.getByRole('option', { name: 'Collaboration' }).click()
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toBeHidden({ timeout: 20000 })

		await gotoAppRoute(page, '/organisaties')
		await showTable(page)
		const row = indexMain(page).locator('tr', { hasText: COOPERATION })
		await expect(row).toBeVisible()
		await expect(row).toContainText('Collaboration')
	})
})
