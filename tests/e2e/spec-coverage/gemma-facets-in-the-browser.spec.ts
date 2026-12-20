/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * GEMMA faceted search on the Applications page, driven in the browser
 * (gemma-faceted-search): the counts per value, narrowing, OR within and AND
 * across dimensions, the selection in the URL and back, clearing it, and a
 * selection saved as a view and opened again.
 *
 * The facet values come from real `element` objects in the AMEF register,
 * which the modules link through their `referenceComponents` relation (the
 * shape gemma-faceted-search.spec.ts could not seed with bare strings):
 *
 *   Zaakregistratie (domain Zaken)    Alpha, Gamma
 *   Klantcontact    (domain Klant)    Beta
 *   Zaakdocument    (domain Zaken)    Gamma, Delta
 *   (none)                            Epsilon
 *
 * Every name carries this run's token, so the counts are exact on an instance
 * holding other data.
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md
 */

import type { APIRequestContext, Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import { gotoAppRoute } from './_helpers.ts'

const TOKEN = `gf${RUN_ID.replace(/[^a-z0-9]/gi, '').slice(-8)}`
const RC = {
	zaak: `Zaakregistratie ${TOKEN}`,
	klant: `Klantcontact ${TOKEN}`,
	doc: `Zaakdocument ${TOKEN}`,
}
const DOMAIN = { zaken: `Zaken ${TOKEN}`, klant: `Klant ${TOKEN}` }
const APPS = ['Alpha', 'Beta', 'Gamma', 'Delta', 'Epsilon'].map(
	(name) => `${TOKEN} ${name}`,
)
const [ALPHA, BETA, GAMMA, DELTA, EPSILON] = APPS
const VIEW_NAME = `Zaakregistratie modules ${TOKEN}`

let api: APIRequestContext
const created: Array<{ register: string; schema: string; id: string }> = []

/**
 * Seed one object and remember it for cleanup.
 *
 * @param register The register.
 * @param schema The schema.
 * @param data The object.
 */
async function seed(
	register: string,
	schema: string,
	data: Record<string, unknown>,
): Promise<string> {
	const id = await createObject(api, register, schema, data)
	created.push({ register, schema, id })
	return id
}

/**
 * Text without whitespace: NcSelect breaks a long option label over two spans.
 *
 * @param text The text.
 */
function squeeze(text: string): string {
	return text.replace(/\s+/g, '')
}

/**
 * A facet's select in the GEMMA panel.
 *
 * @param page The page.
 * @param label The dimension label.
 */
function facet(page: Page, label: string): Locator {
	return page.locator('.cn-facet-sidebar').getByRole('combobox', { name: label })
}

/**
 * The options a facet offers now, without whitespace, this run's only.
 *
 * @param page The page.
 * @param label The dimension label.
 */
async function options(page: Page, label: string): Promise<string[]> {
	await facet(page, label).click()
	const menu = page.locator('.vs__dropdown-menu').first()
	await expect(menu).toBeVisible()
	const texts = (await menu.locator('.vs__dropdown-option').allInnerTexts()).map(
		squeeze,
	)
	await page.keyboard.press('Escape')
	return texts.filter((text) => text.includes(TOKEN)).sort()
}

/**
 * Choose a value in a facet.
 *
 * @param page The page.
 * @param label The dimension label.
 * @param value The value.
 */
async function choose(page: Page, label: string, value: string): Promise<void> {
	await facet(page, label).click()
	const all = page
		.locator('.vs__dropdown-menu')
		.first()
		.locator('.vs__dropdown-option')
	await expect(all.first()).toBeVisible()
	const texts = (await all.allInnerTexts()).map(squeeze)
	const at = texts.findIndex((text) => text.startsWith(squeeze(value)))
	expect(at, `${value} is offered under ${label}`).toBeGreaterThanOrEqual(0)
	await all.nth(at).click()
	await page.keyboard.press('Escape')
}

/**
 * This run's applications the list shows, sorted.
 *
 * @param page The page.
 */
async function listed(page: Page): Promise<string[]> {
	const rows = page.locator('main').getByRole('row').filter({ hasText: TOKEN })
	return (await rows.allInnerTexts())
		.map((text) => APPS.find((name) => text.includes(name)) ?? '')
		.filter((name) => name !== '')
		.sort()
}

/**
 * Expect the list to settle on exactly these of this run's applications.
 *
 * @param page The page.
 * @param names The applications.
 */
async function expectListed(page: Page, names: string[]): Promise<void> {
	await expect
		.poll(() => listed(page), { timeout: 30_000 })
		.toEqual([...names].sort())
}

/**
 * The GEMMA facet parameters in the current URL.
 *
 * @param page The page.
 */
function facetParams(page: Page): Record<string, string[]> {
	const params = new URL(page.url()).searchParams
	const out: Record<string, string[]> = {}
	for (const [key, value] of params.entries()) {
		if (key.startsWith('_gf_') && key !== '_gf_search') {
			out[key] = [...(out[key] ?? []), value]
		}
	}
	return out
}

/**
 * Open the Applications page, optionally on a query string.
 *
 * @param page The page.
 * @param query The query string, without `?`.
 */
async function openApplications(page: Page, query = ''): Promise<void> {
	await gotoAppRoute(page, query === '' ? '/modules' : `/modules?${query}`)
	await expect(page.locator('.cn-facet-sidebar')).toBeVisible({ timeout: 30_000 })
	await expect(facet(page, 'Reference component')).toBeVisible()
}

test.describe.configure({ mode: 'serial' })

test.beforeAll(async () => {
	api = await newApiContext()
	const config = await resolveConfig(api)
	const amef =
		(await (await api.get('/index.php/apps/stackiq/api/amef/config')).json())
			?.config ?? {}
	const register = String(amef.register ?? '')
	const schema = String(amef.element_schema || 'element')
	expect(register, 'stackiq has no AMEF register mapping').not.toBe('')
	const element = (name: string, domein: string) =>
		seed(register, schema, {
			identifier: `id-${TOKEN}-${name.split(' ')[0].toLowerCase()}`,
			type: 'ApplicationComponent',
			name,
			domein,
			properties: [],
		})
	const zaak = await element(RC.zaak, DOMAIN.zaken)
	const klant = await element(RC.klant, DOMAIN.klant)
	const doc = await element(RC.doc, DOMAIN.zaken)
	const links: Record<string, string[]> = {
		[ALPHA]: [zaak],
		[BETA]: [klant],
		[GAMMA]: [zaak, doc],
		[DELTA]: [doc],
		[EPSILON]: [],
	}
	for (const [name, referenceComponents] of Object.entries(links)) {
		await seed(config.register, 'module', { name, referenceComponents })
	}
})

test.afterAll(async () => {
	for (const { register, schema, id } of created.reverse()) {
		await deleteObject(api, register, schema, id)
	}
	await api?.dispose()
})

test.describe('GEMMA facets on the Applications page', () => {
	// @e2e gemma-faceted-search::facet-counts-returned-for-the-module-listing
	// @e2e gemma-faceted-search::no-text-query-returns-facets-over-the-full-rbac-scoped-set
	test('each reference component and domain is offered with its number of applications', async ({
		page,
	}) => {
		await openApplications(page)
		expect(await options(page, 'Reference component')).toEqual([
			`${squeeze(RC.klant)}(1)`,
			`${squeeze(RC.doc)}(2)`,
			`${squeeze(RC.zaak)}(2)`,
		])
		expect(await options(page, 'Domain')).toEqual([
			`${squeeze(DOMAIN.klant)}(1)`,
			`${squeeze(DOMAIN.zaken)}(3)`,
		])
		await expect.poll(() => listed(page)).toEqual(expect.arrayContaining(APPS))
	})

	// @e2e gemma-faceted-search::selecting-one-facet-value-narrows-counts-for-other-dimensions
	// @e2e gemma-faceted-search::applying-a-facet-updates-the-url
	// @e2e gemma-faceted-search::selecting-a-facet-value-updates-the-object-list-without-a-full-page-reload
	test('choosing a reference component narrows the list, the other counts and the URL, without a reload', async ({
		page,
	}) => {
		await openApplications(page)
		await page.evaluate(() => {
			;(window as unknown as { __gfSamePage: boolean }).__gfSamePage = true
		})
		await choose(page, 'Reference component', RC.zaak)

		await expectListed(page, [ALPHA, GAMMA])
		expect(facetParams(page)).toEqual({ _gf_referenceComponent: [RC.zaak] })
		// Domain now counts within the two: Zaken 2, Klant gone.
		await expect
			.poll(() => options(page, 'Domain'))
			.toEqual([`${squeeze(DOMAIN.zaken)}(2)`])
		// The chosen value keeps its own count.
		await expect(page.locator('.cn-facet-sidebar')).toContainText(
			/Zaakregistratie[\s\S]*\(2\)/,
		)
		expect(
			await page.evaluate(
				() => (window as unknown as { __gfSamePage?: boolean }).__gfSamePage,
			),
		).toBe(true)
	})

	// @e2e gemma-faceted-search::multiple-values-within-one-dimension-combine-with-or-semantics
	// @e2e gemma-faceted-search::selections-across-different-dimensions-combine-with-and-semantics
	test('two components give either one; a domain on top gives both conditions', async ({
		page,
	}) => {
		await openApplications(page)
		await choose(page, 'Reference component', RC.zaak)
		await expectListed(page, [ALPHA, GAMMA])
		await choose(page, 'Reference component', RC.klant)
		await expectListed(page, [ALPHA, BETA, GAMMA])

		await choose(page, 'Domain', DOMAIN.klant)
		await expectListed(page, [BETA])
		expect(facetParams(page)._gf_domain).toEqual([DOMAIN.klant])
	})

	// @e2e gemma-faceted-search::loading-a-filtered-url-restores-the-facet-selection
	// @e2e gemma-faceted-search::clearing-all-facets-removes-filter-parameters-from-the-url
	test('a filtered link opens with its selection, and Clear all removes it from the URL', async ({
		page,
	}) => {
		const query = new URLSearchParams({
			_gf_referenceComponent: RC.doc,
			_gf_domain: DOMAIN.zaken,
		}).toString()
		await openApplications(page, query)
		await expectListed(page, [DELTA, GAMMA])
		const sidebar = page.locator('.cn-facet-sidebar')
		await expect
			.poll(async () => squeeze(await sidebar.innerText()))
			.toContain(squeeze(RC.doc))
		expect(squeeze(await sidebar.innerText())).toContain(squeeze(DOMAIN.zaken))

		await sidebar.getByRole('button', { name: 'Clear all' }).click()
		await expect.poll(() => facetParams(page)).toEqual({})
		await expect
			.poll(() => listed(page))
			.toEqual(expect.arrayContaining([ALPHA, BETA, EPSILON]))
	})

	// @e2e gemma-faceted-search::saving-the-current-filter-state-as-a-view
	// @e2e gemma-faceted-search::loading-a-saved-view-restores-its-facet-selection
	test('a selection saved as a view comes back from the Saved views menu', async ({
		page,
	}) => {
		await openApplications(page)
		await choose(page, 'Reference component', RC.zaak)
		await expectListed(page, [ALPHA, GAMMA])

		// With no saved view yet NcActions shows its one action inline, else a menu.
		const inline = page.getByRole('button', {
			name: 'Save current filters as view',
		})
		if (await inline.isVisible()) {
			await inline.click()
		} else {
			await page.getByRole('button', { name: 'Saved views' }).click()
			await page
				.getByRole('menuitem', { name: 'Save current filters as view' })
				.click()
		}
		const dialog = page.getByRole('dialog', { name: 'Save as view' })
		await dialog.getByRole('textbox', { name: 'View name' }).fill(VIEW_NAME)
		await dialog.getByRole('button', { name: 'Save view' }).click()
		await expect(dialog).toHaveCount(0)

		await page
			.locator('.cn-facet-sidebar')
			.getByRole('button', { name: 'Clear all' })
			.click()
		await expect.poll(() => facetParams(page)).toEqual({})

		await openApplications(page)
		await page.getByRole('button', { name: 'Saved views' }).click()
		await page.getByRole('menuitem', { name: VIEW_NAME }).click()
		await expectListed(page, [ALPHA, GAMMA])
		expect(facetParams(page)).toEqual({ _gf_referenceComponent: [RC.zaak] })
		expect(
			squeeze(await page.locator('.cn-facet-sidebar').innerText()),
		).toContain(squeeze(RC.zaak))
	})
})
