// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * The way into the portfolio rationalization report: Reports in the app
 * navigation, then the report's card.
 *
 * @spec openspec/specs/portfolio-rationalization-time/spec.md
 */
import { expect, test } from '@playwright/test'
import { APP_MAIN, gotoAppRoute } from './_helpers.ts'

// @e2e portfolio-rationalization-time::a-user-opens-the-portfolio-report-from-the-reports-page
test('Reports in the navigation shows the portfolio card, and the card opens /portfolio-report', async ({
	page,
}) => {
	await gotoAppRoute(page, '/')
	// Reports sits in the Advanced foldout at the foot of the navigation.
	const nav = page.locator('[data-testid="cn-nav"]').first()
	await nav.locator('[data-testid="cn-nav-settings"]').click()
	await nav.locator('[data-testid="cn-nav-entry-ReportsMenu"] a').first().click()
	await expect(page).toHaveURL(/\/apps\/stackiq\/reports\/?$/)

	const main = page.locator(APP_MAIN).first()
	const card = main.locator('[data-testid="cn-report-card"]').filter({
		has: page.locator(
			'.cn-reports-page__card-title:text-is("Portfolio rationalization")',
		),
	})
	await expect(card).toHaveCount(1, { timeout: 30000 })
	await expect(card).toBeVisible()

	await card.click()
	await expect(page).toHaveURL(/\/apps\/stackiq\/portfolio-report\/?$/)
	// The dashboard's own header: its organisation filter and the CSV export.
	await expect(
		main.getByTestId('cn-page-filter-organisation').first(),
	).toBeVisible({ timeout: 30000 })
	await expect(
		main.getByText('Export CSV', { exact: true }).first(),
	).toBeVisible({ timeout: 30000 })
})
