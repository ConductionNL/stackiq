/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every string of the organisation merge confirmation and of the ArchiMate
 * import/export settings section is wrapped and has a Dutch catalogue entry
 * that differs from the English key.
 *
 * @spec openspec/specs/fe-object-modals/spec.md#scenario-a-dutch-locale-user-opens-the-organisation-merge-confirmation
 */

import * as fs from 'fs'
import { describe, expect, it } from 'vitest'
import en from '../../l10n/en.json'
import nl from '../../l10n/nl.json'

/**
 * The first arguments of every `t('stackiq', '…')` call in a file.
 *
 * @param {string} path The file, relative to the repository root.
 * @return {string[]} The English keys, unescaped.
 */
function keysIn(path) {
	const text = fs.readFileSync(new URL('../../' + path, import.meta.url), 'utf8')
	const keys = []
	for (const match of text.matchAll(/\bt\(\s*'stackiq',\s*'((?:[^'\\]|\\.)*)'/g)) {
		keys.push(match[1].replace(/\\'/g, "'"))
	}
	return [...new Set(keys)]
}

/**
 * Strings that are the same word in Dutch (names, the register's own Dutch terms, and "in"), so a Dutch value equal to the key is right.
 */
const SAME_IN_DUTCH = new Set([
	'ArchiMate',
	'XML',
	'JSON',
	'GEMMA',
	'OK',
	'Status',
	'Type',
	'Modules',
	'Deelnames',
	'Gebruik',
	'Schema',
	'in {sections}',
])

const FILES = {
	'organisation merge confirmation':
		'src/modals/object/MergeOrganisationConfirmDialog.vue',
	'ArchiMate import/export settings':
		'src/views/settings/sections/ArchiMateImportExport.vue',
}

describe.each(Object.entries(FILES))('%s', (name, path) => {
	const keys = keysIn(path)

	it('wraps its strings', () => {
		expect(keys.length).toBeGreaterThan(5)
	})

	it('has an English entry and a Dutch entry for every string', () => {
		const missing = keys.filter(
			(key) => !en.translations[key] || !nl.translations[key],
		)
		expect(missing).toEqual([])
	})

	it('shows no residual English: no Dutch value equals its English key', () => {
		const residual = keys.filter(
			(key) => nl.translations[key] === key && !SAME_IN_DUTCH.has(key),
		)
		expect(residual).toEqual([])
	})
})
