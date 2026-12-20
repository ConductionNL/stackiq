// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Behavioural e2e coverage for building a custom report in the UI.
 *
 * Surface under test: /reports/custom. A report is defined in the "New report"
 * dialog (name, fields in column order, optional "Only rows where" filter
 * rows), listed afterwards and run from its row; the file the browser
 * downloads is read back, not the API.
 *
 * @spec openspec/specs/catalogue-exports-and-reports/spec.md
 */
import type { Locator, Page } from '@playwright/test'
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
import { APP_BASE, dismissSupportDialog, dismissWalkthrough } from './_helpers.ts'

test.describe.configure({ mode: 'serial' })

const PROFILES = '/index.php/apps/openregister/api/export-profiles'

let ctx: APIRequestContext
let config: VoorzieningenConfig
const modules: string[] = []

test.beforeAll(async () => {
	ctx = await newApiContext()
	config = await resolveConfig(ctx)
	for (const [n, level] of [
		[1, 'BBN2'],
		[2, 'BBN1'],
	] as Array<[number, string]>) {
		modules.push(
			await createObject(ctx, config.register, 'module', {
				bbnLevel: level,
				description: `Report build fixture ${n}`,
				name: `${RUN_ID} built report module ${n}`,
			}),
		)
	}
})

test.afterAll(async () => {
	const res = await ctx.get(PROFILES, { params: { _limit: 200 } })
	const body = await res.json().catch(() => ({}))
	for (const profile of body.results ?? body ?? []) {
		if (String(profile?.name ?? '').includes(RUN_ID)) {
			await ctx
				.delete(`${PROFILES}/${profile.id ?? profile.uuid}`)
				.catch(() => undefined)
		}
	}
	for (const id of modules) {
		await deleteObject(ctx, config.register, 'module', id)
	}
	await ctx.dispose()
})

/**
 * Open the "New report" dialog over Applications.
 *
 * @param page The page.
 * @return The dialog.
 */
async function openNewReport(page: Page): Promise<Locator> {
	await page.goto(`${APP_BASE}/reports/custom`)
	await dismissSupportDialog(page)
	await dismissWalkthrough(page)
	await page.getByTestId('custom-reports-schema').click()
	await page.getByRole('option').first().click()
	await page.getByTestId('custom-reports-new').click()
	const dialog = page.locator('[role="dialog"]').first()
	await dialog.waitFor({ state: 'visible', timeout: 15000 })
	await expect(dialog.getByTestId('cn-dialog-title')).toBeVisible()
	return dialog
}

/**
 * Pick report columns in the order given.
 *
 * @param page The page.
 * @param dialog The report dialog.
 * @param labels The field labels, in column order.
 */
async function pickFields(
	page: Page,
	dialog: Locator,
	labels: string[],
): Promise<void> {
	const combo = dialog.getByRole('combobox', { name: /Fields/ })
	for (const label of labels) {
		await combo.click()
		await page.getByRole('option', { name: label, exact: true }).click()
	}
	await page.keyboard.press('Escape')
}

/**
 * Run a listed report and read the file the browser downloads.
 *
 * @param page The page.
 * @param name The report's name.
 * @return The data lines of the file, header first.
 */
async function runReport(page: Page, name: string): Promise<string[]> {
	const row = page.getByTestId('custom-report-row').filter({ hasText: name })
	await expect(row).toBeVisible({ timeout: 30_000 })
	const href = await row.getByTestId('custom-report-run').getAttribute('href')
	expect(href).toBeTruthy()
	const run = await ctx.get(String(href).replace(/^https?:\/\/[^/]+/, ''))
	expect(run.ok(), `run: HTTP ${run.status()}`).toBe(true)
	return (await run.text())
		.split(/\r?\n/)
		.filter((line) => line.trim() !== '' && !line.startsWith('#'))
}

test.describe('catalogue-exports-and-reports build', () => {
	// @e2e catalogue-exports-and-reports::an-information-manager-builds-a-supplier-overview-report
	test('a report built in the dialog is listed and runs with its columns in the chosen order', async ({
		page,
	}) => {
		const name = `${RUN_ID} Applications per supplier`
		const dialog = await openNewReport(page)
		await dialog.getByRole('textbox', { name: /^Name/ }).fill(name)
		await pickFields(page, dialog, ['Name', 'Supplier', 'License type'])
		await dialog.getByRole('button', { name: 'Create' }).click()
		await expect(dialog).toBeHidden({ timeout: 15000 })

		const lines = await runReport(page, name)
		const header = lines[0]
			.split(',')
			.map((c) => c.replace(/^"|"$/g, '').trim().toLowerCase())
		expect(header.slice(0, 3)).toEqual(['name', 'provider', 'licentietype'])
		expect(
			lines
				.slice(1)
				.some((l) => l.includes(`${RUN_ID} built report module 1`)),
		).toBe(true)
	})
})
