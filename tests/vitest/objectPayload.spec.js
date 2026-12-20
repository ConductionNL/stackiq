/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The payload the object modal saves: the shown object with the user's edits,
 * schema defaults for missing properties, and only real property keys.
 *
 * @spec openspec/specs/fe-object-modals/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	cleanedFormData,
	objectPayload,
	referencedSchemaProperties,
	schemaPropertiesById,
	withSchemaDefaults,
} from '../../src/modals/object/objectPayload.js'

const schemas = [
	{ id: 1, properties: { name: { type: 'string' } } },
	{ id: 2, uuid: 'u-2', properties: { count: { type: 'integer' } } },
	{ id: 3 },
]

describe('schemaPropertiesById', () => {
	it("gives a schema's properties, else none", () => {
		expect(schemaPropertiesById(schemas, 1)).toEqual({
			name: { type: 'string' },
		})
		expect(schemaPropertiesById(schemas, 3)).toEqual({})
		expect(schemaPropertiesById(schemas, 9)).toEqual({})
	})
})

describe('referencedSchemaProperties', () => {
	it('follows a reference by id, by object id or uuid', () => {
		expect(referencedSchemaProperties(schemas, 2)).toEqual({
			count: { type: 'integer' },
		})
		expect(referencedSchemaProperties(schemas, { id: 2 })).toEqual({
			count: { type: 'integer' },
		})
		expect(
			referencedSchemaProperties([{ id: 'u-2', properties: { a: {} } }], {
				uuid: 'u-2',
			}),
		).toEqual({
			a: {},
		})
	})

	it('gives none for an empty reference', () => {
		expect(referencedSchemaProperties(schemas, undefined)).toEqual({})
		expect(referencedSchemaProperties(schemas, {})).toEqual({})
		expect(referencedSchemaProperties(schemas, '')).toEqual({})
	})
})

describe('withSchemaDefaults', () => {
	it("fills each missing property with its type's default and keeps set ones", () => {
		const data = { name: 'kept', flag: undefined }
		const result = withSchemaDefaults(data, {
			name: { type: 'string' },
			flag: { type: 'boolean' },
			code: { type: 'string', const: 'C1' },
			count: { type: 'number' },
			tags: { type: 'array' },
			other: { type: 'whatever' },
		})

		expect(result).toBe(data)
		expect(result).toEqual({
			name: 'kept',
			flag: undefined,
			code: 'C1',
			count: 0,
			tags: [],
			other: '',
		})
	})
})

describe('cleanedFormData', () => {
	it('keeps property keys and drops numeric, underscore and dollar keys', () => {
		expect(
			cleanedFormData({
				name: 'x',
				0: 'a',
				12: 'b',
				_meta: 1,
				$ref: 2,
				a1: 3,
			}),
		).toEqual({
			name: 'x',
			a1: 3,
		})
	})

	it('gives nothing for an array or no data', () => {
		expect(cleanedFormData(['a'])).toEqual({})
		expect(cleanedFormData(null)).toEqual({})
	})
})

describe('objectPayload', () => {
	const schemaProperties = {
		name: { type: 'string' },
		code: { type: 'string', const: 'C1' },
		count: { type: 'integer' },
		note: { type: 'string' },
	}

	it('applies edits over the shown object, without its id', () => {
		const payload = objectPayload(
			{
				current: {
					id: 'o-1',
					name: 'old',
					count: 2,
					note: 'n',
					extra: true,
				},
				edits: { name: 'new' },
			},
			schemaProperties,
		)

		expect(payload).toEqual({
			name: 'new',
			count: 2,
			note: 'n',
			extra: true,
			code: 'C1',
		})
	})

	it('gives a missing string its const or null and any other missing type null', () => {
		const payload = objectPayload({ current: {}, edits: {} }, schemaProperties)

		expect(payload).toEqual({ name: null, code: 'C1', count: null, note: null })
	})

	it('removes a property whose edit is undefined', () => {
		const payload = objectPayload(
			{ current: { note: 'n' }, edits: { note: undefined } },
			schemaProperties,
		)

		expect(payload).not.toHaveProperty('note')
	})

	it('adds edits outside the schema unless their key is numeric or their value undefined', () => {
		const payload = objectPayload(
			{ current: {}, edits: { label: 'l', 3: 'x', gone: undefined } },
			{},
		)

		expect(payload).toEqual({ label: 'l' })
		expect(Object.keys(payload)).toEqual(['label'])
	})

	it('does not change the shown object', () => {
		const current = { id: 'o-1', name: 'old' }
		objectPayload({ current, edits: { name: 'new' } }, schemaProperties)
		expect(current).toEqual({ id: 'o-1', name: 'old' })
	})
})
