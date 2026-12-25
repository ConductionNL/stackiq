/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The settings page's reads go out in one wave: loadSettings sends the
 * focused reads beside the basic settings, not a round trip after them, and
 * a read the page's sections both make (loadOpenRegisterEssentials) goes out
 * once and is shared, as a copy, while on its way and for a second after.
 * A write forgets them.
 *
 * @spec openspec/specs/fe-stores/spec.md
 */

import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
	forgetSharedReads,
	useSettingsStore,
} from '../../src/store/modules/settings.js'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))

const SETTINGS = '/index.php/apps/stackiq/api/settings'
const VERSION = '/index.php/apps/stackiq/api/settings/version'
const FOCUSED = [
	VERSION,
	'/index.php/apps/stackiq/api/archimate/status',
	'/index.php/apps/stackiq/api/objects/counts',
	'/index.php/apps/stackiq/api/email/config',
	'/index.php/apps/stackiq/api/user-groups/config',
	'/index.php/apps/stackiq/api/amef/config',
	'/index.php/apps/stackiq/api/voorzieningen/config',
	'/index.php/apps/stackiq/api/settings/general/config',
	'/index.php/apps/stackiq/api/settings/sync/config',
]

/**
 * @param {object} body The JSON body.
 * @return {object} A fetch response.
 */
function ok(body) {
	return { ok: true, status: 200, statusText: 'OK', json: async () => body }
}

/** Let every pending promise settle. */
async function settle() {
	for (let i = 0; i < 20; i++) {
		await Promise.resolve()
	}
}

/**
 * @param {string[]} calls The URLs fetched.
 * @param {string} url One URL.
 * @return {number} How often it was fetched.
 */
function count(calls, url) {
	return calls.filter((call) => call === url).length
}

describe('settings store: the settings page reads in one wave', () => {
	let calls
	let settingsAnswer
	let releaseSettings
	let now

	beforeEach(() => {
		setActivePinia(createPinia())
		forgetSharedReads()
		calls = []
		settingsAnswer = { success: true, availableRegisters: [{ id: 1 }] }
		releaseSettings = null
		now = 1_000_000
		vi.spyOn(Date, 'now').mockImplementation(() => now)
		globalThis.fetch = vi.fn((url) => {
			calls.push(url)
			if (url === SETTINGS) {
				return new Promise((resolve) => {
					releaseSettings = () => resolve(ok(settingsAnswer))
				})
			}
			return Promise.resolve(ok({ success: true, config: { register: 7 } }))
		})
	})

	afterEach(() => {
		vi.restoreAllMocks()
		delete globalThis.fetch
		forgetSharedReads()
	})

	it('starts every focused read before /api/settings answers, and each goes out once', async () => {
		const store = useSettingsStore()
		const done = store.loadSettings()
		await settle()
		expect(calls[0]).toBe(SETTINGS)
		expect(calls.slice(1).sort()).toEqual([...FOCUSED].sort())

		releaseSettings()
		await done
		await settle()
		expect(calls).toHaveLength(1 + FOCUSED.length)
	})

	it('shares the settings read and the two config reads with loadOpenRegisterEssentials', async () => {
		const store = useSettingsStore()
		const page = store.loadSettings()
		const section = store.loadOpenRegisterEssentials()
		await settle()
		releaseSettings()
		await Promise.all([page, section])
		await settle()
		expect(count(calls, SETTINGS)).toBe(1)
		expect(count(calls, '/index.php/apps/stackiq/api/amef/config')).toBe(1)
		expect(
			count(calls, '/index.php/apps/stackiq/api/voorzieningen/config'),
		).toBe(1)
		expect(store.settings.availableRegisters).toEqual([{ id: 1 }])
	})

	it('hands each reader its own copy of a shared answer', async () => {
		const store = useSettingsStore()
		const page = store.loadSettings()
		await settle()
		releaseSettings()
		await page
		await settle()
		store.settings.availableRegisters.push({ id: 2 })
		await store.loadOpenRegisterEssentials()
		expect(store.settings.availableRegisters).toEqual([{ id: 1 }])
	})

	it('asks the server again once the share window has passed', async () => {
		const store = useSettingsStore()
		const page = store.loadSettings()
		await settle()
		releaseSettings()
		await page
		await settle()
		now += 1000
		await store.loadVersionInfo()
		expect(count(calls, VERSION)).toBe(2)
	})

	it('forgets the shared reads on a write', async () => {
		const store = useSettingsStore()
		const page = store.loadSettings()
		await settle()
		releaseSettings()
		await page
		await settle()
		globalThis.OC = { requestToken: 'token' }
		await store.clearImportStatus()
		await store.loadVersionInfo()
		expect(count(calls, VERSION)).toBe(2)
		delete globalThis.OC
	})

	it('forgets the shared reads when /api/settings refuses', async () => {
		settingsAnswer = { success: false, error: 'no' }
		const store = useSettingsStore()
		const page = store.loadSettings()
		await settle()
		releaseSettings()
		await page
		await settle()
		await store.loadVersionInfo()
		expect(count(calls, VERSION)).toBe(2)
	})
})
