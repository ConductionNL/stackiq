// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The application page's Contracts panel shows each contract's annualised
 * cost, a one-off amount marked as one-off, and the totals below the table.
 *
 * @spec openspec/specs/contract-administration/spec.md
 */

import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

const loader = vi.hoisted(() => ({ loadApplicationContracts: vi.fn() }))
vi.mock('../../src/utils/applicationContracts.js', () => loader)
vi.mock('../../src/utils/objectTypes.js', () => ({ ensureObjectType: vi.fn() }))
vi.mock('../../src/store/store.js', () => ({
	objectStore: { fetchCollectionForOptions: vi.fn() },
}))
vi.mock('@nextcloud/l10n', () => ({
	getCanonicalLocale: () => 'nl-NL',
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (m, key) => vars[key] ?? m),
}))
vi.mock('@nextcloud/vue', async () => {
	const { h } = await import('vue')
	return {
		NcLoadingIcon: { render: () => h('span') },
		NcNoteCard: {
			render() {
				return h('div', this.$slots.default?.())
			},
		},
	}
})
vi.mock('@conduction/nextcloud-vue', async () => {
	const { h } = await import('vue')
	return {
		CnIcon: { render: () => h('i') },
		CnWidgetWrapper: {
			render() {
				return h('div', this.$slots.default?.())
			},
		},
	}
})

const { default: ApplicationContractsPanel } =
	await import('../../src/components/contracts/ApplicationContractsPanel.vue')

/**
 * Mount the panel over the given contracts.
 *
 * @param {object[]} contracts The contracts the loader returns.
 * @return {Promise<object>} The wrapper.
 */
async function mountPanel(contracts) {
	loader.loadApplicationContracts.mockResolvedValue(contracts)
	const wrapper = mount(ApplicationContractsPanel, {
		props: { objectId: 'app-1' },
		global: { stubs: { 'router-link': RouterLinkStub } },
	})
	await flushPromises()
	return wrapper
}

describe('ApplicationContractsPanel cost', () => {
	it('shows each annualised cost and totals them per year, with one-off amounts apart', async () => {
		const wrapper = await mountPanel([
			{ id: 'c-1', contractNumber: 'M', cost: 1000, costPeriod: 'Monthly' },
			{ id: 'c-2', contractNumber: 'Y', cost: 6000, costPeriod: 'Annually' },
			{ id: 'c-3', contractNumber: 'O', cost: 5000, costPeriod: 'One-off' },
		])

		const cost = wrapper
			.findAll('tbody tr')
			.map((row) => row.findAll('td').at(-1).text())
		expect(cost).toEqual(['12.000', '6.000', '5.000 (one-off)'])
		const totals = wrapper
			.findAll('tfoot tr')
			.map((row) => [row.find('th').text(), row.find('td').text()])
		expect(totals).toEqual([
			['Total per year', '18.000'],
			['One-off total', '5.000'],
		])
	})

	it('leaves out the one-off total when no contract is one-off', async () => {
		const wrapper = await mountPanel([
			{ id: 'c-1', contractNumber: 'M', cost: 250, costPeriod: 'Monthly' },
		])

		const rows = wrapper.findAll('tfoot tr')
		expect(rows).toHaveLength(1)
		expect(rows[0].find('td').text()).toBe('3.000')
	})
})
