/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The facet panel's translation keys are English, and Dutch is the `nl`
 * value: every t('stackiq', …) key the faceted catalogue index and its
 * Save-as-view modal use is present in l10n/nl.js with a Dutch value that
 * differs from the key, and none of the keys is itself a Dutch value of the
 * catalogue (a Dutch string used as key).
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md
 */

import fs from 'fs'
import path from 'path'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, '..', '..')
const PANEL_FILES = [
	'src/views/FacetedCatalogIndexView.vue',
	'src/modals/SaveFacetViewModal.vue',
]

/**
 * The translations l10n/<lang>.js registers.
 *
 * @param {string} lang The language.
 * @return {Record<string, string|string[]>} Key to value.
 */
function catalogue(lang) {
	let registered = null
	const OC = {
		L10N: {
			register: (app, translations) => {
				registered = translations
			},
		},
	}
	const source = fs.readFileSync(path.join(ROOT, 'l10n', `${lang}.js`), 'utf8')
	new Function('OC', source)(OC)
	return registered ?? {}
}

/**
 * The literal t('stackiq', '…') keys of a source file.
 *
 * @param {string} source The file contents.
 * @return {string[]} The keys.
 */
export function panelKeys(source) {
	const keys = []
	for (const match of source.matchAll(
		/\bt\(\s*'stackiq',\s*'((?:[^'\\]|\\.)*)'/g,
	)) {
		keys.push(match[1].replace(/\\'/g, "'"))
	}
	return keys
}

describe('gemma-faceted-search: the facet panel translation keys', () => {
	const nl = catalogue('nl')
	const dutchValues = new Set(
		Object.values(nl).flatMap((v) => (Array.isArray(v) ? v : [v])),
	)
	const keys = [
		...new Set(
			PANEL_FILES.flatMap((file) =>
				panelKeys(fs.readFileSync(path.join(ROOT, file), 'utf8')),
			),
		),
	]

	it('finds the panel keys, including the dimension labels and Save as view', () => {
		expect(keys).toEqual(
			expect.arrayContaining([
				'Reference component',
				'Standard',
				'Application service',
				'Domain',
			]),
		)
		expect(keys.length).toBeGreaterThan(10)
	})

	it('gives every panel key a Dutch nl value that differs from the key', () => {
		const problems = keys.filter(
			(key) => typeof nl[key] !== 'string' || nl[key] === key,
		)
		expect(problems).toEqual([])
	})

	it('renders the dimension labels and the Save as view action in Dutch for an nl user', () => {
		expect({
			'Reference component': nl['Reference component'],
			Standard: nl.Standard,
			'Application service': nl['Application service'],
			Domain: nl.Domain,
			'Save as view': nl['Save as view'],
		}).toEqual({
			'Reference component': 'Referentiecomponent',
			Standard: 'Standaard',
			'Application service': 'Applicatieservice',
			Domain: 'Domein',
			'Save as view': 'Opslaan als weergave',
		})
		// Each of them is a key the panel really uses, so the Dutch value is what an nl user sees.
		expect(keys).toEqual(
			expect.arrayContaining([
				'Reference component',
				'Standard',
				'Application service',
				'Domain',
				'Save as view',
			]),
		)
	})

	it('uses no Dutch string as a key', () => {
		const dutchKeys = keys.filter(
			(key) => dutchValues.has(key) && nl[key] !== key,
		)
		expect(dutchKeys).toEqual([])
	})

	it('reads a Dutch key as a problem', () => {
		const dutch = nl['Reference component']
		expect(typeof dutch).toBe('string')
		expect(dutchValues.has(dutch)).toBe(true)
		expect(
			panelKeys(`t('stackiq', '${dutch}')`).filter((key) =>
				dutchValues.has(key),
			),
		).toEqual([dutch])
	})
})
