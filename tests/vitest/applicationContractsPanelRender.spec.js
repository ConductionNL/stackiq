// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The application page's Contracts panel as it renders: one row per contract
 * with its number, type, end date and status, the number linking to that
 * contract's detail page, and the empty and error states.
 *
 * @spec openspec/specs/contract-administration/spec.md
 */

import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const loader = vi.hoisted(() => ({ loadApplicationContracts: vi.fn() }))
vi.mock('../../src/utils/applicationContracts.js', () => loader)
vi.mock('../../src/utils/objectTypes.js', () => ({ ensureObjectType: vi.fn() }))
vi.mock('../../src/store/store.js', () => ({
	objectStore: { fetchCollectionForOptions: vi.fn() },
}))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('@nextcloud/vue', async () => {
	const { h } = await import('vue')
	return {
		NcLoadingIcon: { render: () => h('span', { class: 'loading' }) },
		NcNoteCard: {
			render() {
				return h('div', { class: 'note' }, this.$slots.default?.())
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
 * Mount the panel for one application once its contracts have loaded.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountPanel() {
	const wrapper = mount(ApplicationContractsPanel, {
		props: { objectId: 'app-1' },
		global: { stubs: { 'router-link': RouterLinkStub } },
	})
	await flushPromises()
	return wrapper
}

describe('ApplicationContractsPanel', () => {
	beforeEach(() => {
		loader.loadApplicationContracts.mockReset()
	})

	it('lists each contract with number, type, end date and status, linking to its detail page', async () => {
		loader.loadApplicationContracts.mockResolvedValue([
			{
				id: 'c-1',
				contractNumber: 'CT-001',
				contractType: 'SaaS',
				endDate: '2027-03-31',
				status: 'Active',
			},
			{
				'@self': { id: 'c-2' },
				contractType: 'Licence',
				endDate: '2026-12-31',
				status: 'Expired',
			},
		])

		const wrapper = await mountPanel()

		expect(loader.loadApplicationContracts).toHaveBeenCalledWith(
			'app-1',
			expect.any(Function),
		)
		const rows = wrapper.findAll('tbody tr')
		expect(rows).toHaveLength(2)
		expect(rows[0].findAll('td').map((cell) => cell.text())).toEqual([
			'CT-001',
			'SaaS',
			'2027-03-31',
			'Active',
		])
		expect(rows[1].findAll('td').map((cell) => cell.text())).toEqual([
			'Contract',
			'Licence',
			'2026-12-31',
			'Expired',
		])
		const links = wrapper.findAllComponents(RouterLinkStub)
		expect(links[0].props('to')).toEqual({
			name: 'ContractDetail',
			params: { id: 'c-1' },
		})
		expect(links[1].props('to')).toEqual({
			name: 'ContractDetail',
			params: { id: 'c-2' },
		})
	})

	it('says so when the application has no contracts', async () => {
		loader.loadApplicationContracts.mockResolvedValue([])

		const wrapper = await mountPanel()

		expect(wrapper.find('table').exists()).toBe(false)
		expect(wrapper.text()).toContain('No contracts found for this application')
	})

	it('shows an error instead of a table when the contracts cannot be loaded', async () => {
		loader.loadApplicationContracts.mockRejectedValue(new Error('down'))

		const wrapper = await mountPanel()

		expect(wrapper.find('table').exists()).toBe(false)
		expect(wrapper.text()).toContain('The contracts could not be loaded.')
	})
})
