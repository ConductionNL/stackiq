/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The store layer's shape after the createObjectStore migration: the object
 * store is built by the library, the stackiq plugin reuses the library's
 * helpers, and the non-CRUD stores stay vanilla Pinia stores.
 *
 * @spec openspec/specs/softwarecatalog-store-migration/spec.md
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'

const STORE = path.resolve(__dirname, '../../src/store')

/**
 * The source of one store file without comments.
 *
 * @param {string} file Path below src/store.
 * @return {string} The code.
 */
function code(file) {
	return fs
		.readFileSync(path.join(STORE, file), 'utf8')
		.replace(/\/\*[\s\S]*?\*\//g, '')
		.replace(/^\s*\/\/.*$/gm, '')
}

describe('softwarecatalog store migration', () => {
	it('builds the object store with createObjectStore under the id "object", stackiq plugin included', () => {
		const source = code('modules/object.js')
		expect(source).toMatch(
			/export const useObjectStore = createObjectStore\('object', \{\s*plugins: \[/,
		)
		expect(source).toMatch(/stackiqPlugin\(\),?\s*\]/)
		expect(source).not.toMatch(/defineStore\(/)
	})

	it('imports buildHeaders and buildQueryString from the library and exports a factory', async () => {
		const source = code('plugins/stackiqPlugin.js')
		expect(source).toMatch(
			/import \{ buildHeaders, buildQueryString \} from '@conduction\/nextcloud-vue'/,
		)
		expect(source).not.toMatch(
			/function buildHeaders\(|function buildQueryString\(/,
		)
		expect(source).not.toMatch(
			/const buildHeaders\s*=|const buildQueryString\s*=/,
		)
		expect(source).toMatch(/export function stackiqPlugin\(\)/)
	})

	it.each(['navigation', 'settings', 'catalog', 'organisatie'])(
		'keeps the %s store a vanilla defineStore without an OpenRegister CRUD surface',
		(name) => {
			const source = code('modules/' + name + '.js')
			expect(source).toMatch(/defineStore\(/)
			expect(source).not.toMatch(/createObjectStore/)
			const state = source.match(/state:\s*\(\)\s*=>\s*\(\{([\s\S]*?)\n\t\}\)/)
			expect(state).not.toBeNull()
			expect(state[1]).not.toMatch(/^\s*(register|schema|objectId)\s*:/m)
		},
	)
})
