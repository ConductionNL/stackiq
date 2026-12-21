// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * A Dutch-locale administrator opens the ArchiMate import and export section
 * of the admin settings, and every wrapped label of that section renders in
 * Dutch with no English left (fe-object-modals, REQ l10n of the ArchiMate
 * settings).
 *
 * The English source strings are read from the component itself and looked up
 * in l10n/nl.json, so a new string added to the section is checked too. The
 * administrator is created for this run and removed in afterAll.
 *
 * @spec openspec/specs/fe-object-modals/spec.md
 */
import type { APIRequestContext, Browser, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { BASE_URL, newApiContext, RUN_ID } from '../workflows/_fixtures.ts'

const ADMIN_SETTINGS = '/index.php/settings/admin/stackiq'
const OCS = { 'OCS-APIRequest': 'true', Accept: 'application/json' }
const USER = { username: `${RUN_ID}-nl`, password: `Nl-${RUN_ID}-pw!1` }
const COMPONENT = resolve(
	__dirname,
	'../../../src/views/settings/sections/ArchiMateImportExport.vue',
)
const NL = JSON.parse(
	readFileSync(resolve(__dirname, '../../../l10n/nl.json'), 'utf8'),
).translations as Record<string, string>

let ctx: APIRequestContext

/**
 * The section's English source strings that have their own Dutch translation,
 * without placeholders (a placeholder string never renders verbatim).
 *
 * @return Pairs of English and Dutch.
 */
function translatedStrings(): Array<[string, string]> {
	const source = readFileSync(COMPONENT, 'utf8')
	const keys = [...source.matchAll(/t\('stackiq', '((?:[^'\\]|\\.)+)'/g)].map(
		(m) => m[1].replace(/\\'/g, "'"),
	)
	return [...new Set(keys)]
		.filter(
			(key) =>
				!key.includes('{') && typeof NL[key] === 'string' && NL[key] !== key,
		)
		.map((key) => [key, NL[key]])
}

/**
 * Sign in as the Dutch administrator in a fresh context.
 *
 * @param browser The browser.
 * @return The page.
 */
async function signIn(browser: Browser): Promise<Page> {
	const context = await browser.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	await context.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-support-dialog-shown:stackiq', '1')
		} catch {
			// No storage: nothing to dismiss up front.
		}
	})
	const page = await context.newPage()
	await page.goto('/index.php/login')
	await page.locator('input#user, input[name="user"]').first().fill(USER.username)
	await page
		.locator('input#password, input[name="password"]')
		.first()
		.fill(USER.password)
	await page.locator('button[type="submit"]').first().click()
	await page.waitForURL((url) => !/\/login(\?|$|\/)/.test(url.pathname), {
		timeout: 30000,
	})
	return page
}

test.beforeAll(async () => {
	ctx = await newApiContext()
	const made = await ctx.post('/ocs/v2.php/cloud/users?format=json', {
		headers: OCS,
		form: {
			userid: USER.username,
			password: USER.password,
			'groups[]': 'admin',
		},
	})
	expect(made.status(), await made.text()).toBe(200)
	const lang = await ctx.put(
		`/ocs/v2.php/cloud/users/${USER.username}?format=json`,
		{
			headers: OCS,
			form: { key: 'language', value: 'nl' },
		},
	)
	expect(lang.status(), await lang.text()).toBe(200)
})

test.afterAll(async () => {
	if (!ctx) return
	await ctx
		.delete(`/ocs/v2.php/cloud/users/${USER.username}`, { headers: OCS })
		.catch(() => undefined)
	await ctx.dispose()
})

// @e2e fe-object-modals::a-dutch-locale-user-opens-archimate-importexport-settings
test('archimate settings: a Dutch administrator reads the section in Dutch only', async ({
	browser,
}) => {
	const pairs = translatedStrings()
	expect(pairs.length, 'the section has translated strings').toBeGreaterThan(10)

	const page = await signIn(browser)
	try {
		await page.goto(`${ADMIN_SETTINGS}#data`, { waitUntil: 'domcontentloaded' })
		const heading = page.getByRole('heading', {
			name: NL['ArchiMate import and export'],
		})
		await expect(heading).toBeVisible({ timeout: 30000 })
		const section = page
			.locator('section, .settings-section, [class*="section"]')
			.filter({ has: heading })
			.last()
		await expect(section).toContainText(
			NL[
				'Open Group exchange format, opens in Archi and other modelling tools'
			],
		)

		// Every English source string that renders in this state is gone; its
		// Dutch form is what the section shows.
		const text = await section.innerText()
		const english = pairs
			.filter(([en]) => en.length > 3 && text.includes(en))
			.map(([en]) => en)
		expect(english, 'English left in the Dutch section').toEqual([])
		const shown = pairs.filter(([, nl]) => text.includes(nl))
		expect(
			shown.length,
			'Dutch labels rendered in the section',
		).toBeGreaterThanOrEqual(2)
	} finally {
		await page.context().close()
	}
})
