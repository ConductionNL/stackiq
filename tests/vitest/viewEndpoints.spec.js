/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Views are read through the stackiq enrichment API only: no source file
 * calls OpenRegister's view object endpoint, and the view store asks the
 * stackiq endpoints for the list and for one view.
 *
 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-frontend-must-call-enrichment-api-for-views
 */

import * as fs from 'fs'
import * as path from 'path'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const get = vi.fn(async () => ({ data: { views: [], view: null } }))

vi.mock('@nextcloud/axios', () => ({ default: { get: (...args) => get(...args) } }))

const { useViewStore } = await import('../../src/store/modules/view.js')

const root = path.resolve(__dirname, '../..')

/**
 * Every .js and .vue file under a directory.
 *
 * @param {string} dir The directory.
 * @return {string[]} The files.
 */
function sources(dir) {
	return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
		const full = path.join(dir, entry.name)
		if (entry.isDirectory()) {
			return sources(full)
		}
		return /\.(js|vue)$/.test(entry.name) ? [full] : []
	})
}

describe('view endpoints', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		get.mockClear()
	})

	it('no source file reads a view from the OpenRegister object endpoint', () => {
		const offenders = sources(path.join(root, 'src'))
			.filter((file) =>
				/openregister\/api\/objects\/vng-gemma\/view/.test(
					fs.readFileSync(file, 'utf8'),
				),
			)
			.map((file) => path.relative(root, file))
		expect(offenders).toEqual([])
	})

	it('the list is read from the stackiq views endpoint', async () => {
		await useViewStore().fetchViews()
		expect(get.mock.calls[0][0]).toMatch(/\/apps\/stackiq\/api\/views$/)
	})

	it('one view is read from the stackiq views endpoint by its id', async () => {
		await useViewStore().fetchView('abc-1')
		expect(get.mock.calls[0][0]).toMatch(/\/apps\/stackiq\/api\/views\/abc-1$/)
		expect(get.mock.calls[0][0]).not.toMatch(/openregister/)
	})

	it('the filters ride along as query parameters, not in the path', async () => {
		const store = useViewStore()
		store.setIncludeGebruik(true)
		store.setIncludeDeelnamesGebruik(true)
		await store.fetchView('abc-1')
		expect(get.mock.calls[0][0]).not.toContain('?')
		expect(get.mock.calls[0][1].params).toEqual({
			include_gebruik: true,
			include_deelnames_gebruik: true,
		})
	})
})
