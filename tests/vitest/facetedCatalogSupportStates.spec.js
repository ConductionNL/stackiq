// @vitest-environment jsdom

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * FacetedCatalogIndexView's support states under a standard filter: the
 * element read asks only for standard versions, the compliancy read only for
 * the chosen versions, and a read that was overtaken by a newer filter does
 * not overwrite the newer states.
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-catalog-can-be-filtered-by-supported-standard
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'

const store = vi.hoisted(() => ({
	objectStore: {
		fetchCollection: vi.fn(),
		getCollection: vi.fn(),
	},
}))

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
vi.mock('@conduction/nextcloud-vue', async () => ({
	CnDialog: (await import('./stubs/nextcloud-vue.js')).CnDialog,
	CnFacetSidebar: defineComponent({
		name: 'CnFacetSidebar',
		render: () => h('div'),
	}),
	CnIndexPage: defineComponent({ name: 'CnIndexPage', render: () => h('div') }),
}))
vi.mock('../../src/modals/SaveFacetViewModal.vue', () => ({
	default: defineComponent({ name: 'SaveFacetViewModal', render: () => h('div') }),
}))
vi.mock('../../src/store/store.js', () => store)
vi.mock('../../src/utils/objectTypeCollection.js', () => ({
	registerObjectTypeFromConfig: vi.fn(),
}))

const { default: View } = await import('../../src/views/FacetedCatalogIndexView.vue')

const ELEMENTS = [
	{ uuid: 'v-zgw', name: 'ZGW', gemmaType: 'standard_version' },
	{ uuid: 'v-other', name: 'Other', gemmaType: 'standard_version' },
]

/**
 * A plain instance whose standard filter can be changed.
 *
 * @param {Array<string>} names The standards filtered on.
 * @return {object} The instance.
 */
function instance(names) {
	const self = { activeStandardNames: names, supportStates: undefined }
	self.loadSupportStates = View.methods.loadSupportStates.bind(self)
	return self
}

/**
 * Answer the collections the view reads.
 *
 * @param {Array<object>} compliancy The compliancy records.
 * @return {void}
 */
function answer(compliancy) {
	store.objectStore.getCollection.mockImplementation((type) => ({
		results: type === 'element' ? ELEMENTS : compliancy,
	}))
}

beforeEach(() => {
	store.objectStore.fetchCollection.mockReset().mockResolvedValue(undefined)
	store.objectStore.getCollection.mockReset()
})

describe('loadSupportStates', () => {
	it('reads only standard versions, then only the chosen versions compliancy records', async () => {
		answer([{ module: 'm1', standard_version: 'v-zgw', result: 'meets' }])
		const vm = instance(['ZGW'])

		await vm.loadSupportStates()

		const reads = store.objectStore.fetchCollection.mock.calls
		expect(reads[0]).toEqual([
			'element',
			{ _limit: 1000, gemmaType: 'standard_version' },
		])
		expect(reads[1]).toEqual([
			'compliancy',
			{ _limit: 1000, standard_version: ['v-zgw'] },
		])
		expect(vm.supportStates.get('m1')).toBe('claimed')
	})

	it('shows a does-not-meet compliancy record as not met in the Support column', async () => {
		answer([
			{ module: 'm1', standard_version: 'v-zgw', result: 'does-not-meet' },
			{ module: 'm2', standard_version: 'v-zgw', result: 'meets' },
		])
		const vm = instance(['ZGW'])

		await vm.loadSupportStates()

		expect(vm.supportStates.get('m1')).toBe('not-met')
		expect(vm.supportStates.get('m2')).toBe('claimed')
	})

	it('shows no states and reads no compliancy when the name matches no standard version', async () => {
		answer([])
		const vm = instance(['Unknown'])

		await vm.loadSupportStates()

		expect(store.objectStore.fetchCollection).toHaveBeenCalledTimes(1)
		expect(vm.supportStates).toEqual(new Map())
	})

	it('drops the Support states when the filter clears', async () => {
		const vm = instance([])
		vm.supportStates = new Map([['m1', 'claimed']])

		await vm.loadSupportStates()

		expect(vm.supportStates).toBeNull()
		expect(store.objectStore.fetchCollection).not.toHaveBeenCalled()
	})

	it('does not let an overtaken read overwrite the newer states', async () => {
		answer([{ module: 'm1', standard_version: 'v-zgw', result: 'meets' }])
		let release
		store.objectStore.fetchCollection.mockImplementation((type) =>
			type === 'compliancy'
				? new Promise((resolve) => {
						release = resolve
					})
				: Promise.resolve(),
		)
		const vm = instance(['ZGW'])

		const slow = vm.loadSupportStates()
		await vi.waitFor(() => expect(release).toBeTypeOf('function'))
		vm.activeStandardNames = ['Other']
		vm.supportStates = new Map([['newer', 'verified']])
		release()
		await slow

		expect(vm.supportStates).toEqual(new Map([['newer', 'verified']]))
	})
})
