/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/realtime-updates-ui/spec.md#requirement-store-rendered-views-must-subscribe-to-live-updates-for-their-scope
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { reactive } from 'vue'

const subscriptions = []

vi.mock('@conduction/nextcloud-vue', () => ({
	useObjectSubscription: (store, type, id, options) => {
		subscriptions.push({ store, type, id, options })
	},
}))

const { useLiveCollections } =
	await import('../../src/composables/useLiveCollections.js')

beforeEach(() => {
	subscriptions.length = 0
})

describe('useLiveCollections', () => {
	it('subscribes the store to the collection scope of every listed type', () => {
		const store = reactive({ objectTypeRegistry: {} })

		useLiveCollections(store, ['kwetsbaarheid', 'module'])

		expect(
			subscriptions.map(({ store: s, type, id }) => [s === store, type, id]),
		).toEqual([
			[true, 'kwetsbaarheid', null],
			[true, 'module', null],
		])
	})

	// @spec openspec/specs/realtime-updates-ui/spec.md#scenario-subscription-waits-for-lazy-type-registration
	it('keeps a subscription off until its type is registered, then turns it on', () => {
		const store = reactive({ objectTypeRegistry: {} })

		useLiveCollections(store, ['kwetsbaarheid', 'module'])
		const [vulnerabilities, modules] = subscriptions.map(
			(subscription) => subscription.options.enabled,
		)
		expect([vulnerabilities.value, modules.value]).toEqual([false, false])

		store.objectTypeRegistry.kwetsbaarheid = { register: 'r', schema: 's' }
		expect([vulnerabilities.value, modules.value]).toEqual([true, false])

		store.objectTypeRegistry.module = { register: 'r', schema: 'm' }
		expect([vulnerabilities.value, modules.value]).toEqual([true, true])
	})

	it('treats a store without a registry as nothing registered', () => {
		const store = reactive({})

		useLiveCollections(store, ['module'])

		expect(subscriptions[0].options.enabled.value).toBe(false)
	})

	it('subscribes to nothing for an empty type list', () => {
		useLiveCollections(reactive({ objectTypeRegistry: {} }), [])

		expect(subscriptions).toEqual([])
	})
})
