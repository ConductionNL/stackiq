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
 * @spec openspec/changes/admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */
import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { resolve } from 'node:path'
import { newApiContext } from './_fixtures.ts'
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

test('an admin checks a small model before importing it', async ({ page }) => {
	await page.goto('/settings/admin/stackiq#data', { waitUntil: 'domcontentloaded' })
	await dismissSupportDialog(page)
	// Board SkInstellingenGegevens: the picker sits behind Check round trip.
	await page.getByRole('button', { name: 'Check round trip' }).click({ timeout: 30000 })
	await expect(page.getByRole('heading', { name: 'Check a model file' })).toBeVisible()

	await page.getByLabel('Model file to check').setInputFiles(FIXTURE)
	await expect(page.getByRole('radio', { name: 'Before import (nothing is written)' })).toBeChecked()
	await page.getByRole('button', { name: 'Check', exact: true }).click()

	const result = page.getByTestId('round-trip-result')
	await expect(result).toBeVisible({ timeout: 60000 })
	for (const category of ['Elements', 'Relationships', 'Views']) {
		await expect(result.getByRole('rowheader', { name: category })).toBeVisible()
	}
	await expect(result.getByText(/^(No losses found|Losses in: .+)$/)).toBeVisible()
	await expect(page.getByTestId('round-trip-line')).toHaveText(/^Round-trip check of .+ came back unchanged\./)
})

test('the last check is read by an admin', async () => {
	const res = await apiCtx.get('/index.php/apps/stackiq/api/archimate/round-trip-check/last')

	expect(res.status()).toBe(200)
	expect(await res.json()).toHaveProperty('last')
})

test('the old round-trip endpoint is gone', async () => {
	const res = await apiCtx.post('/index.php/apps/stackiq/api/archimate/test-round-trip')

	// No route serves it any more. Nextcloud answers 405 when the path still
	// matches a route of another verb (the app's page fallback), 404 otherwise.
	expect([404, 405]).toContain(res.status())
})
