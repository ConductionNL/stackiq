/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The object form's select options, shared schemas, title check and editor content.
 *
 * @spec openspec/specs/fe-object-modals/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	editorContent,
	isUsableTitle,
	sharedSchemaIds,
	titleOption,
} from '../../src/modals/object/objectFormOptions.js'

describe('titleOption', () => {
	it('labels an item by its title', () => {
		expect(titleOption({ id: 3, title: 'Wonen', other: 1 })).toEqual({
			id: 3,
			label: 'Wonen',
		})
	})
})

describe('sharedSchemaIds', () => {
	it("keeps the register's schemas that the catalog lists, in register order", () => {
		const register = { schemas: [{ id: 1 }, { id: 2 }, { id: 3 }] }
		expect(sharedSchemaIds(register, { schemas: [3, 1, 9] })).toEqual([1, 3])
	})

	it('is empty when either side has no schemas', () => {
		expect(sharedSchemaIds({}, { schemas: [1] })).toEqual([])
		expect(sharedSchemaIds({ schemas: [{ id: 1 }] }, {})).toEqual([])
	})
})

describe('isUsableTitle', () => {
	it('accepts a real title', () => {
		expect(isUsableTitle('Zaaksysteem')).toBe(true)
		expect(isUsableTitle(' Newsletter ')).toBe(true)
	})

	it("rejects empty, blank, non-string and the placeholder 'new'", () => {
		expect(isUsableTitle('')).toBe(false)
		expect(isUsableTitle('   ')).toBe(false)
		expect(isUsableTitle(undefined)).toBe(false)
		expect(isUsableTitle(42)).toBe(false)
		expect(isUsableTitle(' New ')).toBe(false)
	})
})

describe('editorContent', () => {
	it('prefers markdown over HTML', () => {
		expect(
			editorContent({ getMarkdown: () => '# a', getHTML: () => '<h1>a</h1>' }),
		).toBe('# a')
	})

	it('falls back to HTML, then to a string, then to empty', () => {
		expect(editorContent({ getHTML: () => '<p>b</p>' })).toBe('<p>b</p>')
		expect(editorContent('plain')).toBe('plain')
		expect(editorContent(null)).toBe('')
		expect(editorContent({})).toBe('')
	})
})
