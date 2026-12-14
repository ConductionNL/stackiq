// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * fe-settings-ui: the admin settings sections persist what the admin saves.
 *
 * settings.spec.ts proves the sections render. This suite drives the Save
 * flows of the sections on `/settings/admin/stackiq` and proves the THEN of
 * each scenario: the section reports the result, and a reload of the page
 * shows the saved value (the persisted state, not the in-memory one).
 *
 * Every test restores what it changed, so the suite can run on a shared
 * instance more than once.
 *
 * @spec openspec/specs/fe-settings-ui/spec.md
 */
import type { Locator, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import fs from 'node:fs'
import path from 'node:path'

/**
 * Open the app's admin settings page on a tab and wait for its shell.
 *
 * @param page The page.
 * @param tab The tab fragment, empty for General.
 * @return The settings host element.
 */
async function gotoSettings(page: Page, tab = ''): Promise<Locator> {
	await page.goto('/settings/admin/stackiq' + (tab ? '#' + tab : ''), {
		waitUntil: 'domcontentloaded',
	})
	const main = page.locator('#stackiq-settings')
	await expect(main.getByText('Stackiq', { exact: false }).first()).toBeVisible({
		timeout: 30000,
	})
	return main
}

/**
 * A Nextcloud toast with the given text.
 *
 * @param page The page.
 * @param text The toast text (a substring).
 * @return The toast locator.
 */
function toast(page: Page, text: string | RegExp): Locator {
	// Nextcloud 34's dialogs render toasts with hashed class names; the text is
	// the stable handle.
	return page.getByText(text).first()
}

// @e2e fe-settings-ui::save-group-mapping
test('settings: a generic user group the admin adds and saves is still there after a reload', async ({
	page,
}) => {
	const groupName = 'e2e-group-' + Date.now()
	let main = await gotoSettings(page)
	let section = main.getByTestId('usergroups-part-groups')
	await expect(
		section.getByRole('heading', { name: 'Generic User Groups', exact: true }),
	).toBeVisible({ timeout: 30000 })

	const before = await section.getByLabel('Group Name').count()
	await section.getByRole('button', { name: 'Add Group' }).click()
	const fields = section.getByLabel('Group Name')
	await expect(fields).toHaveCount(before + 1)
	// The new, empty field is the last generic group.
	const generic = section.locator('.tab-panel').first().getByLabel('Group Name')
	await generic.last().fill(groupName)

	await section.getByRole('button', { name: 'Save', exact: true }).click()
	await expect(toast(page, 'All user groups saved successfully')).toBeVisible({
		timeout: 30000,
	})

	// Persisted: a fresh page load shows the group.
	main = await gotoSettings(page)
	section = main.getByTestId('usergroups-part-groups')
	const reloaded = section.locator('.tab-panel').first().getByLabel('Group Name')
	await expect(reloaded.last()).toHaveValue(groupName, { timeout: 30000 })

	// Restore: remove it again and save.
	await section
		.locator('.tab-panel')
		.first()
		.getByRole('button', { name: 'Remove group' })
		.last()
		.click()
	await section.getByRole('button', { name: 'Save', exact: true }).click()
	await expect(toast(page, 'All user groups saved successfully')).toBeVisible({
		timeout: 30000,
	})
	main = await gotoSettings(page)
	section = main.getByTestId('usergroups-part-groups')
	await expect(
		section.locator('.tab-panel').first().getByLabel('Group Name').first(),
	).toBeVisible({ timeout: 30000 })
	const values = await section
		.locator('.tab-panel')
		.first()
		.getByLabel('Group Name')
		.evaluateAll((inputs) =>
			inputs.map((input) => (input as HTMLInputElement).value),
		)
	expect(values).not.toContain(groupName)
})

// @e2e fe-settings-ui::save-cronjob-configuration
test('settings: the organisation a background job runs in is saved and shown as configured after a reload', async ({
	page,
}) => {
	let main = await gotoSettings(page)
	let card = main
		.locator('.cronjob-card')
		.filter({ hasText: 'Organization Contact Sync' })
	await expect(card).toBeVisible({ timeout: 30000 })
	const requesttoken = await page.evaluate(
		() => (window as any).OC?.requestToken ?? '',
	)
	try {
		await expect(card.getByText('Not configured')).toBeVisible()
		const save = card.getByRole('button', { name: 'Save', exact: true })
		// Nothing chosen yet, so there is nothing to save.
		await expect(save).toBeDisabled()

		await card.locator('.v-select').click()
		await page.getByRole('option').filter({ hasText: 'Default' }).first().click()
		await expect(save).toBeEnabled()
		await save.click()

		await expect(toast(page, 'Cronjob configuration saved')).toBeVisible({
			timeout: 30000,
		})
		await expect(
			card.getByText('Configured - Job will run with proper authorization'),
		).toBeVisible()

		// Persisted: after a reload the job still runs in that organisation.
		main = await gotoSettings(page)
		card = main
			.locator('.cronjob-card')
			.filter({ hasText: 'Organization Contact Sync' })
		await expect(
			card.getByText('Configured - Job will run with proper authorization'),
		).toBeVisible({ timeout: 30000 })
		await expect(card.locator('.v-select')).toContainText('Default Organisation')
	} finally {
		// Restore: the section cannot clear a choice, so put the job back unset.
		await page.request.post('/index.php/apps/stackiq/api/settings/cronjobs', {
			data: {
				jobId: 'organization_contact_sync',
				organisationUuid: null,
				enabled: true,
			},
			headers: { 'OCS-APIRequest': 'true', requesttoken },
		})
	}
})

// @e2e fe-settings-ui::test-and-save-email-settings
test('settings: the email section reports its connection test and keeps the saved sender after a reload', async ({
	page,
}) => {
	const senderName = 'E2E sender ' + Date.now()
	let main = await gotoSettings(page)
	let section = main.locator('#section-email')
	await expect(
		section.getByRole('heading', { name: 'Email Settings', exact: true }),
	).toBeVisible({ timeout: 30000 })
	const originalName = await section.getByLabel('Sender Name').inputValue()
	const enable = section.getByText('Enable Email Notifications')
	const wasEnabled = await section
		.getByRole('switch', { name: 'Enable Email Notifications' })
		.isChecked()

	try {
		if (!wasEnabled) {
			await enable.click()
		}
		await expect(section.getByLabel('Sender Name')).toBeEnabled()
		await section.getByLabel('Sender Name').fill(senderName)

		// Test: the section reports the result of the connection test.
		await section.getByRole('button', { name: 'Testing', exact: true }).click()
		await section.getByRole('button', { name: 'Test Connection' }).click()
		await expect(section.locator('.test-result').first()).toBeVisible({
			timeout: 30000,
		})
		await expect(section.locator('.test-result').first()).not.toBeEmpty()

		// Save: the section reports it and the settings outlive a reload.
		await section.getByRole('button', { name: 'Save Email Settings' }).click()
		await expect(toast(page, 'Configuration saved successfully')).toBeVisible({
			timeout: 30000,
		})

		main = await gotoSettings(page)
		section = main.locator('#section-email')
		await expect(section.getByLabel('Sender Name')).toHaveValue(senderName, {
			timeout: 30000,
		})
		await expect(
			section.getByRole('switch', { name: 'Enable Email Notifications' }),
		).toBeChecked()
	} finally {
		// Restore the sender name and the switch through the same section.
		main = await gotoSettings(page)
		section = main.locator('#section-email')
		await expect(section.getByLabel('Sender Name')).toBeVisible({
			timeout: 30000,
		})
		if (await section.getByLabel('Sender Name').isEnabled()) {
			await section.getByLabel('Sender Name').fill(originalName)
		}
		if (
			!wasEnabled
			&& (await section
				.getByRole('switch', { name: 'Enable Email Notifications' })
				.isChecked())
		) {
			await section.getByText('Enable Email Notifications').click()
		}
		const save = section.getByRole('button', { name: 'Save Email Settings' })
		if (await save.isEnabled()) {
			await save.click()
			await expect(
				toast(page, 'Configuration saved successfully'),
			).toBeVisible({ timeout: 30000 })
		}
	}
})

/**
 * The OpenRegister Integration section and its AMEF object type with the given title.
 *
 * @param main The settings host.
 * @param title The object type's title.
 * @return The section and the object type block.
 */
async function amefObjectType(
	main: Locator,
	title: string,
): Promise<{ section: Locator; item: Locator }> {
	const section = main.locator('.settings-section').filter({
		has: main.page().getByRole('heading', { name: 'OpenRegister Integration' }),
	})
	await main.getByRole('button', { name: /^AMEF/ }).click()
	const item = main
		.locator('.object-type-section:visible')
		.filter({ hasText: title })
	await expect(item).toBeVisible({ timeout: 30000 })
	return { section, item }
}

// @e2e fe-settings-ui::save-openregister-mapping
test('settings: a schema the admin maps in the OpenRegister integration is saved and still mapped after a reload', async ({
	page,
}) => {
	let main = await gotoSettings(page)
	await expect(
		main.getByRole('heading', { name: 'OpenRegister Integration' }),
	).toBeVisible({ timeout: 30000 })
	// Map the AMEF view schema to the model schema, then put it back: the endpoint
	// keeps a mapping once set (an empty value is ignored), so a swap between
	// two real schemas is the change this test can undo.
	let { section, item } = await amefObjectType(main, 'View Schema')
	await expect(item.locator('.vs__selected')).toContainText('View', {
		timeout: 30000,
	})

	try {
		await item.locator('.v-select').click()
		await page.getByRole('option').filter({ hasText: 'Model' }).first().click()
		await expect(item.locator('.vs__selected')).toContainText('Model')

		await section.getByRole('button', { name: 'Save', exact: true }).click()
		await expect(
			toast(page, 'OpenRegister configuration saved successfully'),
		).toBeVisible({ timeout: 30000 })

		// Persisted: the mapping comes back from the server after a reload.
		main = await gotoSettings(page)
		;({ section, item } = await amefObjectType(main, 'View Schema'))
		await expect(item.locator('.vs__selected')).toContainText('Model', {
			timeout: 30000,
		})
	} finally {
		// Restore: the view schema maps to the schema named View again.
		main = await gotoSettings(page)
		;({ section, item } = await amefObjectType(main, 'View Schema'))
		if (
			!((await item.locator('.vs__selected').textContent()) ?? '').includes(
				'View',
			)
		) {
			await item.locator('.v-select').click()
			await page
				.getByRole('option')
				.filter({ hasText: /^\s*View\s*$/ })
				.first()
				.click()
			await section.getByRole('button', { name: 'Save', exact: true }).click()
			await expect(
				toast(page, 'OpenRegister configuration saved successfully'),
			).toBeVisible({ timeout: 30000 })
		}
	}
})

// @e2e fe-settings-ui::import-an-archimate-file
test('settings: an ArchiMate file the admin picks is imported and the section shows the import summary', async ({
	page,
}) => {
	test.setTimeout(180000)
	const main = await gotoSettings(page, 'data')
	const input = main.getByTestId('archimate-file-input')
	await expect(input).toBeAttached({ timeout: 30000 })

	// The import starts on the pick (board SkSettingsData has no separate Import step).
	await input.setInputFiles(
		path.resolve(__dirname, '../fixtures/shared-usage-docs-view.xml'),
	)

	const summary = main
		.locator('.result-card')
		.filter({ hasText: 'Import Summary' })
	await expect(summary).toBeVisible({ timeout: 150000 })
	// The section reports the result: the model's three elements, its view and
	// the model itself were processed.
	await expect(
		page.getByText(/Successfully imported 5 objects in/).first(),
	).toBeVisible({ timeout: 30000 })
	await expect(
		summary.getByRole('button', { name: 'Show details for 0 import errors' }),
	).toBeDisabled()
	await expect(main.getByText('Import Failed')).toHaveCount(0)
})

// @e2e fe-settings-ui::export-to-archimate
test('settings: Export Base hands the admin an ArchiMate exchange file', async ({
	page,
}) => {
	test.setTimeout(180000)
	const main = await gotoSettings(page, 'data')
	const exportButton = main.getByRole('button', { name: 'Export Base' })
	await expect(exportButton).toBeVisible({ timeout: 30000 })

	const downloadPromise = page.waitForEvent('download', { timeout: 150000 })
	await exportButton.click()
	const download = await downloadPromise

	expect(download.suggestedFilename()).toMatch(/\.(xml|archimate)$/)
	const file = await download.path()
	const xml = fs.readFileSync(file, 'utf8')
	// An ArchiMate Open Exchange model, with the catalogue's elements in it.
	expect(xml).toContain('http://www.opengroup.org/xsd/archimate/3.0/')
	expect(xml).toMatch(/<model[\s>]/)
	expect(xml).toMatch(/<element[\s>]/)
	// The section reports the export.
	await expect(toast(page, 'ArchiMate file exported successfully')).toBeVisible({
		timeout: 30000,
	})
	// The button is usable again once the export finished.
	await expect(main.getByRole('button', { name: 'Export Base' })).toBeEnabled()
})
