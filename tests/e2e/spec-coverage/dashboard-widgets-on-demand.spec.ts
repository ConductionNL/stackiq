// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Behavioural e2e coverage for loading the concept-organisaties Dashboard
 * widget on demand (dashboard-widgets-on-demand).
 *
 * Surface under test: the Nextcloud Dashboard (/apps/dashboard/) for a fresh
 * user whose layout is set through the Dashboard's own OCS layout endpoint.
 * The scripts the browser requests are recorded and compared with the rule:
 * without the widget on the layout, the shared nc-vue and vendor chunks are
 * never requested; with it, the widget's chunk loads and the widget draws.
 *
 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md#requirement-a-dashboard-without-the-stackiq-widget-loads-none-of-its-code
 */
import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { BASE_URL, newApiContext, RUN_ID } from '../workflows/_fixtures.ts'

const WIDGET_ID = 'softwarecatalog_concept_organisaties_widget'
const SHARED_CHUNKS = ['stackiq-shared-nc-vue.js', 'stackiq-shared-vendor.js']
const WIDGET_CHUNK = 'stackiq-concept-organisaties-widget-app.js'

/**
 * Make a fresh user with the given Dashboard layout, log them in and open the
 * Dashboard, recording every script URL the page requests.
 *
 * @param browser The browser.
 * @param admin An admin API context.
 * @param suffix A per-test suffix for the user id.
 * @param layout The Dashboard layout (widget ids).
 * @return The page, the requested script URLs and a cleanup function.
 */
async function dashboardWithLayout(
	browser: Browser,
	admin: APIRequestContext,
	suffix: string,
	layout: string[],
): Promise<{
	page: Page
	scripts: string[]
	stackiqBytes: () => number
	done: () => Promise<void>
}> {
	const userId = `dash-${suffix}-${RUN_ID}`.slice(0, 60)
	const password = `Dash-${RUN_ID}-Pw!9`
	const created = await admin.post('/ocs/v2.php/cloud/users?format=json', {
		form: { userid: userId, password },
	})
	expect(created.ok(), await created.text()).toBe(true)

	const api = await playwrightRequest.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
		httpCredentials: { username: userId, password, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIREQUEST': 'true' },
	})
	const saved = await api.post(
		'/ocs/v2.php/apps/dashboard/api/v3/layout?format=json',
		{ data: { layout } },
	)
	expect(saved.ok(), await saved.text()).toBe(true)
	const read = await api.get(
		'/ocs/v2.php/apps/dashboard/api/v3/layout?format=json',
	)
	expect((await read.json()).ocs.data.layout).toEqual(layout)

	const context = await browser.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await page.goto('/index.php/login')
	await page.fill('#user', userId)
	await page.fill('#password', password)
	await page.click('button[type=submit]')
	await page.waitForURL((url) => !url.pathname.includes('/login'), {
		timeout: 30000,
	})

	const scripts: string[] = []
	const sizes = new Map<string, number>()
	page.on('request', (req) => {
		if (req.resourceType() === 'script') scripts.push(req.url())
	})
	page.on('response', async (res) => {
		const path = new URL(res.url()).pathname
		if (/\/apps\/stackiq\/js\/.*\.js$/.test(path)) {
			sizes.set(path, (await res.body().catch(() => Buffer.alloc(0))).length)
		}
	})
	await page.goto('/index.php/apps/dashboard/', { waitUntil: 'load' })
	await page.waitForLoadState('networkidle').catch(() => {})

	return {
		page,
		scripts,
		stackiqBytes: () => [...sizes.values()].reduce((a, b) => a + b, 0),
		done: async () => {
			await context.close()
			await api.dispose()
			await admin.delete(`/ocs/v2.php/cloud/users/${userId}?format=json`)
		},
	}
}

/**
 * Whether one of the recorded URLs requests the named stackiq script.
 *
 * @param scripts The recorded script URLs.
 * @param file The file name.
 * @return True when requested.
 */
function requested(scripts: string[], file: string): boolean {
	return scripts.some((url) => new URL(url).pathname.endsWith(`/${file}`))
}

test.describe('dashboard-widgets-on-demand', () => {
	let admin: APIRequestContext

	test.beforeAll(async () => {
		admin = await newApiContext()
	})

	test.afterAll(async () => {
		await admin.dispose()
	})

	/**
	 * @e2e dashboard-widgets-on-demand::the-widget-is-not-on-the-layout
	 */
	test('without the widget on the layout the shared chunks are not requested', async ({
		browser,
	}) => {
		const { page, scripts, stackiqBytes, done } = await dashboardWithLayout(
			browser,
			admin,
			'off',
			['recommendations'],
		)
		try {
			// The registrar itself is loaded: stackiq is on this Dashboard.
			await expect
				.poll(() =>
					requested(scripts, 'stackiq-conceptOrganisatiesWidget.js'),
				)
				.toBe(true)
			await page.waitForTimeout(2000)
			for (const chunk of [...SHARED_CHUNKS, WIDGET_CHUNK]) {
				expect(requested(scripts, chunk), `${chunk} is not requested`).toBe(
					false,
				)
			}
			// Only the webpack runtime and the registrar: a few kilobytes, not
			// the widget's Vue, pinia and nextcloud-vue code under another name.
			expect(
				stackiqBytes(),
				'stackiq script bytes on the Dashboard',
			).toBeLessThan(100_000)
		} finally {
			await done()
		}
	})

	/**
	 * @e2e dashboard-widgets-on-demand::the-widget-is-on-the-layout
	 */
	test('with the widget on the layout its chunk loads and the widget draws', async ({
		browser,
	}) => {
		const { page, scripts, done } = await dashboardWithLayout(
			browser,
			admin,
			'on',
			[WIDGET_ID],
		)
		try {
			await expect
				.poll(() => requested(scripts, WIDGET_CHUNK), { timeout: 30000 })
				.toBe(true)
			await expect(
				page.locator('.concept-organisaties-widget').first(),
			).toBeVisible({ timeout: 30000 })
			await expect(
				page.getByRole('heading', { name: 'Draft organisations' }).first(),
			).toBeVisible()
		} finally {
			await done()
		}
	})
})
