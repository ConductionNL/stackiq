// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * gemma-faceted-search: the facet panel speaks the user's language.
 *
 * A user whose Nextcloud language is Dutch opens the Applications page; the
 * four GEMMA dimension labels and the "Save as view" action render in Dutch,
 * not as the English source strings.
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-labels-and-ui-strings-are-translated
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { newApiContext, RUN_ID } from '../workflows/_fixtures.ts'
import { gotoAppRoute } from './_helpers.ts'

const USER = `nl-${RUN_ID}`.slice(0, 40)
const PASSWORD = `Nl-${RUN_ID}-pass!`

// Log in as the Dutch user, not as the suite's admin.
test.use({ storageState: { cookies: [], origins: [] } })

let admin: APIRequestContext

test.beforeAll(async () => {
	admin = await newApiContext()
	const created = await admin.post('/ocs/v2.php/cloud/users?format=json', {
		form: { userid: USER, password: PASSWORD },
	})
	expect(created.ok(), `creating ${USER}: ${await created.text()}`).toBe(true)
	for (const [key, value] of [
		['language', 'nl'],
		['locale', 'nl_NL'],
	]) {
		const set = await admin.put(`/ocs/v2.php/cloud/users/${USER}?format=json`, {
			form: { key, value },
		})
		expect(set.ok(), `setting ${key}: ${await set.text()}`).toBe(true)
	}
})

test.afterAll(async () => {
	await admin.delete(`/ocs/v2.php/cloud/users/${USER}?format=json`)
	await admin.dispose()
})

// @e2e gemma-faceted-search::facet-panel-renders-in-the-users-selected-language
test('the facet panel renders its dimensions and Save as view in Dutch for a Dutch user', async ({
	page,
}) => {
	await page.goto('/login', { waitUntil: 'domcontentloaded' })
	await page.locator('#user').fill(USER)
	await page.locator('#password').fill(PASSWORD)
	await page.locator('button[type="submit"]').click()
	await page.waitForURL((url) => !url.pathname.includes('/login'), {
		timeout: 30000,
	})

	await gotoAppRoute(page, '/modules')
	const sidebar = page.locator('.cn-facet-sidebar')
	await expect(sidebar).toBeVisible({ timeout: 30000 })

	for (const label of [
		'Referentiecomponent',
		'Standaard',
		'Applicatieservice',
		'Domein',
	]) {
		await expect(sidebar.getByRole('combobox', { name: label })).toBeVisible()
	}
	for (const english of ['Reference component', 'Application service', 'Domain']) {
		await expect(sidebar.getByRole('combobox', { name: english })).toHaveCount(0)
	}
	await expect(
		page.getByRole('button', { name: 'Opslaan als weergave' }),
	).toBeVisible()
	await expect(page.getByRole('button', { name: 'Save as view' })).toHaveCount(0)
})
