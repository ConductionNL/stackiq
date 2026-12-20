/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Playwright e2e — an entry's page withdraws a published entry
 * (open-data-publishing REQ-ODP-011).
 *
 * A published application is opened on its page; Withdraw in the
 * Publication menu sets the depublication date, the badge turns to Not
 * published, and an anonymous reader no longer gets the entry.
 *
 * @spec openspec/specs/open-data-publishing/spec.md
 */

import type { APIRequestContext } from '@playwright/test'
import type { VoorzieningenConfig } from '../workflows/_fixtures.ts'

import { expect, request as playwrightRequest, test } from '@playwright/test'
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

const OBJECTS = '/index.php/apps/openregister/api/objects'

let ctx: APIRequestContext
let config: VoorzieningenConfig
let id = ''

/**
 * Read the entry as an anonymous client.
 *
 * @return The HTTP status and, when found, the entry.
 */
async function readAnonymously(): Promise<number> {
	const anonymous = await playwrightRequest.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
	})
	try {
		const res = await anonymous.get(`${OBJECTS}/${config.register}/module/${id}`)
		return res.status()
	} finally {
		await anonymous.dispose()
	}
}

test.beforeAll(async () => {
	ctx = await newApiContext()
	config = await resolveConfig(ctx)
	id = await createObject(ctx, config.register, 'module', {
		name: `${RUN_ID} published application`,
		publicationDate: new Date(Date.now() - 24 * 60 * 60 * 1000).toISOString(),
	})
})

test.afterAll(async () => {
	if (id !== '') {
		await deleteObject(ctx, config.register, 'module', id)
	}
	await ctx.dispose()
})

// @e2e open-data-publishing::withdrawing-a-published-application
test('Withdraw on the page takes a published application off the public catalogue', async ({
	page,
}) => {
	expect(await readAnonymously(), 'published: anyone may read it').toBe(200)

	await page.goto(`${APP_BASE}/modules/${id}`)
	await dismissSupportDialog(page)
	await dismissWalkthrough(page)
	const badge = page.getByTestId('publication-badge').first()
	await expect(badge).toHaveText('Published', { timeout: 30_000 })

	const withdrawn = page.waitForResponse(
		(res) =>
			res.request().method() !== 'GET'
			&& /depublish|withdraw|publication/i.test(res.url()),
	)
	// One action left (Withdraw) renders inline; with more it sits in the
	// Publication menu.
	const inline = page.getByRole('button', { name: 'Withdraw' }).first()
	if (await inline.isVisible().catch(() => false)) {
		await inline.click()
	} else {
		await page.getByRole('button', { name: 'Publication' }).first().click()
		await page.getByRole('menuitem', { name: 'Withdraw' }).click()
	}
	const confirm = page
		.getByRole('dialog')
		.getByRole('button', { name: /Withdraw|Confirm/ })
	if (
		await confirm
			.first()
			.isVisible()
			.catch(() => false)
	) {
		await confirm.first().click()
	}
	expect((await withdrawn).ok(), 'the publication endpoint accepted it').toBe(true)
	await expect(badge).toHaveText('Not published', { timeout: 15_000 })

	const stored = await (
		await ctx.get(`${OBJECTS}/${config.register}/module/${id}`)
	).json()
	const depublished = stored.depublicationDate ?? stored['@self']?.depublished
	expect(depublished, 'the depublication date is set').toBeTruthy()
	expect(new Date(String(depublished)).getTime()).toBeLessThanOrEqual(Date.now())
	expect(
		await readAnonymously(),
		'withdrawn: an anonymous reader gets nothing',
	).not.toBe(200)
})
