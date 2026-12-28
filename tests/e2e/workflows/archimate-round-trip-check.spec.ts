// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * ArchiMate round-trip check: an admin checks a small model file before
 * importing it in the ArchiMate section of the app's admin settings
 * (src/views/settings/sections/ArchiMateRoundTripCheck.vue), and reads a
 * row per category with the summary. The check writes nothing to the
 * register (only its report is kept as the last check), so nothing is seeded
 * or cleaned up. The card's round-trip line then names that check.
 *
 * The report rules are covered by tests/Unit/Service/ArchiMateModelComparatorTest.php,
 * tests/Unit/Service/ArchiMateRoundTripServiceTest.php,
 * tests/Unit/Controller/SettingsControllerRoundTripCheckTest.php,
 * tests/vitest/archiMateRoundTrip.spec.js and tests/vitest/archiMateRoundTripCheck.spec.js.
 *
 * Written from the change's scenarios; not yet run against a live instance.
 *
 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-004-the-admin-settings-page-shall-show-the-round-trip-report
 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-003-only-an-admin-shall-run-the-check-and-the-old-round-trip-endpoint-shall-be-removed
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, request as playwrightRequest, test } from '@playwright/test'
import { resolve } from 'node:path'
import { BASE_URL, newApiContext, RUN_ID } from './_fixtures.ts'
import { dismissSupportDialog } from './_ui.ts'

// The suite loads as CommonJS (no import.meta), as the other specs do with __dirname.
const FIXTURE = resolve(__dirname, '../../data/archimate_golden.xml')

let apiCtx: APIRequestContext

test.beforeAll(async () => {
	apiCtx = await newApiContext()
})

test.afterAll(async () => {
	await apiCtx.dispose()
})

// @e2e archimate-round-trip-check::an-admin-checks-a-small-model-before-importing-it
// @e2e archimate-round-trip-check::the-card-names-the-last-check
test('an admin checks a small model before importing it', async ({ page }) => {
	await page.goto('/settings/admin/stackiq#data', {
		waitUntil: 'domcontentloaded',
	})
	await dismissSupportDialog(page)
	// Board SkSettingsData: the picker sits behind Check round trip.
	await page
		.getByRole('button', { name: 'Check round trip' })
		.click({ timeout: 30000 })
	await expect(
		page.getByRole('heading', { name: 'Check a model file' }),
	).toBeVisible()

	await page.getByLabel('Model file to check').setInputFiles(FIXTURE)
	await expect(
		page.getByRole('radio', { name: 'Before import (nothing is written)' }),
	).toBeChecked()
	await page.getByRole('button', { name: 'Check', exact: true }).click()

	const result = page.getByTestId('round-trip-result')
	await expect(result).toBeVisible({ timeout: 60000 })
	for (const category of ['Elements', 'Relationships', 'Views']) {
		await expect(result.getByRole('rowheader', { name: category })).toBeVisible()
	}
	await expect(result.getByText(/^(No losses found|Losses in: .+)$/)).toBeVisible()
	await expect(page.getByTestId('round-trip-line')).toHaveText(
		/^Round-trip check of .+ came back unchanged\./,
	)
})

// @e2e archimate-round-trip-check::the-card-names-the-last-check
test('the card names the last check after a reload, with its report behind View report', async ({
	page,
}) => {
	const res = await apiCtx.get(
		'/index.php/apps/stackiq/api/archimate/round-trip-check/last',
	)
	expect(res.status()).toBe(200)
	const { last } = await res.json()
	expect(last, 'the previous test ran a check').not.toBeNull()
	expect(last.fileName).toBe('archimate_golden.xml')

	await page.goto('/settings/admin/stackiq#data', {
		waitUntil: 'domcontentloaded',
	})
	await dismissSupportDialog(page)
	await expect(page.getByTestId('round-trip-line')).toHaveText(
		/^Round-trip check of .+ came back unchanged\./,
		{ timeout: 30000 },
	)
	await page.getByRole('button', { name: 'View report' }).click()
	await expect(
		page
			.getByTestId('round-trip-result')
			.getByRole('rowheader', { name: 'Elements' }),
	).toBeVisible()
})

// @e2e archimate-round-trip-check::only-an-admin-reads-the-last-check
test('a signed-in user who is not an admin cannot read the last check', async () => {
	const userId = `roundtrip-${RUN_ID}`
	const password = `Roundtrip-${RUN_ID}-Pw!9`
	const created = await apiCtx.post('/ocs/v2.php/cloud/users?format=json', {
		form: { userid: userId, password },
	})
	expect(created.ok(), await created.text()).toBe(true)
	const user = await playwrightRequest.newContext({
		baseURL: BASE_URL,
		storageState: { cookies: [], origins: [] },
		httpCredentials: { username: userId, password, send: 'always' },
		extraHTTPHeaders: { 'OCS-APIREQUEST': 'true' },
	})
	try {
		// Prove the context is that user, so a 403 is the rule and not a failed login.
		const whoami = await user.get('/ocs/v2.php/cloud/user?format=json')
		expect((await whoami.json()).ocs.data.id).toBe(userId)

		const res = await user.get(
			'/index.php/apps/stackiq/api/archimate/round-trip-check/last',
		)
		expect(res.status()).toBe(403)
	} finally {
		await user.dispose()
		await apiCtx.delete(`/ocs/v2.php/cloud/users/${userId}?format=json`)
	}
})

test('the old round-trip endpoint is gone', async () => {
	const res = await apiCtx.post(
		'/index.php/apps/stackiq/api/archimate/test-round-trip',
	)

	// No route serves it any more. Nextcloud answers 405 when the path still
	// matches a route of another verb (the app's page fallback), 404 otherwise.
	expect([404, 405]).toContain(res.status())
})
