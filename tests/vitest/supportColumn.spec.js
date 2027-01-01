// @vitest-environment jsdom

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A module catalogue filtered on a standard gains a Support column, and each
 * result says verified or claimed (module-compliance-assessment, "Buyer
 * shortlists modules by standard"): the facet's standard names are matched
 * to standard versions, the column is added only while states are known, and
 * the cell reads a module row's state from those states.
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-catalog-can-be-filtered-by-supported-standard
 */

import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one, many, count) => (count === 1 ? one : many),
}))

const { default: SupportStateCell } =
	await import('../../src/components/cells/SupportStateCell.vue')
const { moduleSupportStates, standardVersionUuidsByName } =
	await import('../../src/utils/complianceMatrix.js')
const { SUPPORT_COLUMN_KEY, withSupportColumn } =
	await import('../../src/utils/supportColumn.js')

const elements = [
	{ uuid: 'sv-zgw', gemmaType: 'standard_version', name: 'ZGW API 1.5' },
	{
		object: {
			uuid: 'sv-stuf',
			gemmaType: 'standard_version',
			title: 'StUF-ZKN 3.10',
		},
	},
	{ uuid: 'rc-zaak', gemmaType: 'reference_component', name: 'ZGW API 1.5' },
	{ uuid: 'sv-other', gemmaType: 'standard_version', name: 'Other' },
]

describe('standardVersionUuidsByName', () => {
	it('matches the facet names to standard versions only, by name or title', () => {
		expect(
			standardVersionUuidsByName(elements, ['ZGW API 1.5', 'StUF-ZKN 3.10']),
		).toEqual(['sv-zgw', 'sv-stuf'])
	})

	it('gives nothing without names', () => {
		expect(standardVersionUuidsByName(elements, [])).toEqual([])
		expect(standardVersionUuidsByName(elements, null)).toEqual([])
		expect(standardVersionUuidsByName(null, ['ZGW API 1.5'])).toEqual([])
	})
})

describe('withSupportColumn', () => {
	const columns = [{ key: 'name', label: 'Name' }]

	it('leaves the columns as they are without states', () => {
		expect(withSupportColumn(columns, { states: null, label: 'Support' })).toBe(
			columns,
		)
	})

	it('adds one Support column with the states while the filter is on', () => {
		const states = new Map([
			['module-a', 'verified'],
			['module-b', 'claimed'],
		])
		const shown = withSupportColumn(columns, {
			states,
			label: 'Support',
		})
		expect(shown).toHaveLength(2)
		expect(shown[1]).toEqual({
			key: SUPPORT_COLUMN_KEY,
			label: 'Support',
			widget: 'supportState',
			widgetProps: {
				states: { 'module-a': 'verified', 'module-b': 'claimed' },
			},
		})
		expect(withSupportColumn(shown, { states, label: 'Support' })).toHaveLength(
			2,
		)
	})
})

describe('SupportStateCell on a module row', () => {
	const states = Object.fromEntries(
		moduleSupportStates(
			[
				{
					module: 'module-a',
					standard_version: 'sv-zgw',
					evidence: 'Testrapport',
					verifiedBy: 'L. de Koning',
				},
				{
					module: 'module-b',
					standard_version: 'sv-zgw',
					evidence: 'Opgave leverancier',
				},
			],
			['sv-zgw'],
		),
	)

	it('shows verified and claimed per module', () => {
		const a = mount(SupportStateCell, {
			props: { row: { uuid: 'module-a', name: 'A' }, states },
		})
		expect(
			a.find('[data-testid="support-state-cell"]').attributes('data-state'),
		).toBe('verified')
		expect(a.text()).toContain('Verified')
		const b = mount(SupportStateCell, {
			props: { row: { id: 'module-b' }, states },
		})
		expect(
			b.find('[data-testid="support-state-cell"]').attributes('data-state'),
		).toBe('claimed')
		expect(b.text()).toContain('Claimed')
	})

	it('draws nothing for a module without a record', () => {
		const c = mount(SupportStateCell, {
			props: { row: { uuid: 'module-c' }, states },
		})
		expect(c.find('[data-testid="support-state-cell"]').exists()).toBe(false)
	})
})
