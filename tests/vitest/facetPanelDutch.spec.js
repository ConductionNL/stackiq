// @vitest-environment jsdom

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * For a Dutch reader the facet panel names its dimensions and the Save as
 * view action in Dutch: the labels the faceted index hands the facet sidebar,
 * and the save modal's title, are translated through the shipped
 * l10n/nl.js catalogue (gemma-faceted-search, "Facet panel renders in the
 * user's selected language").
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-labels-and-ui-strings-are-translated
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const ROOT = path.resolve(__dirname, '..', '..')

/**
 * The translations l10n/nl.js registers.
 *
 * @return {Record<string, string>} Key to Dutch value.
 */
function dutch() {
	let registered = null
	const OC = {
		L10N: {
			register: (app, translations) => {
				registered = translations
			},
		},
	}
	new Function('OC', fs.readFileSync(path.join(ROOT, 'l10n', 'nl.js'), 'utf8'))(OC)
	return registered
}

const nl = vi.hoisted(() => ({ catalogue: {} }))

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => nl.catalogue[text] ?? text,
	translatePlural: (app, one, many, count) => nl.catalogue[count === 1 ? one : many] ?? (count === 1 ? one : many),
}))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@conduction/nextcloud-vue', () => ({
	CnDialog: defineComponent({ name: 'CnDialog', render: () => h('div') }),
	CnFacetSidebar: defineComponent({ name: 'CnFacetSidebar', render: () => h('div') }),
	CnIndexPage: defineComponent({ name: 'CnIndexPage', render: () => h('div') }),
}))
vi.mock('../../src/modals/SaveFacetViewModal.vue', () => ({
	default: defineComponent({ name: 'SaveFacetViewModal', render: () => h('div') }),
}))

nl.catalogue = dutch()

const { default: View } = await import('../../src/views/FacetedCatalogIndexView.vue')

describe('the facet panel for a Dutch reader', () => {
	it('names the GEMMA dimensions in Dutch', () => {
		const schema = View.computed.facetDimensionSchema.call({})
		const titles = Object.fromEntries(
			Object.entries(schema.properties).map(([key, prop]) => [key, prop.title]),
		)

		expect(titles).toMatchObject({
			referenceComponent: 'Referentiecomponent',
			standard: 'Standaard',
			applicationService: 'Applicatieservice',
			domain: 'Domein',
		})
	})

	it('titles the Save as view action in Dutch', () => {
		const modal = fs.readFileSync(
			path.join(ROOT, 'src/modals/SaveFacetViewModal.vue'),
			'utf8',
		)

		expect(modal).toContain(":name=\"t('stackiq', 'Save as view')\"")
		expect(nl.catalogue['Save as view']).toBe('Opslaan als weergave')
	})
})
