// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * The pickers of a connection's Edit form that list GEMMA elements: the
 * inter-municipal facility and the standard version. Both must list the
 * elements of the register that holds them, not "No results".
 *
 * Seeds a supplier, two applications, a connection and two elements carrying
 * this run's RUN_ID, and removes exactly those rows afterwards.
 *
 * @spec openspec/specs/catalogue-connection-pages/spec.md
 */
import type { APIRequestContext } from '@playwright/test'
import type { VoorzieningenConfig } from './_fixtures.ts'

import { expect, test } from '@playwright/test'
import { randomUUID } from 'node:crypto'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from './_fixtures.ts'
import {
	clickAction,
	dismissSupportDialog,
	gotoAppRoute,
	openRowActions,
} from './_ui.ts'

let apiCtx: APIRequestContext
let cfg: VoorzieningenConfig
const seeded: Array<[string, string, string]> = []
const connectionName = `${RUN_ID} connection to the BRP`
const provisionName = `${RUN_ID} Basisregistratie Personen`
const standardName = `${RUN_ID} StUF-ZKN 3.10`

/**
 * Create a row and remember it for cleanup.
 *
 * @param register The register slug or id.
 * @param schema The schema slug.
 * @param data The object.
 * @return The new id.
 */
async function seed(
	register: string,
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const id = await createObject(apiCtx, register, schema, data)
	seeded.push([register, schema, id])
	return id
}

test.beforeAll(async () => {
	apiCtx = await newApiContext()
	cfg = await resolveConfig(apiCtx)
	const supplier = await seed(cfg.register, 'organization', {
		name: `${RUN_ID} supplier`,
		type: 'Supplier',
		status: 'Active',
		contactsUid: randomUUID(),
	})
	const x = await seed(cfg.register, 'module', {
		name: `${RUN_ID} application X`,
		provider: supplier,
	})
	const y = await seed(cfg.register, 'module', {
		name: `${RUN_ID} application Y`,
		provider: supplier,
	})
	await seed(cfg.register, 'connection', {
		name: connectionName,
		type: 'api',
		status: 'in development',
		moduleA: x,
		moduleB: y,
		dataExchangeDirection: 'AtoB',
	})
	// `identifier`, `type` and `properties` are required by the element schema.
	await seed('vng-gemma', 'element', {
		identifier: `${RUN_ID}-provision`,
		type: 'ApplicationComponent',
		properties: [],
		name: provisionName,
		gemmaType: 'Buitengemeentelijke voorziening',
	})
	await seed('vng-gemma', 'element', {
		identifier: `${RUN_ID}-standard-version`,
		type: 'Standard',
		properties: [],
		name: standardName,
		gemmaType: 'standaardversie',
	})
})

test.afterAll(async () => {
	if (!apiCtx) return
	for (const [register, schema, id] of seeded.reverse()) {
		await deleteObject(apiCtx, register, schema, id)
	}
	await apiCtx.dispose()
})

/**
 * Open the Edit form of the seeded connection.
 *
 * @param page The page.
 * @return The dialog.
 */
async function openEditForm(page: import('@playwright/test').Page) {
	await gotoAppRoute(page, '/koppelingen')
	await dismissSupportDialog(page)
	await openRowActions(page, connectionName)
	await clickAction(page, 'Edit')
	const dialog = page.locator('[role="dialog"], .modal-container').first()
	await dialog.waitFor({ state: 'visible', timeout: 15000 })
	return dialog
}

// @e2e catalogue-connection-pages::the-national-provision-picker-lists-provisions
test('the inter-municipal facility picker lists the provision', async ({ page }) => {
	const dialog = await openEditForm(page)
	await dialog
		.getByLabel('Inter-municipal facility', { exact: true })
		.first()
		.click()
	// The picker searches as the user types.
	await page.keyboard.type(RUN_ID)
	await expect(
		page.getByRole('option', { name: provisionName }).first(),
	).toBeVisible({ timeout: 30000 })
})

// @e2e catalogue-connection-pages::the-standard-version-picker-lists-standard-versions
test('the standard version picker lists the standard version', async ({ page }) => {
	const dialog = await openEditForm(page)
	await dialog.getByLabel('Standard version', { exact: true }).first().click()
	// The picker searches as the user types.
	await page.keyboard.type(RUN_ID)
	await expect(
		page.getByRole('option', { name: standardName }).first(),
	).toBeVisible({ timeout: 30000 })
})
