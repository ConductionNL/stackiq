// @vitest-environment jsdom

/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * CatalogPanels counts the stackiq register's schemas in ONE batched
 * OpenRegister request instead of one collection read per registered type,
 * shows those counts in the tables, keeps the pagination total for a pair
 * OpenRegister withholds (count null), and falls back to the per-type reads
 * when the request fails or there is nothing to count. With the catalogue
 * the page provides (initial state) it counts on mount without the settings.
 *
 * @spec openspec/specs/fe-shell-navigation/spec.md
 */

import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const state = vi.hoisted(() => ({ objectStore: {}, post: null, catalogue: null }))

vi.mock('../../src/store/store.js', () => ({
	objectStore: state.objectStore,
	navigationStore: { setSelected: () => {} },
}))

vi.mock('@nextcloud/axios', () => ({
	default: { post: (...args) => state.post(...args) },
}))

vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) =>
		app === 'stackiq' && key === 'catalogue' && state.catalogue !== null
			? state.catalogue
			: fallback,
}))

vi.mock('@nextcloud/router', () => ({
	generateUrl: (url) => `/index.php${url}`,
}))

const { default: CatalogPanels } =
	await import('../../src/components/CatalogPanels.vue')

const flush = () => new Promise((resolve) => setImmediate(resolve))

const register = {
	id: 27,
	slug: 'stackiq',
	title: 'Stackiq',
	schemas: [
		{ id: 43, slug: 'organization', title: 'Organization' },
		{ id: 58, slug: 'module', title: 'Module' },
		{ id: 61, slug: 'contract', title: 'Contract' },
	],
}

/**
 * Reset the store fake with the stackiq register in its settings.
 *
 * @param {object} overrides Fields to replace.
 * @return {void}
 */
function resetStore(overrides = {}) {
	for (const key of Object.keys(state.objectStore)) {
		delete state.objectStore[key]
	}
	Object.assign(state.objectStore, {
		settings: {
			availableRegisters: [
				{ id: 1, slug: 'other', schemas: [{ id: 2, slug: 'x' }] },
				register,
			],
		},
		isLoading: vi.fn(() => false),
		objectTypeRegistry: { organization: {}, module: {}, contract: {} },
		fetchSettings: vi.fn(async () => {}),
		fetchCollection: vi.fn(async () => {}),
		getCollection: () => null,
		getPagination: (slug) => (slug === 'contract' ? { total: 7 } : null),
		...overrides,
	})
}

/**
 * Mount and let the mount-time load settle.
 *
 * @return {Promise<object>} The wrapper.
 */
async function mountPanels() {
	const wrapper = mount(CatalogPanels, {
		global: { stubs: { NcLoadingIcon: true } },
	})
	await flush()
	return wrapper
}

/**
 * The count cell of every table row, keyed by its object type.
 *
 * @param {object} wrapper The mounted panels.
 * @return {object} Object type => count text.
 */
function shownCounts(wrapper) {
	const counts = {}
	for (const row of wrapper.findAll('tbody tr')) {
		const cells = row.findAll('td')
		counts[cells[0].text()] = cells[1].text()
	}
	return counts
}

describe('CatalogPanels batched counts', () => {
	beforeEach(() => {
		resetStore()
		vi.spyOn(console, 'warn').mockImplementation(() => {})
		vi.spyOn(console, 'info').mockImplementation(() => {})
	})

	afterEach(() => {
		vi.useRealTimers()
		vi.restoreAllMocks()
	})

	it('asks OpenRegister once for every schema of the stackiq register and reads no collection', async () => {
		state.post = vi.fn(async () => ({
			data: { results: [{ count: 5 }, { count: 3 }, { count: 12 }] },
		}))

		const wrapper = await mountPanels()

		expect(state.post).toHaveBeenCalledTimes(1)
		expect(state.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/counts',
			{
				counts: [
					{ register: 27, schema: 43 },
					{ register: 27, schema: 58 },
					{ register: 27, schema: 61 },
				],
			},
		)
		expect(state.objectStore.fetchCollection).not.toHaveBeenCalled()
		expect(shownCounts(wrapper)).toEqual({
			Organization: '5',
			Module: '3',
			Contract: '12',
		})
		expect(wrapper.vm.loading).toBe(false)
	})

	it('keeps the pagination total for a pair OpenRegister withholds', async () => {
		state.post = vi.fn(async () => ({
			data: { results: [{ count: 5 }, { count: null }, { count: null }] },
		}))

		const wrapper = await mountPanels()

		expect(shownCounts(wrapper)).toEqual({
			Organization: '5',
			Module: '0',
			Contract: '7',
		})
	})

	it('falls back to one read per registered type when the count request fails', async () => {
		state.post = vi.fn(async () => {
			throw new Error('404')
		})

		const wrapper = await mountPanels()

		expect(console.warn).toHaveBeenCalledWith(
			'Failed to load the object counts, reading each type instead:',
			expect.any(Error),
		)
		expect(state.objectStore.fetchCollection.mock.calls).toEqual([
			['organization', { _limit: 1 }],
			['module', { _limit: 1 }],
			['contract', { _limit: 1 }],
		])
		expect(wrapper.vm.loading).toBe(false)
	})

	it('sends nothing when the register or its schema ids are missing', async () => {
		state.post = vi.fn()
		resetStore({
			settings: {
				availableRegisters: [
					{ slug: 'stackiq', schemas: [{ slug: 'organization' }] },
				],
			},
		})

		await mountPanels()

		expect(state.post).not.toHaveBeenCalled()
		expect(state.objectStore.fetchCollection).toHaveBeenCalledTimes(3)
	})

	it('refreshes the counts with one request too', async () => {
		state.post = vi.fn(async () => ({
			data: { results: [{ count: 1 }, { count: 2 }, { count: 3 }] },
		}))
		const wrapper = await mountPanels()
		state.post.mockResolvedValueOnce({
			data: { results: [{ count: 9 }, { count: 2 }, { count: 3 }] },
		})
		vi.useFakeTimers()

		const done = wrapper.vm.refreshAllData()
		await vi.advanceTimersByTimeAsync(500)
		await done

		expect(state.objectStore.fetchSettings).toHaveBeenLastCalledWith(true)
		expect(state.post).toHaveBeenCalledTimes(2)
		expect(state.objectStore.fetchCollection).not.toHaveBeenCalled()
		expect(wrapper.vm.counts).toEqual({
			organization: 9,
			module: 2,
			contract: 3,
		})
		expect(wrapper.vm.loading).toBe(false)
	})
})

describe('CatalogPanels counts from the page-provided catalogue', () => {
	beforeEach(() => {
		resetStore({ settings: null, isLoading: vi.fn(() => false) })
		vi.spyOn(console, 'warn').mockImplementation(() => {})
		vi.spyOn(console, 'info').mockImplementation(() => {})
		state.catalogue = register
	})

	afterEach(() => {
		state.catalogue = null
		vi.restoreAllMocks()
	})

	it('counts on mount without reading the settings', async () => {
		state.post = vi.fn(async () => ({
			data: { results: [{ count: 5 }, { count: 3 }, { count: 12 }] },
		}))

		const wrapper = await mountPanels()

		expect(state.objectStore.fetchSettings).not.toHaveBeenCalled()
		expect(state.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/counts',
			{
				counts: [
					{ register: 27, schema: 43 },
					{ register: 27, schema: 58 },
					{ register: 27, schema: 61 },
				],
			},
		)
		expect(shownCounts(wrapper)).toEqual({
			Organization: '5',
			Module: '3',
			Contract: '12',
		})
		expect(wrapper.vm.loading).toBe(false)
	})

	it('reads the settings once for the per-type fallback when the count request fails', async () => {
		state.post = vi.fn(async () => {
			throw new Error('404')
		})

		await mountPanels()

		expect(state.objectStore.fetchSettings).toHaveBeenCalledTimes(1)
		expect(state.objectStore.fetchCollection).toHaveBeenCalledTimes(3)
	})

	it('prefers the loaded settings over the page-provided catalogue', async () => {
		resetStore({
			settings: {
				availableRegisters: [
					{
						...register,
						schemas: [
							{ id: 99, slug: 'organization', title: 'Organization' },
						],
					},
				],
			},
		})
		state.post = vi.fn(async () => ({ data: { results: [{ count: 1 }] } }))

		await mountPanels()

		expect(state.post).toHaveBeenCalledWith(
			'/index.php/apps/openregister/api/objects/counts',
			{
				counts: [{ register: 27, schema: 99 }],
			},
		)
	})

	it('ignores a provided catalogue without a schema list', async () => {
		state.catalogue = { id: 27 }
		state.post = vi.fn()

		await mountPanels()

		expect(state.objectStore.fetchSettings).toHaveBeenCalledTimes(1)
		expect(state.post).not.toHaveBeenCalled()
	})
})
