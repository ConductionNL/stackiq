/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The Contracten index shows real data: every configured column is a property
 * of the catalogContract schema (the register plus its register.d fragments),
 * and every quick filter status is a member of that property's enum.
 * A column named after a field that does not exist renders permanently empty
 * and raises no error anywhere.
 *
 * The last case is a positive control: the checker is handed a column that is
 * not in the schema and must report it.
 *
 * @spec openspec/specs/contract-administration/spec.md#scenario-index-columns-render-real-data
 */

import { readdirSync, readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/softwarecatalogus_register.json'
import manifest from '../../src/manifest.json'

const FRAGMENTS = new URL('../../lib/Settings/register.d/', import.meta.url)

/**
 * The properties of catalogContract once every register.d fragment is applied.
 *
 * @return {object} Property name to property definition.
 */
function contractProperties() {
	const properties = {
		...register.components.schemas.catalogContract.properties,
	}
	for (const name of readdirSync(FRAGMENTS)) {
		if (!name.endsWith('.json')) continue
		const fragment = JSON.parse(readFileSync(new URL(name, FRAGMENTS), 'utf8'))
		Object.assign(
			properties,
			fragment?.components?.schemas?.catalogContract?.properties ?? {},
		)
	}
	return properties
}

/**
 * The columns that are not a property of the schema.
 *
 * A column is a property name, or an object whose `key` is one (a column with
 * a label or a formatter, such as the cost per year).
 *
 * @param {Array<string|{key: string}>} columns The configured columns.
 * @param {object} properties The schema's properties.
 * @return {Array<string|{key: string}>} The columns with no property behind them.
 */
function missingColumns(columns, properties) {
	return columns.filter(
		(column) =>
			!((typeof column === 'string' ? column : column.key) in properties),
	)
}

const page = manifest.pages.find((p) => p.id === 'Contracten')

describe('the Contracten index columns', () => {
	it('is the catalogContract index', () => {
		expect(page.type).toBe('index')
		expect(page.config.schema).toBe('catalogContract')
	})

	it('shows only fields the contract schema has', () => {
		expect(page.config.columns.length).toBeGreaterThan(0)
		expect(missingColumns(page.config.columns, contractProperties())).toEqual([])
	})

	it('filters on statuses the contract schema allows', () => {
		const allowed = contractProperties().status.enum
		const filtered = page.config.quickFilters
			.map((quick) => quick.filter.status)
			.filter(Boolean)
		expect(filtered.length).toBeGreaterThan(0)
		for (const status of filtered) {
			expect(allowed).toContain(status)
		}
	})

	it('reports a column that the schema does not have', () => {
		expect(
			missingColumns(
				['contractNumber', 'contractNummer'],
				contractProperties(),
			),
		).toEqual(['contractNummer'])
	})
})
