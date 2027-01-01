/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The settings store's basic load, which the app shell runs on every page:
 * it reads /api/settings only (none of the focused admin configuration
 * endpoints loadSettings() starts), writes the admin flag, the registers and
 * the configuration state, and records an error instead of throwing when the
 * answer is refused or the request fails.
 *
 * @spec openspec/specs/fe-stores/spec.md
 */

import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useSettingsStore } from '../../src/store/modules/settings.js'

vi.mock('@nextcloud/dialogs', () => ({
	showError: () => {},
	showSuccess: () => {},
}))

/**
 * Stub fetch with one answer for every request.
 *
 * @param {object|string} answer The JSON body, or 'reject' for a network failure.
 * @param {boolean} [ok] Whether the response is ok.
 * @return {object} The fetch spy.
 */
function stubFetch(answer, ok = true) {
	const spy = vi.fn(async () => {
		if (answer === 'reject') {
			throw new Error('network down')
		}
		return {
			ok,
			status: ok ? 200 : 500,
			statusText: ok ? 'OK' : 'Server Error',
			json: async () => answer,
		}
	})
	vi.stubGlobal('fetch', spy)
	return spy
}

describe('settings store basic load', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
	})

	afterEach(() => {
		vi.unstubAllGlobals()
	})

	// @spec openspec/specs/fe-stores/spec.md#scenario-load-configuration
	it('reads only /api/settings and writes the admin flag and registers', async () => {
		const spy = stubFetch({
			success: true,
			isAdmin: true,
			openRegisters: true,
			availableRegisters: [{ id: 1, slug: 'stackiq' }],
			catalogLocation: 'https://catalog.example',
		})
		const store = useSettingsStore()

		await store.loadBasicSettings()

		expect(spy).toHaveBeenCalledTimes(1)
		expect(spy.mock.calls[0][0]).toBe('/index.php/apps/stackiq/api/settings')
		expect(store.getIsAdmin).toBe(true)
		expect(store.openRegisters).toBe(true)
		expect(store.settings.availableRegisters).toEqual([
			{ id: 1, slug: 'stackiq' },
		])
		expect(store.loadingMainSettings).toBe(false)
	})

	it('records a refused answer as an error and leaves the admin flag off', async () => {
		stubFetch({ success: false, error: 'not allowed' })
		const store = useSettingsStore()

		await store.loadBasicSettings()

		expect(store.getIsAdmin).toBe(false)
		expect(store.error).toBe('not allowed')
		expect(store.loadingMainSettings).toBe(false)
	})

	it('records a failed request as an error without throwing', async () => {
		stubFetch('reject')
		const store = useSettingsStore()

		await expect(store.loadBasicSettings()).resolves.toBeUndefined()

		expect(store.error).toBe('Failed to load settings: network down')
		expect(store.loadingMainSettings).toBe(false)
	})
})
