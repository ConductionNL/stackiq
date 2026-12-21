/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The object form's data, endpoints and save request.
 *
 * @spec openspec/specs/fe-object-modals/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import {
	assertSaved,
	createEndpoint,
	editableProperties,
	formDataOf,
	jsonRequest,
	themeIds,
	updateEndpoint,
} from '../../src/modals/object/objectFormData.js'

vi.mock('@nextcloud/auth', () => ({ getRequestToken: () => 'token-1' }))

describe('editableProperties', () => {
	it('drops @self and id and deep-copies the rest', () => {
		const object = {
			id: 'a',
			'@self': { id: 'a' },
			name: 'x',
			tags: ['t'],
			meta: { n: 1 },
		}

		const properties = editableProperties(object)

		expect(properties).toEqual({ name: 'x', tags: ['t'], meta: { n: 1 } })
		expect(properties.tags).not.toBe(object.tags)
		expect(properties.meta).not.toBe(object.meta)
	})

	it('keeps a value that cannot be copied as JSON', () => {
		const loop = {}
		loop.self = loop
		expect(editableProperties({ loop }).loop).toBe(loop)
	})
})

describe('formDataOf', () => {
	it('gives a deep copy of the properties', () => {
		const properties = { a: { b: 1 } }
		const data = formDataOf(properties)
		expect(data).toEqual(properties)
		expect(data.a).not.toBe(properties.a)
	})

	it('gives a shallow copy when the properties are no plain JSON object', () => {
		const loop = { name: 'x' }
		loop.self = loop
		const data = formDataOf(loop)
		expect(data).not.toBe(loop)
		expect(data.self).toBe(loop)

		expect(formDataOf(['a', 'b'])).toEqual({ 0: 'a', 1: 'b' })
	})
})

describe('themeIds', () => {
	it('reads theme objects as their id and keeps plain ids', () => {
		expect(themeIds([{ id: 4 }, 5])).toEqual([4, 5])
	})
})

describe('endpoints', () => {
	it("are OpenRegister's objects API per register and schema, and per object", () => {
		expect(createEndpoint(1, 2)).toBe(
			'/index.php/apps/openregister/api/objects/1/2',
		)
		expect(updateEndpoint({ registerId: 1, schemaId: 2 }, 'o-1')).toBe(
			'/index.php/apps/openregister/api/objects/1/2/o-1',
		)
	})
})

describe('jsonRequest', () => {
	it('sends the object as JSON with the request token', () => {
		expect(jsonRequest('PUT', { name: 'x' })).toEqual({
			method: 'PUT',
			headers: { 'Content-Type': 'application/json', requesttoken: 'token-1' },
			body: '{"name":"x"}',
		})
	})
})

describe('assertSaved', () => {
	it('passes an ok response', async () => {
		await expect(assertSaved({ ok: true }, true)).resolves.toBeUndefined()
	})

	it('throws the status and server text for a create or an update', async () => {
		const response = {
			ok: false,
			status: 422,
			statusText: 'Unprocessable',
			text: async () => 'bad',
		}
		await expect(assertSaved(response, true)).rejects.toThrow(
			'Failed to create publication: 422 Unprocessable - bad',
		)
		await expect(assertSaved(response, false)).rejects.toThrow(
			'Failed to update publication: 422 Unprocessable - bad',
		)
	})
})
