// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * axe on every tab of the admin page (change admin-settings-tabs, task 2.1):
 * each of General, Data, Exchange and Access, opened through its fragment,
 * has no WCAG 2.2 AA violation inside the app's settings host. Nextcloud's
 * own chrome around the page is not the app's and is left out.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 */
import AxeBuilder from '@axe-core/playwright'
import { expect, test } from '@playwright/test'

const ADMIN = '/settings/admin/stackiq'
const TABS = [
	{ id: 'general', label: 'General' },
	{ id: 'data', label: 'Data' },
	{ id: 'exchange', label: 'Exchange' },
	{ id: 'access', label: 'Access' },
]

for (const tab of TABS) {
	// @e2e fe-settings-ui::a-link-opens-the-tab-of-its-section
	test(`admin settings tabs: the ${tab.label} tab passes axe (WCAG 2.2 AA)`, async ({
		page,
	}) => {
		await page.goto(`${ADMIN}#${tab.id}`, { waitUntil: 'domcontentloaded' })
		const strip = page.locator(
			'#stackiq-settings [data-testid="cn-admin-settings-tabs"]',
		)
		await expect(strip).toBeVisible({ timeout: 30000 })
		await expect(strip.getByRole('tab', { name: tab.label })).toHaveAttribute(
			'aria-selected',
			'true',
		)
		if (tab.id !== 'general') {
			await expect(
				page.getByTestId(`stackiq-settings-tab-${tab.id}`),
			).toBeVisible({ timeout: 30000 })
		}
		// The tab's sections fill in from their own reads; wait for the loading indicators to go.
		await expect(
			page.locator(
				'#stackiq-settings .loading-icon, #stackiq-settings [aria-busy="true"]',
			),
		).toHaveCount(0, { timeout: 30000 })

		const result = await new AxeBuilder({ page })
			.include('#stackiq-settings')
			.withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
			.analyze()

		const found = result.violations.map(
			(v) =>
				`${v.id} (${v.impact}): ${v.nodes.map((n) => n.target.join(' ')).join(', ')}`,
		)
		expect(found, found.join('\n')).toEqual([])
	})
}
