import type { Page } from '@playwright/test'

// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
/**
 * Behavioural e2e coverage for the GEMMA facet panel on the Applications index.
 *
 * Surface under test: src/views/FacetedCatalogIndexView.vue (the `CnFacetSidebar`
 * "GEMMA filters" panel next to the list) at /modules. Every assertion reads the
 * rendered panel, list or toolbar.
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md
 */
import { expect, test } from '@playwright/test'
import { gotoAppRoute } from './_helpers.ts'

const DIMENSIONS = [
	'Reference component',
	'Standard',
	'Application service',
	'Domain',
]

function facetGroup(page: Page, label: string) {
	return page
		.locator('.cn-facet-sidebar__group')
		.filter({
			has: page.locator('label.cn-facet-sidebar__label', { hasText: label }),
		})
		.first()
}

test.describe('gemma-faceted-search UI', () => {
	// @e2e gemma-faceted-search::facet-panel-renders-alongside-the-existing-index-page-toolbar
	test('the facet panel renders next to the list and shows all four GEMMA dimensions', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/modules')
		await expect(page.locator('.cn-facet-sidebar__title')).toHaveText(
			'GEMMA filters',
		)
		for (const label of DIMENSIONS) {
			await expect(facetGroup(page, label)).toBeVisible()
		}
		// The list, its quick filters and the Search tab keep rendering beside the panel.
		await expect(page.getByRole('table')).toBeVisible()
		await expect(page.getByText('Without DPIA (BBN2+)')).toBeVisible()
		await expect(
			page
				.getByRole('tab', { name: 'Search' })
				.or(page.getByText('Search').first()),
		).toBeVisible()
	})

	// @e2e gemma-faceted-search::a-facet-dimension-with-zero-available-values-is-visibly-disabled
	test('a dimension without any value offers no option to pick', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/modules')
		for (const label of DIMENSIONS) {
			const group = facetGroup(page, label)
			await group.getByRole('combobox').click()
			await expect(group.getByRole('option')).toHaveCount(0)
			await expect(page.getByText('No results', { exact: true })).toBeVisible()
			await page.keyboard.press('Escape')
		}
	})

	test('saving the filters as a view is not offered while no filter is selected', async ({
		page,
	}) => {
		await gotoAppRoute(page, '/modules')
		await expect(
			page.getByRole('button', { name: 'Save current filters as view' }),
		).toBeDisabled()
	})
})
