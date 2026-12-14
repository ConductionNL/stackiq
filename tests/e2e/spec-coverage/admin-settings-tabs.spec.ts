// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * The admin page is one CnAdminSettingsShell with tabs (change
 * admin-settings-tabs, REQ-FE-311; fleet rule hydra admin-settings-tabs):
 * General, Data, Exchange and Access, the open tab in the address fragment,
 * only the open tab mounted. Written from the change's scenarios; the live
 * run is task 2.1.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
import { expect, test } from '@playwright/test'
import { collectAppErrors, expectNoAppErrors } from './_helpers.ts'

const ADMIN = '/settings/admin/stackiq'

// @e2e fe-settings-ui::a-link-opens-the-tab-of-its-section
test('admin settings tabs: a link to #exchange opens the Exchange tab only', async ({
	page,
}) => {
	const bag = collectAppErrors(page)
	await page.goto(ADMIN + '#exchange', { waitUntil: 'domcontentloaded' })
	const host = page.locator('#stackiq-settings')
	const strip = host.locator('[data-testid="cn-admin-settings-tabs"]')
	await expect(strip).toBeVisible({ timeout: 30000 })

	for (const label of ['General', 'Data', 'Exchange', 'Access']) {
		await expect(strip.getByRole('tab', { name: label })).toBeVisible()
	}
	await expect(strip.getByRole('tab', { name: 'Exchange' })).toHaveAttribute(
		'aria-selected',
		'true',
	)

	// Lazy tabs: the Exchange tab's sections are mounted, the other tabs' are not.
	await expect(host.getByTestId('stackiq-settings-tab-exchange')).toBeVisible({
		timeout: 30000,
	})
	await expect(host.locator('#section-itsm')).toBeAttached()
	await expect(host.getByTestId('stackiq-settings-tab-data')).toHaveCount(0)
	await expect(host.getByTestId('stackiq-settings-tab-access')).toHaveCount(0)

	expectNoAppErrors(bag)
})

// @e2e fe-settings-ui::picking-a-tab-puts-it-in-the-address
test('admin settings tabs: picking a tab puts it in the fragment, Back returns', async ({
	page,
}) => {
	await page.goto(ADMIN, { waitUntil: 'domcontentloaded' })
	const strip = page.locator(
		'#stackiq-settings [data-testid="cn-admin-settings-tabs"]',
	)
	await expect(strip).toBeVisible({ timeout: 30000 })
	await expect(strip.getByRole('tab', { name: 'General' })).toHaveAttribute(
		'aria-selected',
		'true',
	)

	await strip.getByRole('tab', { name: 'Access' }).click()
	await expect(page).toHaveURL(/\/settings\/admin\/stackiq#access$/)
	await expect(page.getByTestId('stackiq-settings-tab-access')).toBeVisible({
		timeout: 30000,
	})

	await page.goBack()
	await expect(strip.getByRole('tab', { name: 'General' })).toHaveAttribute(
		'aria-selected',
		'true',
	)
	await expect(page.getByTestId('stackiq-settings-tab-access')).toHaveCount(0)
})

// @e2e fe-settings-ui::check-all-checks-the-integrations-and-shows-the-new-state
test('admin settings tabs: Check all on the Integrations card asks integriq to check the integrations', async ({
	page,
}) => {
	const bag = collectAppErrors(page)
	const rows = await page.request.get(
		'/index.php/apps/openregister/api/objects/integriq/app_connection?app=stackiq&_limit=50',
		{
			headers: { 'OCS-APIREQUEST': 'true' },
		},
	)
	await page.goto(ADMIN + '#exchange', { waitUntil: 'domcontentloaded' })
	const card = page.locator('#section-integrations')
	const checkAll = card.getByTestId('integrations-check-all')
	await expect(checkAll).toBeVisible({ timeout: 30000 })

	if (rows.status() === 404) {
		// Integriq is not installed: the card says so and Check all stays off.
		await expect(checkAll).toBeDisabled()
		expectNoAppErrors(bag)
		return
	}

	const results = (await rows.json()).results ?? []
	test.skip(
		results.length === 0,
		'integriq lists no stackiq connections on this instance',
	)
	const probe = page.waitForResponse((response) =>
		response.url().includes('/apps/integriq/api/connections/probe'),
	)
	await checkAll.click()
	expect((await probe).status()).toBe(200)
	await expect(card.getByTestId('integrations-check-result')).toHaveText(
		/^(Checked \d+ integrations\.|No integration has a linked source to check\.)$/,
	)

	expectNoAppErrors(bag)
})
