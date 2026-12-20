/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e — what stackiq gets from the platform it runs on
 * (platform-properties REQ-PLAT-002, REQ-PLAT-003, REQ-PLAT-006).
 *
 * An outside client and the Applications page read the same applications
 * through OpenRegister's objects API; a user without write rights on the usage
 * schema cannot store a usage; a colleague's change shows in an application's
 * History tab; a primary colour set in Nextcloud theming reaches the app's
 * buttons. Fixtures are seeded as the admin through OpenRegister and removed
 * again, accounts through the provisioning API.
 *
 * @spec openspec/specs/platform-properties/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { randomBytes } from 'node:crypto'
import { BASE_URL } from '../base-url.ts'
import {
	createObject,
	deleteObject,
	findAll,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import { APP_BASE, dismissSupportDialog, dismissWalkthrough } from './_helpers.ts'

test.describe.configure({ mode: 'serial' })

const OBJECTS = '/index.php/apps/openregister/api/objects'

let ctx: APIRequestContext
let config: VoorzieningenConfig
const created: Array<[string, string]> = []
const accounts: string[] = []
const password = `Pw-${randomBytes(9).toString('hex')}`

/**
 * Create an account through the provisioning API.
 *
 * @param uid    The account.
 * @param groups The groups it joins.
 * @param name   Its display name.
 */
async function addAccount(
	uid: string,
	groups: string[],
	name: string,
): Promise<void> {
	const res = await ctx.post('/ocs/v2.php/cloud/users?format=json', {
		form: { userid: uid, password, displayName: name },
	})
	expect(res.ok(), `create ${uid}: ${res.status()}`).toBe(true)
	accounts.push(uid)
	for (const group of groups) {
		await ctx.post(`/ocs/v2.php/cloud/users/${uid}/groups?format=json`, {
			form: { groupid: group },
		})
	}
}

/**
 * A basic-auth API context for an account.
 *
 * @param uid The account.
 * @return The context.
 */
async function apiAs(uid: string): Promise<APIRequestContext> {
	return await playwrightRequest.newContext({
		baseURL: BASE_URL,
		// Without an empty storage state the context carries the admin
		// session of the project's storageState, and every call runs as admin.
		storageState: { cookies: [], origins: [] },
		httpCredentials: { username: uid, password, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIREQUEST': 'true' },
	})
}

/**
 * Open an app route and close the first-run dialogs.
 *
 * @param page  The page.
 * @param route The app route.
 */
async function open(page: Page, route: string): Promise<void> {
	await page.goto(`${APP_BASE}${route}`)
	await dismissSupportDialog(page)
	await dismissWalkthrough(page)
}

test.beforeAll(async () => {
	ctx = await newApiContext()
	config = await resolveConfig(ctx)
	for (const label of ['alpha', 'beta']) {
		created.push([
			'module',
			await createObject(ctx, config.register, 'module', {
				name: `${RUN_ID} platform ${label}`,
			}),
		])
	}
})

test.afterAll(async () => {
	for (const [schema, id] of created.reverse()) {
		await deleteObject(ctx, config.register, schema, id)
	}
	for (const uid of accounts) {
		await ctx.delete(`/ocs/v2.php/cloud/users/${uid}?format=json`)
	}
	await ctx.dispose()
})

// @e2e platform-properties::an-outside-client-reads-applications
test('an outside client reads the applications the Applications page lists', async ({
	page,
}) => {
	const res = await ctx.get(
		`${OBJECTS}/${config.register}/module?_search=${encodeURIComponent(RUN_ID)}&_limit=50`,
	)
	expect(res.ok()).toBe(true)
	const body = await res.json()
	const fromApi = (body.results ?? body)
		.map((row: Record<string, unknown>) => String(row.name))
		.sort()
	expect(fromApi).toEqual([`${RUN_ID} platform alpha`, `${RUN_ID} platform beta`])

	await open(page, `/modules?_search=${encodeURIComponent(RUN_ID)}`)
	const main = page.locator('main').first()
	for (const name of fromApi) {
		await expect(main.getByText(name).first()).toBeVisible({ timeout: 30_000 })
	}
	const shown = await main.getByText(`${RUN_ID} platform`).allInnerTexts()
	expect(
		[...new Set(shown.map((text) => text.trim()))].sort(),
		'the page lists the same applications as the API, no more',
	).toEqual(fromApi)
})

// @e2e platform-properties::a-write-without-rights-is-refused
test('a user without write rights on usages cannot store one', async () => {
	const uid = `pp-reader-${randomBytes(3).toString('hex')}`
	await addAccount(uid, [], 'Platform reader')
	const reader = await apiAs(uid)
	try {
		const res = await reader.post(`${OBJECTS}/${config.register}/usage`, {
			data: { name: `${RUN_ID} refused usage`, consumer: created[0][1] },
		})
		expect(res.ok(), `the write is refused (${res.status()})`).toBe(false)
		expect([401, 403]).toContain(res.status())
	} finally {
		await reader.dispose()
	}
	expect(
		await findAll(ctx, config.register, 'usage', `${RUN_ID} refused usage`),
		'no usage is stored',
	).toEqual([])
})

// @e2e platform-properties::a-user-reads-an-applications-history
test("a colleague's change shows in the application's History tab", async ({
	page,
}) => {
	const uid = `pp-colleague-${randomBytes(3).toString('hex')}`
	await addAccount(uid, ['admin'], 'Platform Colleague')
	const colleague = await apiAs(uid)
	const id = created[0][1]
	const summary = `${RUN_ID} summary written by the colleague`
	try {
		const res = await colleague.patch(
			`${OBJECTS}/${config.register}/module/${id}`,
			{
				data: { summary },
			},
		)
		expect(res.ok(), `the colleague's change ${res.status()}`).toBe(true)
	} finally {
		await colleague.dispose()
	}

	await open(page, `/modules/${id}`)
	// The object sidebar opens collapsed.
	const tab = page.getByRole('tab', { name: 'History' }).first()
	const openSidebar = page.getByRole('button', { name: 'Open sidebar' })
	await expect(tab.or(openSidebar).first()).toBeVisible({ timeout: 30_000 })
	if (await openSidebar.isVisible()) {
		await openSidebar.click()
	}
	await tab.click({ timeout: 30_000 })
	// One entry per change: when, who and the action, with the number of
	// changed fields; opening it unfolds the details and the changed fields.
	const entry = page
		.getByRole('tabpanel', { name: 'History' })
		.getByRole('link', { name: /Platform Colleague update/ })
		.first()
	await expect(entry, 'the change names the colleague').toBeVisible({
		timeout: 30_000,
	})
	await expect(entry, 'the change carries its time').toHaveText(
		/\d{4}, \d{1,2}:\d{2}/,
	)
	await entry.click()
	const detail = page.getByRole('tabpanel', { name: 'History' })
	await expect(detail, 'the change lists its new value').toContainText(summary, {
		timeout: 15_000,
	})
	await expect(detail, 'the change names the field').toContainText('summary')
})

// @e2e platform-properties::an-organisation-applies-its-house-style
test('a primary colour set in theming reaches the buttons and menu', async ({
	page,
}) => {
	const colour = '#8a1c7c'
	const set = await ctx.post('/index.php/apps/theming/ajax/updateStylesheet', {
		data: { setting: 'primary_color', value: colour },
	})
	expect(set.ok(), `theming accepted the colour (${set.status()})`).toBe(true)
	try {
		for (const route of ['/', '/modules']) {
			await open(page, route)
			await expect(page.locator('main').first()).toBeVisible({
				timeout: 30_000,
			})
			const primary = await page.evaluate(() =>
				getComputedStyle(document.body)
					.getPropertyValue('--color-primary-element')
					.trim()
					.toLowerCase(),
			)
			expect(primary, `${route}: the theme colour is the primary`).toBe(colour)
			// The colour drawn by the app's own surface (buttons, links, the
			// KPI figures) and by the active menu item (its marker or fill).
			const painted = await page.evaluate((rgb) => {
				const uses = (el: Element): boolean =>
					[null, '::before', '::after'].some((pseudo) => {
						const style = getComputedStyle(el, pseudo)
						return [
							style.color,
							style.backgroundColor,
							style.borderLeftColor,
							style.borderBottomColor,
						].includes(rgb)
					})
				const count = (root: Element | null): number =>
					root
						? [root, ...root.querySelectorAll('*')].filter(uses).length
						: 0
				return {
					main: count(document.querySelector('main')),
					menu: count(
						document.querySelector(
							'#app-navigation-vue .active, #app-navigation-vue [aria-current="page"]',
						),
					),
				}
			}, 'rgb(138, 28, 124)')
			expect(
				painted.main,
				`${route}: the page draws in the colour`,
			).toBeGreaterThan(0)
			expect(
				painted.menu,
				`${route}: the active menu item draws in the colour`,
			).toBeGreaterThan(0)
		}
	} finally {
		await ctx.post('/index.php/apps/theming/ajax/undoChanges', {
			data: { setting: 'primary_color' },
		})
	}
})

// @e2e platform-properties::an-installation-without-access-to-vendor-services
test('with every outside route cut, the catalogue loads and takes a new application', async ({
	page,
}) => {
	// The browser may only reach this Nextcloud; anything else is aborted and
	// recorded. The sandbox server itself has no route to Conduction services.
	const origin = new URL(BASE_URL).origin
	const outside: string[] = []
	await page.route('**/*', async (route) => {
		const url = route.request().url()
		if (
			url.startsWith(origin)
			|| url.startsWith('data:')
			|| url.startsWith('blob:')
		) {
			await route.continue()
			return
		}
		outside.push(url)
		await route.abort()
	})

	await open(page, '/')
	await expect(page.locator('main').first()).toContainText('Organisaties', {
		timeout: 30_000,
	})
	await open(page, '/modules')
	await expect(page.getByTestId('entry-wizard-add')).toBeVisible({
		timeout: 30_000,
	})
	await open(page, `/modules/${created[1][1]}`)
	await expect(page.locator('main').first()).toContainText(
		`${RUN_ID} platform beta`,
		{ timeout: 30_000 },
	)

	const name = `${RUN_ID} platform offline`
	await open(page, '/modules')
	await page.getByTestId('entry-wizard-add').click()
	const dialog = page.getByRole('dialog')
	await expect(dialog.getByTestId('entry-wizard-details')).toBeVisible({
		timeout: 30_000,
	})
	await dialog.getByTestId('entry-wizard-field-name').fill(name)
	await dialog.getByRole('button', { name: 'Next' }).click()
	await expect(dialog.getByTestId('entry-wizard-related')).toBeVisible()
	await dialog.getByRole('button', { name: 'Next' }).click()
	await dialog.getByRole('button', { name: 'Create application' }).click()
	await expect(page).toHaveURL(/\/modules\/[0-9a-f-]{36}/, { timeout: 30_000 })

	const rows = (await findAll(ctx, config.register, 'module', name)).filter(
		(row) => String(row.name) === name,
	)
	expect(rows, 'the application is stored').toHaveLength(1)
	created.push(['module', String(rows[0].id ?? '')])
	expect(outside, 'no request left this Nextcloud').toEqual([])
})
