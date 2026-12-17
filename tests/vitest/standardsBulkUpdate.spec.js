// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Data tab's standards bulk update card (board SkSettingsData):
 * it shows the compliance claims the run reads, opens the bulk sync dialog
 * from "Update all", reloads the counts after a run, loads them only when no
 * other section has, and says so when the register is not configured; the
 * overdue count, read again after a run.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-admin-page-is-one-shell-with-tabs
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { h, reactive } from 'vue'

const settings = vi.hoisted(() => ({ store: null }))
const axios = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@nextcloud/axios', () => ({ default: axios }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => settings.store,
}))
vi.mock('../../src/modals/BulkSyncDialog.vue', () => ({
	default: {
		name: 'BulkSyncDialog',
		props: ['open', 'complianceCount'],
		emits: ['update:open', 'loadingChange', 'synced'],
		render() {
			return h('div', {
				class: 'bulk-sync',
				'data-open': String(this.open),
				'data-count': String(this.complianceCount),
			})
		},
	},
}))

const { default: StandardsBulkUpdate } =
	await import('../../src/views/settings/sections/StandardsBulkUpdate.vue')

const LOADED = { timestamp: 1764470000 }
const ROWS = [
	{ register: 'Voorzieningen', type: 'Organisatie', count: 12, configured: true },
	{ register: 'Voorzieningen', type: 'Compliancy', count: 1240, configured: true },
]

/**
 * Mount the card over a settings store state.
 *
 * @param {object} state The store state.
 * @return {Promise<object>} The wrapper.
 */
async function mountCard(
	state,
	overdue = { overdue: 17, checkedAt: '2026-11-30T03:00:00+00:00' },
) {
	axios.get.mockReset()
	axios.get.mockResolvedValue({ data: { success: true, overdue } })
	settings.store = reactive({
		statistics: LOADED,
		formattedStatistics: ROWS,
		loadingStatistics: false,
		loadStatistics: vi.fn().mockResolvedValue(undefined),
		...state,
	})
	const wrapper = mount(StandardsBulkUpdate, {
		global: {
			stubs: {
				NcSettingsSection: {
					props: ['name'],
					render() {
						return h(
							'section',
							{ 'data-name': this.name },
							this.$slots.default?.(),
						)
					},
				},
				NcButton: {
					props: ['disabled'],
					emits: ['click'],
					template:
						'<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
				},
				NcLoadingIcon: true,
				SyncIcon: true,
			},
		},
	})
	await flushPromises()
	return wrapper
}

describe('StandardsBulkUpdate', () => {
	it('shows the compliance claims the run reads, without loading counts another section loaded', async () => {
		const wrapper = await mountCard({})

		expect(wrapper.find('section').attributes('data-name')).toBe(
			'Update standards in bulk',
		)
		expect(
			wrapper.find('[data-testid="standards-bulk-update-count"]').text(),
		).toBe((1240).toLocaleString())
		expect(settings.store.loadStatistics).not.toHaveBeenCalled()
		expect(wrapper.find('.bulk-sync').attributes('data-count')).toBe('1240')
	})

	it('opens the bulk sync dialog from Update all and reloads the counts after a run', async () => {
		const wrapper = await mountCard({})

		await wrapper.find('button').trigger('click')
		expect(wrapper.find('.bulk-sync').attributes('data-open')).toBe('true')

		const dialog = wrapper.findComponent({ name: 'BulkSyncDialog' })
		dialog.vm.$emit('loadingChange', true)
		await flushPromises()
		expect(wrapper.find('button').attributes('disabled')).toBeDefined()
		dialog.vm.$emit('loadingChange', false)
		dialog.vm.$emit('synced')
		await flushPromises()
		expect(settings.store.loadStatistics).toHaveBeenCalledTimes(1)
		dialog.vm.$emit('update:open', false)
		await flushPromises()
		expect(wrapper.find('.bulk-sync').attributes('data-open')).toBe('false')
	})

	it('loads the counts itself when nothing has loaded them yet', async () => {
		await mountCard({ statistics: { timestamp: null }, formattedStatistics: [] })

		expect(settings.store.loadStatistics).toHaveBeenCalledTimes(1)
	})

	it('says the register is not configured and disables Update all', async () => {
		const wrapper = await mountCard({ formattedStatistics: [] })

		expect(wrapper.text()).toContain(
			'The catalogue register is not configured yet',
		)
		expect(
			wrapper.find('[data-testid="standards-bulk-update-count"]').exists(),
		).toBe(false)
		expect(wrapper.find('button').attributes('disabled')).toBeDefined()
	})

	it('names the overdue applications from the stored count, and reads it again after a run', async () => {
		const wrapper = await mountCard({})

		expect(axios.get).toHaveBeenCalledWith(
			'/index.php/apps/stackiq/api/standards/overdue',
		)
		expect(
			wrapper.get('[data-testid="standards-bulk-update-overdue"]').text(),
		).toBe(
			'17 applications whose standards are out of step with their compliance claims',
		)

		axios.get.mockResolvedValueOnce({
			data: {
				success: true,
				overdue: { overdue: 1, checkedAt: '2026-11-30T14:00:00+00:00' },
			},
		})
		wrapper.findComponent({ name: 'BulkSyncDialog' }).vm.$emit('synced')
		await flushPromises()
		expect(axios.get).toHaveBeenCalledTimes(2)
		expect(
			wrapper.get('[data-testid="standards-bulk-update-overdue"]').text(),
		).toBe(
			'1 application whose standards are out of step with its compliance claims',
		)
	})

	it('says the count has not run yet, also when it cannot be read', async () => {
		let wrapper = await mountCard({}, null)
		expect(
			wrapper.get('[data-testid="standards-bulk-update-overdue"]').text(),
		).toBe('Not counted yet')

		axios.get.mockReset()
		axios.get.mockRejectedValue(new Error('403'))
		wrapper = mount(StandardsBulkUpdate, {
			global: {
				stubs: {
					NcSettingsSection: {
						render() {
							return h('section', this.$slots.default?.())
						},
					},
					NcButton: true,
					NcLoadingIcon: true,
					SyncIcon: true,
				},
			},
		})
		await flushPromises()
		expect(
			wrapper.get('[data-testid="standards-bulk-update-overdue"]').text(),
		).toBe('Not counted yet')
	})
})
