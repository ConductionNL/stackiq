// @vitest-environment jsdom
/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The real object store (createObjectStore with the stackiq plugin): a
 * legacy `saveObject(objectItem, { register, schema })` call and the new
 * `saveObject(type, objectData)` call reach the same OpenRegister
 * POST/PUT URL, and loading the settings registers every schema of the
 * stackiq register as an object type the store can build URLs for.
 *
 * @spec openspec/specs/softwarecatalog-store-migration/spec.md
 */

import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

// The vitest alias swaps the library for a small stub; this file needs the
// library's real object store, so it loads the store sources directly.
vi.mock('@conduction/nextcloud-vue', async () => {
	const lib = '../../node_modules/@conduction/nextcloud-vue/src/'
	return {
		...(await vi.importActual('./stubs/conduction-nextcloud-vue.js')),
		...(await import(lib + 'utils/headers.js')),
		...(await import(lib + 'store/useObjectStore.js')),
		filesPlugin: (await import(lib + 'store/plugins/files.js')).filesPlugin,
		auditTrailsPlugin: (await import(lib + 'store/plugins/auditTrails.js'))
			.auditTrailsPlugin,
		relationsPlugin: (await import(lib + 'store/plugins/relations.js'))
			.relationsPlugin,
	}
})
vi.mock('../../src/composables/orClient.js', async (importOriginal) => ({
	...(await importOriginal()),
	getActiveOrganisationUuid: () => null,
}))

const { useObjectStore } = await import('../../src/store/modules/object.js')

const OR = '/index.php/apps/openregister/api/objects'

/**
 * A fetch Response double.
 *
 * @param {*} body The JSON body.
 * @return {object} The response.
 */
function reply(body) {
	return { ok: true, status: 200, json: async () => body }
}

let fetchSpy

beforeEach(() => {
	setActivePinia(createPinia())
	fetchSpy = vi.spyOn(globalThis, 'fetch')
})

afterEach(() => {
	fetchSpy.mockRestore()
})

/**
 * The URL path of a fetch call, without a query string.
 *
 * @param {Array} call The mock call.
 * @return {string} The path.
 */
function pathOf(call) {
	return String(call[0]).split('?')[0]
}

describe('softwarecatalog-store-migration', () => {
	it('legacy CRUD signatures keep working: both save signatures hit the same OpenRegister URL', async () => {
		fetchSpy.mockImplementation(async () => reply({ id: 'o1' }))
		const store = useObjectStore()
		store.registerObjectType('organisatie', 's9', 'r7')

		await store.saveObject('organisatie', { naam: 'A' })
		await store.saveObject({ naam: 'A' }, { register: 'r7', schema: 's9' })
		expect(fetchSpy.mock.calls.map((c) => [pathOf(c), c[1].method])).toEqual([
			[`${OR}/r7/s9`, 'POST'],
			[`${OR}/r7/s9`, 'POST'],
		])

		fetchSpy.mockClear()
		await store.saveObject('organisatie', { id: 'o1', naam: 'B' })
		await store.saveObject(
			{ '@self': { id: 'o1' }, naam: 'B' },
			{ register: 'r7', schema: 's9' },
		)
		expect(fetchSpy.mock.calls.map((c) => [pathOf(c), c[1].method])).toEqual([
			[`${OR}/r7/s9/o1`, 'PUT'],
			[`${OR}/r7/s9/o1`, 'PUT'],
		])
	})

	it('registerObjectType is invoked on bootstrap: every schema of the register gets a register/schema mapping', async () => {
		fetchSpy.mockImplementation(async (url) => {
			if (String(url).endsWith('/api/settings')) {
				return reply({
					availableRegisters: [
						{
							id: 'r7',
							slug: 'stackiq',
							schemas: [
								{ id: 's1', slug: 'applicatie' },
								{ id: 's2', slug: 'organisatie' },
							],
						},
						{
							id: 'r8',
							slug: 'other',
							schemas: [{ id: 's3', slug: 'x' }],
						},
					],
				})
			}
			return reply({ results: [] })
		})
		const store = useObjectStore()
		await store.fetchSettings()

		expect(store._buildUrl('applicatie').split('?')[0]).toBe(`${OR}/r7/s1`)
		expect(store._buildUrl('organisatie', 'o1').split('?')[0]).toBe(
			`${OR}/r7/s2/o1`,
		)
		expect(store.objectTypeRegistry.x).toBeUndefined()

		fetchSpy.mockClear()
		await store.fetchCollection('applicatie')
		expect(pathOf(fetchSpy.mock.calls[0])).toBe(`${OR}/r7/s1`)
	})
})
