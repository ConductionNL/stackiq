/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ensureObjectType() on a page opened straight from a link: the settings are
 * not loaded yet, and the store's getSchemaConfig() throws "Settings not
 * loaded" until they are. Found on a live instance: the application page's
 * Roadmap, Connection map and Contracts panels all said "could not be loaded".
 *
 * With the catalogue the page provides (initial state) a type registers by
 * its slug there, as the settings load would, without reading the settings.
 *
 * @spec openspec/specs/application-page/spec.md#requirement-req-apg-003-the-application-page-lists-the-contracts-behind-the-application
 * @spec openspec/specs/fe-shell-navigation/spec.md
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const store = vi.hoisted(() => ({ objectStore: {}, catalogue: null }))

vi.mock('../../src/store/store.js', () => store)
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) => (app === 'stackiq' && key === 'catalogue' && store.catalogue !== null ? store.catalogue : fallback),
}))

const { ensureObjectType, ensureObjectTypeOrSlug, ensureSettingsLoaded } = await import('../../src/utils/objectTypes.js')

/**
 * A store like the real one: getSchemaConfig throws until the settings are loaded.
 *
 * @param {Array} trace Calls are appended here.
 * @param {object} [options] Overrides.
 * @param {boolean} [options.canFetch] Whether the store can fetch its settings.
 * @return {object} The fake store.
 */
function storeWithoutSettings(trace, { canFetch = true } = {}) {
	const fake = {
		settings: null,
		objectTypeRegistry: {},
		registerObjectType: (...args) => trace.push(['registerObjectType', ...args]),
		getSchemaConfig(type) {
			trace.push(['getSchemaConfig', type])
			if (!this.settings) {
				throw new Error('Settings not loaded')
			}
			return { register: '26', schema: '49' }
		},
	}
	if (canFetch) {
		fake.fetchSettings = async () => {
			trace.push(['fetchSettings'])
			fake.settings = { voorzieningen: { register: '26' } }
		}
	}
	return fake
}

describe('ensureObjectType without loaded settings', () => {
	let trace

	beforeEach(() => {
		trace = []
	})

	it('loads the settings first, then registers the type', async () => {
		store.objectStore = storeWithoutSettings(trace)

		await ensureObjectType('connection')

		expect(trace).toEqual([
			['fetchSettings'],
			['getSchemaConfig', 'connection'],
			['registerObjectType', 'connection', '49', '26'],
		])
	})

	it('does not throw when the settings cannot be loaded', async () => {
		store.objectStore = storeWithoutSettings(trace, { canFetch: false })

		await expect(ensureObjectType('connection')).resolves.toBeUndefined()
		expect(trace).toEqual([['getSchemaConfig', 'connection']])
	})

	it('does nothing for a type the store already knows', async () => {
		store.objectStore = storeWithoutSettings(trace)
		store.objectStore.objectTypeRegistry = { connection: { schema: '49', register: '26' } }

		await ensureObjectType('connection')

		expect(trace).toEqual([])
	})
})

describe('ensureSettingsLoaded before a slug registration', () => {
	it('loads missing settings so a type registers by slug in the configured register', async () => {
		const trace = []
		const fake = storeWithoutSettings(trace)
		fake.getSchemaConfig = () => {
			throw new Error('Settings not loaded')
		}
		store.objectStore = fake

		await ensureSettingsLoaded()
		ensureObjectTypeOrSlug('processStep')

		expect(trace).toEqual([
			['fetchSettings'],
			['registerObjectType', 'processStep', 'processStep', '26'],
		])
	})

	it('does not fetch again when the settings are there', async () => {
		const trace = []
		store.objectStore = storeWithoutSettings(trace)
		store.objectStore.settings = { voorzieningen: { register: '26' } }

		await ensureSettingsLoaded()

		expect(trace).toEqual([])
	})
})

describe('ensureObjectType with the page-provided catalogue', () => {
	let trace

	beforeEach(() => {
		trace = []
		store.catalogue = { id: 27, schemas: [{ id: 49, slug: 'usage', title: 'Usage' }] }
	})

	afterEach(() => {
		store.catalogue = null
	})

	it('registers a type the catalogue carries without reading the settings', async () => {
		store.objectStore = storeWithoutSettings(trace)

		await ensureObjectType('usage')

		expect(trace).toEqual([['registerObjectType', 'usage', 49, 27]])
	})

	it('reads the settings for a type the catalogue does not carry', async () => {
		store.objectStore = storeWithoutSettings(trace)

		await ensureObjectType('connection')

		expect(trace).toEqual([
			['fetchSettings'],
			['getSchemaConfig', 'connection'],
			['registerObjectType', 'connection', '49', '26'],
		])
	})

	it('keeps to the loaded settings once they are there', async () => {
		store.objectStore = storeWithoutSettings(trace)
		store.objectStore.settings = { voorzieningen: { register: '26' } }

		await ensureObjectType('usage')

		expect(trace).toEqual([
			['getSchemaConfig', 'usage'],
			['registerObjectType', 'usage', '49', '26'],
		])
	})
})
