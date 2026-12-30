// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * The Connections pages: the list, a type filter, the detail page with its
 * release transition, and both connection lists on the application page.
 *
 * Seeds a supplier, two applications and two connections carrying this run's
 * RUN_ID, and removes exactly those rows afterwards.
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
import { dismissSupportDialog, gotoAppRoute, openCreateDialog } from './_ui.ts'

let apiCtx: APIRequestContext
let cfg: VoorzieningenConfig
const seeded: Array<[string, string]> = []
const ids: Record<string, string> = {}
const apiName = `${RUN_ID} api connection`
const fileName = `${RUN_ID} file connection`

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
	ids.supplier = await seed('organization', {
		name: `${RUN_ID} supplier`,
		type: 'Supplier',
		status: 'Active',
		contactsUid: randomUUID(),
	})
	ids.x = await seed('module', {
		name: `${RUN_ID} application X`,
		provider: ids.supplier,
	})
	ids.y = await seed('module', {
		name: `${RUN_ID} application Y`,
		provider: ids.supplier,
	})
	// X is application A in the api connection and application B in the file connection.
	ids.api = await seed('connection', {
		name: apiName,
		type: 'api',
		status: 'in development',
		moduleA: ids.x,
		moduleB: ids.y,
		dataExchangeDirection: 'AtoB',
	})
	ids.file = await seed('connection', {
		name: fileName,
		type: 'file transfer',
		status: 'in use',
		moduleA: ids.y,
		moduleB: ids.x,
		dataExchangeDirection: 'AtoB',
	})
})

test.afterAll(async () => {
	if (!apiCtx) return
	for (const [schema, id] of seeded.reverse()) {
		await deleteObject(apiCtx, cfg.register, schema, id)
	}
	await apiCtx.dispose()
})

// @e2e catalogue-connection-pages::a-municipal-information-manager-opens-the-connections-list
test('the connections list shows both connections and opens one', async ({
	page,
}) => {
	await gotoAppRoute(page, '/koppelingen')
	await dismissSupportDialog(page)
	await expect(page.getByText(apiName).first()).toBeVisible({ timeout: 30000 })
	await expect(page.getByText(fileName).first()).toBeVisible()
	// Each row names its two applications.
	await expect(page.getByText(`${RUN_ID} application X`).first()).toBeVisible()
	await expect(page.getByText(`${RUN_ID} application Y`).first()).toBeVisible()
	// A full-row link lies over each row and takes the click.
	await page.getByRole('link', { name: apiName }).first().click()
	await expect(page).toHaveURL(new RegExp(`/koppelingen/${ids.api}`))
})

// @e2e catalogue-connection-pages::only-api-connections-remain
test('filtering on type api leaves only the api connection', async ({ page }) => {
	await gotoAppRoute(page, '/koppelingen?type=api')
	await dismissSupportDialog(page)
	await expect(page.getByText(apiName).first()).toBeVisible({ timeout: 30000 })
	await expect(page.getByText(fileName)).toHaveCount(0)
})

// @e2e catalogue-connection-pages::an-application-owner-sees-both-directions
test('the application page lists the connection from it and the connection to it', async ({
	page,
}) => {
	await gotoAppRoute(page, `/modules/${ids.x}`)
	await dismissSupportDialog(page)
	// The connection lists sit below the fold and mount when scrolled into view.
	const outgoing = page.getByText('Connections from this application').first()
	await page.mouse.move(800, 450)
	await expect
		.poll(
			async () => {
				await page.mouse.wheel(0, 800)
				return await outgoing.count()
			},
			{ timeout: 30000 },
		)
		.toBeGreaterThan(0)
	await outgoing.scrollIntoViewIfNeeded()
	await expect(outgoing).toBeVisible({ timeout: 30000 })
	await expect(page.getByText(apiName).first()).toBeVisible({ timeout: 30000 })
	// The connection that ends here is listed under its own heading.
	const incoming = page.getByText('Connections to this application').first()
	await incoming.scrollIntoViewIfNeeded()
	await expect(incoming).toBeVisible({ timeout: 30000 })
	await expect(page.getByText(fileName).first()).toBeVisible()
	await page.getByText(fileName).first().click()
	await expect(page).toHaveURL(new RegExp(`/koppelingen/${ids.file}`))
})

// @e2e catalogue-connection-pages::a-connection-lists-in-the-direction-it-was-given
test('a connection is listed under the application it starts at, not the one it ends at', async ({
	page,
}) => {
	await gotoAppRoute(page, `/modules/${ids.x}`)
	await dismissSupportDialog(page)
	const outgoing = page.getByText('Connections from this application').first()
	await page.mouse.move(800, 450)
	await expect
		.poll(
			async () => {
				await page.mouse.wheel(0, 800)
				return await outgoing.count()
			},
			{ timeout: 30000 },
		)
		.toBeGreaterThan(0)
	await expect(
		page.getByText('Connections to this application').first(),
	).toBeVisible({ timeout: 30000 })
	await expect(page.getByText(apiName).first()).toBeVisible({ timeout: 30000 })
	await expect(page.getByText(fileName).first()).toBeVisible()
	// Read the page top to bottom: the connection X starts sits between the two
	// headings, the connection that ends at X comes after the second heading
	// (the page lists the other application, the type and the status per row).
	const text = await page.locator('body').innerText()
	const from = text.indexOf('Connections from this application')
	const to = text.indexOf('Connections to this application')
	expect(from, 'the "from" heading is on the page').toBeGreaterThanOrEqual(0)
	expect(to, 'the "to" heading comes after it').toBeGreaterThan(from)
	const between = text.slice(from, to)
	const after = text.slice(to, text.indexOf('AI systems', to))
	// "To application" rows of the first list and "From application" rows of the
	// second carry the other end, its type and status.
	expect(between).toContain('application Y')
	expect(between).toContain('api\tin development')
	expect(between).not.toContain('file transfer')
	expect(after).toContain('From application')
	expect(after).toContain('application Y\tfile transfer\tin use')
	expect(after).not.toContain('api\tin development')
})

// @e2e catalogue-connection-pages::a-supplier-releases-a-connection-from-its-detail-page
test('a connection in development can be released from its page', async ({
	page,
}) => {
	await gotoAppRoute(page, `/koppelingen/${ids.api}`)
	await dismissSupportDialog(page)
	// The lifecycle transitions are offered in the page's Actions menu.
	await page
		.getByRole('button', { name: /^Actions$|^Acties$/ })
		.first()
		.click()
	const release = page
		.getByRole('menuitem', { name: /release|vrijgeven/i })
		.first()
	await expect(release).toBeVisible({ timeout: 30000 })
	await release.click()
	const url = `/index.php/apps/openregister/api/objects/${cfg.register}/connection/${ids.api}`
	await expect
		.poll(async () => (await (await apiCtx.get(url)).json())?.status, {
			timeout: 30000,
		})
		.toBe('in use')
})

// @e2e catalogue-connection-pages::an-information-manager-registers-a-connection
// Covers in part: the saved connection shows application X, application Y and the direction A to B. Not asserted: the standard version StUF-ZKN 3.10 the scenario names.
test('an information manager registers a connection from X to Y in the wizard', async ({
	page,
}) => {
	const name = `${RUN_ID} wizard connection`
	await gotoAppRoute(page, '/koppelingen')
	await dismissSupportDialog(page)
	const dialog = await openCreateDialog(page, /^Add$/)
	await dialog.getByLabel('Name (required)').fill(name)
	// The direction is required by the schema; Type and Status come before it.
	await dialog.getByRole('combobox').nth(2).click()
	await page
		.locator('li[role="option"], .vs__dropdown-option')
		.filter({ hasText: 'AtoB' })
		.first()
		.click()
	await dialog.getByRole('button', { name: 'Next' }).click()
	// Step 2 names the two applications; each picker is a combobox.
	const pick = async (index: number, application: string): Promise<void> => {
		await dialog.getByRole('combobox').nth(index).click()
		// The picker lists only a first page; typing narrows it to the application.
		await page.keyboard.type(application)
		// The dropdown highlights the match in bold, which splits its accessible name.
		await page
			.locator('li[role="option"], .vs__dropdown-option')
			.filter({ hasText: application })
			.first()
			.click()
	}
	await pick(0, `${RUN_ID} application X`)
	await pick(1, `${RUN_ID} application Y`)
	await dialog.getByRole('button', { name: 'Next' }).click()
	// The Confirm step repeats what is about to be saved.
	await expect(dialog.getByText(name)).toBeVisible()
	await expect(dialog.getByText(`${RUN_ID} application X`)).toBeVisible()
	await expect(dialog.getByText(`${RUN_ID} application Y`)).toBeVisible()
	await dialog.getByRole('button', { name: 'Create connection' }).click()
	// The saved row exists, carries both applications, and its page shows them.
	const search = `/index.php/apps/openregister/api/objects/${cfg.register}/connection?_limit=200`
	let saved: Record<string, any> | undefined
	await expect
		.poll(
			async () => {
				const body = await (await apiCtx.get(search)).json()
				saved = (body?.results ?? []).find(
					(row: Record<string, any>) => row.name === name,
				)
				return saved?.name
			},
			{ timeout: 30000 },
		)
		.toBe(name)
	const id = String(saved?.['@self']?.id ?? saved?.id)
	seeded.push(['connection', id])
	expect(saved?.moduleA).toBe(ids.x)
	expect(saved?.moduleB).toBe(ids.y)
	expect(saved?.dataExchangeDirection).toBe('AtoB')
	await gotoAppRoute(page, `/koppelingen/${id}`)
	await dismissSupportDialog(page)
	await expect(page.getByText(`${RUN_ID} application X`).first()).toBeVisible({
		timeout: 30000,
	})
	await expect(page.getByText(`${RUN_ID} application Y`).first()).toBeVisible()
})

/**
 * Pick one option of a picker on the connection's Edit form and save the form.
 *
 * @param page The page, on the connection's detail route.
 * @param label The picker's label.
 * @param option The option's text.
 * @return Nothing.
 */
async function pickOnEditForm(
	page: import('@playwright/test').Page,
	label: string,
	option: string,
): Promise<void> {
	await page.getByRole('button', { name: /^Edit$/ }).first().click()
	const dialog = page.getByRole('dialog').first()
	const picker = dialog.getByRole('combobox', { name: label })
	await picker.click()
	// The picker searches word by word, so the typed text is the start of the name.
	await page.keyboard.type(option.replace(/ e2e-.*$/, ''))
	const entry = page
		.locator('li[role="option"], .vs__dropdown-option')
		.filter({ hasText: option })
		.first()
	await expect(entry).toBeVisible({ timeout: 30000 })
	await entry.click()
	await dialog.getByRole('button', { name: /^(Save|Update)$/ }).click()
}

// @e2e catalogue-connection-pages::an-information-manager-records-a-connection-to-the-brp
test('an information manager records a connection to the BRP', async ({ page }) => {
	const provisionName = `Basisregistratie Personen ${RUN_ID}`
	const element = await createObject(apiCtx, 'vng-gemma', 'element', {
		identifier: `id-${RUN_ID}-brp`,
		name: provisionName,
		type: 'Buitengemeentelijke voorziening',
		gemmaType: 'Buitengemeentelijke voorziening',
		properties: [],
	})
	try {
		await gotoAppRoute(page, `/koppelingen/${ids.api}`)
		await dismissSupportDialog(page)
		await pickOnEditForm(page, 'Inter-municipal facility', provisionName)
		const url = `/index.php/apps/openregister/api/objects/${cfg.register}/connection/${ids.api}`
		await expect
			.poll(
				async () =>
					JSON.stringify(
						(await (await apiCtx.get(url)).json())?.nonMunicipalProvision ?? '',
					),
				{ timeout: 30000 },
			)
			.toContain(element)
		await gotoAppRoute(page, `/koppelingen/${ids.api}`)
		await dismissSupportDialog(page)
		await expect(page.getByText(provisionName).first()).toBeVisible({
			timeout: 30000,
		})
	} finally {
		await deleteObject(apiCtx, 'vng-gemma', 'element', element)
	}
})

// @e2e catalogue-connection-pages::an-information-manager-records-the-standard-a-connection-uses
test('an information manager records the standard a connection uses', async ({
	page,
}) => {
	const versionName = `StUF-ZKN 3.10 ${RUN_ID}`
	const element = await createObject(apiCtx, 'vng-gemma', 'element', {
		identifier: `id-${RUN_ID}-stuf`,
		name: versionName,
		type: 'standaardversie',
		gemmaType: 'standaardversie',
		properties: [],
	})
	try {
		await gotoAppRoute(page, `/koppelingen/${ids.file}`)
		await dismissSupportDialog(page)
		await pickOnEditForm(page, 'Standard version', versionName)
		const url = `/index.php/apps/openregister/api/objects/${cfg.register}/connection/${ids.file}`
		await expect
			.poll(
				async () =>
					JSON.stringify(
						(await (await apiCtx.get(url)).json())?.standardVersions ?? [],
					),
				{ timeout: 30000 },
			)
			.toContain(element)
		await gotoAppRoute(page, `/koppelingen/${ids.file}`)
		await dismissSupportDialog(page)
		await expect(page.getByText(versionName).first()).toBeVisible({
			timeout: 30000,
		})
	} finally {
		await deleteObject(apiCtx, 'vng-gemma', 'element', element)
	}
})

// @e2e connection-diagram-and-export::an-architect-takes-the-links-to-a-spreadsheet
test('the connection map downloads its links as a CSV with a header and one line per connection', async ({
	page,
}) => {
	await gotoAppRoute(page, `/modules/${ids.x}`)
	await dismissSupportDialog(page)
	const links = page.getByRole('list', { name: 'Connections on the map' })
	await links.scrollIntoViewIfNeeded()
	// The map lists both connections of X: the one it sends and the one it receives.
	await expect(links.getByRole('listitem')).toHaveCount(2, { timeout: 30000 })
	await expect(links.getByText('api', { exact: false }).first()).toBeVisible()
	await expect(
		links.getByText('file transfer', { exact: false }).first(),
	).toBeVisible()

	await page.getByRole('button', { name: 'Download' }).first().click()
	const [download] = await Promise.all([
		page.waitForEvent('download'),
		page.getByRole('menuitem', { name: 'Download links as CSV' }).click(),
	])
	expect(download.suggestedFilename()).toBe('connections.csv')
	const path = await download.path()
	const { readFileSync } = await import('node:fs')
	const lines = readFileSync(path, 'utf8')
		.split(/\r?\n/)
		.filter((line) => line.trim() !== '')
	// A header line and one line per connection.
	expect(lines).toHaveLength(3)
	expect(lines[0]).toMatch(/application/i)
	expect(lines.slice(1).some((line) => line.includes('api'))).toBe(true)
	expect(lines.slice(1).some((line) => line.includes('file transfer'))).toBe(true)
})

// @e2e connection-diagram-and-export::an-information-manager-draws-only-the-api-connections
test('the diagram of the api-filtered list draws only the api connection', async ({
	page,
}) => {
	await gotoAppRoute(page, '/koppelingen?type=api')
	await dismissSupportDialog(page)
	await expect(page.getByText(apiName).first()).toBeVisible({ timeout: 30000 })
	await page
		.getByRole('button', { name: /diagram/i })
		.first()
		.click()
	const diagram = page.locator('.vue-flow').first()
	await expect(diagram).toBeVisible({ timeout: 30000 })
	// Both ends of the api connection are drawn, and only its edge: the file transfer is not.
	await expect(diagram.locator('.vue-flow__node')).toHaveCount(2)
	await expect(diagram.locator('.vue-flow__edge')).toHaveCount(1)
	await expect(diagram.getByText(`${RUN_ID} application X`)).toBeVisible()
	await expect(diagram.getByText(`${RUN_ID} application Y`)).toBeVisible()
})
