/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A contract is created from the Contracten page as an OpenRegister object
 * of the catalogContract schema, and cannot be stored without its number,
 * type, start date and the usage it belongs to (contract-administration,
 * "Create a contract linked to an application's gebruik"). The create form
 * itself is the library index page's, driven by this configuration.
 *
 * @spec openspec/specs/contract-administration/spec.md
 */

import { describe, expect, it } from 'vitest'
import register from '../../lib/Settings/softwarecatalogus_register.json'
import manifest from '../../src/manifest.json'

const schemas = register.components.schemas
const page = manifest.pages.find((p) => p.id === 'Contracten')

describe('creating a contract from the Contracten page', () => {
	it('is an index over catalogContract in the voorzieningen register that offers Add', () => {
		expect(page.type).toBe('index')
		expect(page.config.register).toBe('@resolve:voorzieningen_register')
		expect(page.config.schema).toBe('catalogContract')
		expect(page.config.showAdd).not.toBe(false)
		expect(page.config.allowCreate).not.toBe(false)
	})

	it('requires the number, type, start date and usage', () => {
		expect(schemas.catalogContract.required).toEqual(
			expect.arrayContaining([
				'contractNumber',
				'contractType',
				'startDate',
				'usage',
			]),
		)
	})

	it('links the contract to a usage and, optionally, a service', () => {
		const { usage, service } = schemas.catalogContract.properties

		expect(usage.$ref).toBe('#/components/schemas/usage')
		expect(usage.objectConfiguration).toEqual({ handling: 'related-object' })
		expect(schemas.usage).toBeDefined()
		expect(service.$ref).toBe('#/components/schemas/catalogService')
	})

	it('lists a new contract with its number, type, dates, cost and status', () => {
		const keys = page.config.columns.map((column) =>
			typeof column === 'string' ? column : column.key,
		)
		expect(keys).toEqual(
			expect.arrayContaining([
				'contractNumber',
				'contractType',
				'startDate',
				'endDate',
				'cost',
				'status',
			]),
		)
	})
})
