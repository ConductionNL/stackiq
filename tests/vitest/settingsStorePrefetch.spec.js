/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * loadSettings sends the settings page's focused reads beside the basic
 * settings, not a round trip after them, and each read goes out once.
 *
 * @spec openspec/specs/fe-stores/spec.md
 */

import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useSettingsStore } from '../../src/store/modules/settings.js'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))

const FOCUSED = [
	'/index.php/apps/stackiq/api/settings/version',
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

describe('settings store: the focused reads go out beside the basic settings', () => {
	let calls
	let releaseSettings

	beforeEach(() => {
		setActivePinia(createPinia())
		calls = []
		globalThis.fetch = vi.fn((url) => {
			calls.push(url)
			if (url === '/index.php/apps/stackiq/api/settings') {
				return new Promise((resolve) => {
					releaseSettings = (body) => resolve(ok(body))
				})
			}
			return Promise.resolve(ok({ success: true }))
		})
	})

	afterEach(() => {
		delete globalThis.fetch
	})

	it('starts every focused read before /api/settings answers', async () => {
		const store = useSettingsStore()
		const done = store.loadSettings()
		await settle()
		expect(calls[0]).toBe('/index.php/apps/stackiq/api/settings')
		expect(calls.slice(1).sort()).toEqual([...FOCUSED].sort())

		releaseSettings({ success: true })
		await done
		await settle()
		// The loaders took the reads already on their way: nothing went out twice.
		expect(calls).toHaveLength(1 + FOCUSED.length)
	})

	it('hands a kept read out once: a later load asks the server again', async () => {
		const store = useSettingsStore()
		const done = store.loadSettings()
		releaseSettings({ success: true })
		await done
		await settle()
		await store.loadVersionInfo()
		expect(calls.filter((url) => url === '/index.php/apps/stackiq/api/settings/version')).toHaveLength(2)
	})

	it('drops the kept reads when /api/settings refuses, so a later load is fresh', async () => {
		const store = useSettingsStore()
		const done = store.loadSettings()
		releaseSettings({ success: false, error: 'no' })
		await done
		await settle()
		await store.loadVersionInfo()
		expect(calls.filter((url) => url === '/index.php/apps/stackiq/api/settings/version')).toHaveLength(2)
	})
})
