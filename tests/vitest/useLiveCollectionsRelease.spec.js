// @vitest-environment jsdom

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A module view's live subscriptions end with the view: unmounting the
 * component that called useLiveCollections releases every subscription it
 * took, through the library's scope-bound useObjectSubscription (not a mock).
 *
 * @spec openspec/specs/realtime-updates-ui/spec.md#requirement-store-rendered-views-must-subscribe-to-live-updates-for-their-scope
 */

import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { defineComponent, h, reactive } from 'vue'

vi.mock('@conduction/nextcloud-vue', async () => ({
	useObjectSubscription: (
		await import(
			'@conduction/nextcloud-vue/src/composables/useObjectSubscription.js'
		)
	).useObjectSubscription,
}))

const { useLiveCollections } =
	await import('../../src/composables/useLiveCollections.js')

/**
 * A store double with the liveUpdatesPlugin's subscribe/unsubscribe pair.
 *
 * @return {object} The store, its open handles and its released handles.
 */
function liveStore() {
	const open = []
	const released = []
	const store = reactive({
		objectTypeRegistry: { kwetsbaarheid: {}, module: {} },
		subscribe: vi.fn(async (type, id) => {
			const handle = { type, id }
			open.push(handle)
			return handle
		}),
		unsubscribe: vi.fn(async (handle) => {
			released.push(handle)
		}),
	})
	return { store, open, released }
}

/**
 * Mount a view that subscribes to the given types.
 *
 * @param {object} store The store.
 * @param {Array<string>} types The rendered types.
 * @return {object} The wrapper.
 */
function mountView(store, types) {
	const View = defineComponent({
		setup() {
			useLiveCollections(store, types)
			return () => h('div')
		},
	})
	return mount(View)
}

describe('useLiveCollections lifecycle', () => {
	// @spec openspec/specs/realtime-updates-ui/spec.md#scenario-subscription-released-on-destroy
	it('releases every subscription of the view when the view is destroyed', async () => {
		const { store, open, released } = liveStore()
		const wrapper = mountView(store, ['kwetsbaarheid', 'module'])
		await flushPromises()

		expect(open.map((handle) => handle.type)).toEqual(['kwetsbaarheid', 'module'])
		expect(released).toEqual([])

		wrapper.unmount()
		await flushPromises()

		expect(released).toHaveLength(2)
		expect(released).toEqual(expect.arrayContaining(open))
	})

	it('takes no subscription for a type that is not registered yet', async () => {
		const { store, open } = liveStore()
		const wrapper = mountView(store, ['contract'])
		await flushPromises()

		expect(open).toEqual([])
		wrapper.unmount()
		await flushPromises()
		expect(store.unsubscribe).not.toHaveBeenCalled()
	})
})
