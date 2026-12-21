/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The publish/depublish request of the object modal and which properties it
 * lets a user edit.
 *
 * @spec openspec/specs/fe-object-modals/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import {
	editabilityWarning,
	isControlClick,
	isEditable,
	isImmutableByName,
	schemaLockFlags,
	themeIdList,
} from '../../src/modals/object/propertyEditing.js'
import {
	assertPublicationDone,
	publicationEndpoint,
	publicationInit,
} from '../../src/modals/object/publicationRequest.js'

vi.mock('@nextcloud/auth', () => ({ getRequestToken: () => 'token-1' }))

describe('publicationEndpoint', () => {
	it('posts an undated action to its verb and puts a dated one on the object', () => {
		expect(
			publicationEndpoint('/objects/a', {
				verb: 'publish',
				date: '2026-01-01',
			}),
		).toBe('/objects/a/publish')
		expect(publicationEndpoint('/objects/a', { verb: 'publish' })).toBe(
			'/objects/a/publish',
		)
		expect(
			publicationEndpoint('/objects/a', { verb: 'publish', modal: true }),
		).toBe('/objects/a/publish')
		expect(
			publicationEndpoint('/objects/a', {
				verb: 'publish',
				modal: true,
				date: '2026-01-01',
			}),
		).toBe('/objects/a')
	})
})

describe('publicationInit', () => {
	it('posts an immediate action without a body', () => {
		expect(publicationInit({ name: 'x' }, { verb: 'publish' })).toEqual({
			method: 'POST',
			headers: { requesttoken: 'token-1' },
			body: undefined,
		})
	})

	it("puts a dated action's date on the object's @self field", () => {
		const init = publicationInit(
			{ name: 'x', '@self': { id: 'a' } },
			{
				verb: 'depublish',
				modal: true,
				field: 'depublished',
				date: new Date('2026-02-01T10:00:00Z'),
			},
		)
		expect(init.method).toBe('PUT')
		expect(init.headers).toEqual({
			'Content-Type': 'application/json',
			requesttoken: 'token-1',
		})
		expect(JSON.parse(init.body)).toEqual({
			name: 'x',
			'@self': { id: 'a', depublished: '2026-02-01T10:00:00.000Z' },
		})
	})

	it('keeps a date given as text and sends an empty body for a modal without date', () => {
		const dated = publicationInit(
			{},
			{ modal: true, field: 'published', date: '2026-03-01' },
		)
		expect(JSON.parse(dated.body)).toEqual({
			'@self': { published: '2026-03-01' },
		})
		expect(publicationInit({ name: 'x' }, { modal: true }).body).toBe('{}')
	})
})

describe('assertPublicationDone', () => {
	it('passes an ok response', async () => {
		await expect(
			assertPublicationDone({ ok: true }, 'publish'),
		).resolves.toBeUndefined()
	})

	it('throws the status and server text, per verb', async () => {
		const response = {
			ok: false,
			status: 403,
			statusText: 'Forbidden',
			text: async () => 'no rights',
		}
		await expect(assertPublicationDone(response, 'publish')).rejects.toThrow(
			'Failed to publish object: 403 Forbidden - no rights',
		)
		await expect(assertPublicationDone(response, 'depublish')).rejects.toThrow(
			'Failed to depublish object: 403 Forbidden - no rights',
		)
	})
})

describe('isEditable and editabilityWarning', () => {
	it('lets an unknown or plain property be edited', () => {
		expect(isEditable(undefined, 'x')).toBe(true)
		expect(isEditable({ type: 'string' }, 'x')).toBe(true)
		expect(editabilityWarning({ type: 'string' }, 'x')).toBeNull()
		expect(editabilityWarning(undefined, 'x')).toBeNull()
	})

	it('locks a constant property and says what it must be', () => {
		expect(isEditable({ const: 'v1' }, 'v1')).toBe(false)
		expect(editabilityWarning({ const: 'v1' }, 'v1')).toContain(
			"must always be 'v1'",
		)
	})

	it('locks an immutable property only once it has a value', () => {
		expect(isEditable({ immutable: true }, 'abc')).toBe(false)
		expect(editabilityWarning({ immutable: true }, 'abc')).toContain(
			"Current value: 'abc'",
		)
		for (const empty of [null, undefined, '']) {
			expect(isEditable({ immutable: true }, empty)).toBe(true)
			expect(editabilityWarning({ immutable: true }, empty)).toBeNull()
		}
		expect(isEditable({ immutable: true }, 0)).toBe(false)
	})
})

describe('isImmutableByName', () => {
	it('recognises immutable, readonly and constant in any case', () => {
		expect(isImmutableByName('ImmutableId')).toBe(true)
		expect(isImmutableByName('isReadOnly')).toBe(true)
		expect(isImmutableByName('CONSTANT_KEY')).toBe(true)
		expect(isImmutableByName('name')).toBe(false)
	})
})

describe('schemaLockFlags', () => {
	it('reads const, readOnly and immutable', () => {
		expect(schemaLockFlags({ const: null })).toEqual({
			isConstant: true,
			isImmutable: false,
		})
		expect(schemaLockFlags({ readOnly: true })).toEqual({
			isConstant: false,
			isImmutable: true,
		})
		expect(schemaLockFlags({ immutable: true })).toEqual({
			isConstant: false,
			isImmutable: true,
		})
		expect(schemaLockFlags({ readOnly: 'yes' })).toEqual({
			isConstant: false,
			isImmutable: false,
		})
	})
})

describe('isControlClick', () => {
	const event = (tagName, inContainer = false) => ({
		target: {
			tagName,
			closest: (selector) =>
				inContainer && selector === '.value-input-container' ? {} : null,
		},
	})

	it('is a click on an input, a button or inside the value input', () => {
		expect(Boolean(isControlClick(event('INPUT')))).toBe(true)
		expect(Boolean(isControlClick(event('BUTTON')))).toBe(true)
		expect(Boolean(isControlClick(event('SPAN', true)))).toBe(true)
		expect(Boolean(isControlClick(event('TD')))).toBe(false)
	})
})

describe('themeIdList', () => {
	it('reads theme objects as their id and keeps plain ids', () => {
		expect(themeIdList([{ id: 1 }, 2, { id: 3, title: 'x' }])).toEqual([1, 2, 3])
	})
})
