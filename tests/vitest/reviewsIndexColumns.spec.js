/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every column of the Reviews index is a property of the review schema, so no
 * column is empty because its name has no property behind it (catalog-ratings).
 *
 * @spec openspec/specs/catalog-ratings/spec.md#requirement-the-reviews-index-must-display-columns-that-exist-on-the-beoordeeling-schema
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'
import manifest from '../../src/manifest.json'

const root = path.resolve(__dirname, '../..')
const SCHEMA = 'software-review'

/**
 * The properties the register and its fragments declare on the review schema.
 *
 * @return {string[]} The property names.
 */
function reviewProperties() {
	const files = [
		'lib/Settings/softwarecatalogus_register.json',
		...fs
			.readdirSync(path.join(root, 'lib/Settings/register.d'))
			.filter((name) => name.endsWith('.json'))
			.map((name) => 'lib/Settings/register.d/' + name),
	]
	const names = new Set()
	for (const file of files) {
		const register = JSON.parse(fs.readFileSync(path.join(root, file), 'utf8'))
		const properties = register.components?.schemas?.[SCHEMA]?.properties ?? {}
		Object.keys(properties).forEach((name) => names.add(name))
	}

	return [...names]
}

describe('the Reviews index columns', () => {
	const page = manifest.pages.find((p) => p.id === 'Reviews')

	it('is declared over the review schema', () => {
		expect(page.type).toBe('index')
		expect(page.config.schema).toBe(SCHEMA)
	})

	it('names only properties the review schema declares', () => {
		const properties = reviewProperties()

		expect(page.config.columns.length).toBeGreaterThan(0)
		for (const column of page.config.columns) {
			expect(properties, `column ${column}`).toContain(column)
		}
	})

	it('keeps none of the columns that once had no property', () => {
		expect(page.config.columns).not.toContain('titel')
		expect(page.config.columns).not.toContain('score')
		expect(page.config.columns).not.toContain('datum')
	})
})
