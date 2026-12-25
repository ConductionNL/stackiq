/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e — the connections list shows only what the reader may read
 * (catalogue-connection-pages REQ-CCP-001).
 *
 * The admin registers one connection in its own organisation and one while
 * active in another municipality, without a publication date. An information
 * manager of the first organisation opens the Connections page: only the
 * first is listed, and the objects API agrees.
 *
 * @spec openspec/specs/catalogue-connection-pages/spec.md
 */

import type { APIRequestContext, Browser } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { randomBytes } from 'node:crypto'
import { BASE_URL } from '../base-url.ts'
import {
	createObject,
	deleteObject,
	newApiContext,
	resolveConfig,
	RUN_ID,
} from '../workflows/_fixtures.ts'
import { APP_BASE, dismissSupportDialog, dismissWalkthrough } from './_helpers.ts'

test.describe.configure({ mode: 'serial' })

const OR_API = '/index.php/apps/openregister/api'

let ctx: APIRequestContext
let config: VoorzieningenConfig
let previousActive = ''
const created: Array<[string, string]> = []
const uid = `ccp-im-${randomBytes(3).toString('hex')}`
const password = `Pw-${randomBytes(9).toString('hex')}`
const own = `${RUN_ID} own connection`
const foreign = `${RUN_ID} other municipality connection`

/**
 * Seed one object and keep it for cleanup.
 *
 * @param schema The schema slug.
 * @param data   The object.
 * @return Its id.
 */
async function seed(schema: string, data: Record<string, unknown>): Promise<string> {
	const id = await createObject(ctx, config.register, schema, data)
	created.push([schema, id])
	return id
}

/**
 * Make an organisation the admin's active one.
 *
 * @param uuid The organisation.
 */
async function activate(uuid: string): Promise<void> {
	const res = await ctx.post(`${OR_API}/organisations/${uuid}/set-active`, {
		data: {},
	})
	expect(res.ok(), `set-active ${uuid}: ${res.status()}`).toBe(true)
}

/**
 * Wait until a stackiq organisation is an OpenRegister organisation.
 *
 * @param uuid The organisation's uuid.
 */
async function awaitOrganisation(uuid: string): Promise<void> {
	for (let attempt = 0; attempt < 20; attempt++) {
		if ((await ctx.get(`${OR_API}/organisations/${uuid}`)).ok()) return
		if (attempt % 5 === 0) {
			await ctx.post('/index.php/apps/stackiq/api/settings/sync', {
				data: { minutesBack: 5 },
			})
		}
		await new Promise((resolve) => setTimeout(resolve, 1000))
	}
	throw new Error(`organisation ${uuid} did not sync to OpenRegister`)
}

/**
 * Sign in as an account through the login form, in a fresh context.
 *
 * @param browser The browser.
 * @return The signed-in page.
 */
async function signIn(browser: Browser) {
	const context = await browser.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	const page = await context.newPage()
	await page.goto('/index.php/login')
	await page.locator('input[name="user"]').fill(uid)
	await page.locator('input[name="password"]').fill(password)
	await page.locator('button[type="submit"]').first().click()
	await page.waitForURL((url) => !/\/login(\?|$|\/)/.test(url.pathname), {
		timeout: 60_000,
	})
	return page
}

test.beforeAll(async () => {
	ctx = await newApiContext()
	config = await resolveConfig(ctx)
	const me = await (await ctx.get('/index.php/apps/stackiq/api/me')).json()
	previousActive = me?.organisations?.active?.uuid ?? ''
	expect(previousActive, 'the admin has an active organisation').not.toBe('')

	const x = await seed('module', { name: `${RUN_ID} connection app X` })
	const y = await seed('module', { name: `${RUN_ID} connection app Y` })
	await seed('connection', {
		name: own,
		moduleA: x,
		moduleB: y,
		dataExchangeDirection: 'AtoB',
		type: 'api',
	})

	const other = await seed('organization', {
		name: `${RUN_ID} other municipality`,
		type: 'Municipality',
		status: 'Active',
		contactsUid: `${RUN_ID}-other-municipality`,
	})
	await awaitOrganisation(other)
	await ctx.post(`${OR_API}/organisations/${other}/join`, { data: {} })
	await activate(other)
	try {
		await seed('connection', {
			name: foreign,
			moduleA: x,
			moduleB: y,
			dataExchangeDirection: 'AtoB',
			type: 'api',
		})
	} finally {
		await activate(previousActive)
	}

	const user = await ctx.post('/ocs/v2.php/cloud/users?format=json', {
		form: { userid: uid, password, 'groups[]': 'gebruik-beheerder' },
	})
	expect(user.ok(), `create ${uid}: ${user.status()}`).toBe(true)
	const join = await ctx.post(`${OR_API}/organisations/${previousActive}/join`, {
		data: { userId: uid },
	})
	expect([200, 201, 409], `join ${uid}: ${join.status()}`).toContain(join.status())
})

test.afterAll(async () => {
	for (const [schema, id] of created.reverse()) {
		await deleteObject(ctx, config.register, schema, id)
	}
	await ctx.delete(`/ocs/v2.php/cloud/users/${uid}?format=json`)
	await ctx.dispose()
})

// @e2e catalogue-connection-pages::a-connection-of-another-municipality-stays-hidden
test("another municipality's unpublished connection stays out of the list", async ({
	browser,
}) => {
	const reader = await playwrightRequest.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
		httpCredentials: { username: uid, password, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIREQUEST': 'true' },
	})
	try {
		const res = await reader.get(
			`${OR_API}/objects/${config.register}/connection?_search=${encodeURIComponent(RUN_ID)}&_limit=50`,
		)
		expect(res.ok(), `the reader's list ${res.status()}`).toBe(true)
		const names = ((await res.json()).results ?? []).map(
			(row: Record<string, unknown>) => String(row.name),
		)
		expect(names, 'the API lists the own connection only').toEqual([own])
	} finally {
		await reader.dispose()
	}

	const page = await signIn(browser)
	await page.goto(`${APP_BASE}/koppelingen?_search=${encodeURIComponent(RUN_ID)}`)
	await dismissSupportDialog(page)
	await dismissWalkthrough(page)
	const main = page.locator('main').first()
	await expect(main.getByText(own).first()).toBeVisible({ timeout: 30_000 })
	await expect(main.getByText(foreign)).toHaveCount(0)
	await page.context().close()
})
