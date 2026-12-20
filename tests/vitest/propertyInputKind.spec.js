/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Which input, component and picker the object form uses per schema property.
 *
 * @spec openspec/specs/fe-object-modals/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	inputComponentOf,
	inputTypeOf,
	pickerTypeOf,
} from '../../src/modals/object/propertyInputKind.js'

describe('inputTypeOf', () => {
	it.each([
		[{ type: 'string', format: 'date' }, 'date'],
		[{ type: 'string', format: 'time' }, 'time'],
		[{ type: 'string', format: 'date-time' }, 'datetime-local'],
		[{ type: 'string', format: 'email' }, 'email'],
		[{ type: 'string', format: 'url' }, 'url'],
		[{ type: 'string', format: 'uri' }, 'url'],
		[{ type: 'string', format: 'password' }, 'password'],
		[{ type: 'string', format: 'markdown' }, 'text'],
		[{ type: 'string' }, 'text'],
		[{ type: 'number' }, 'number'],
		[{ type: 'integer' }, 'number'],
		[{ type: 'boolean' }, 'checkbox'],
		[{ type: 'array', format: 'date' }, 'text'],
		[undefined, 'text'],
	])('%j is a %s input', (property, expected) => {
		expect(inputTypeOf(property)).toBe(expected)
	})
})

describe('inputComponentOf', () => {
	it.each([
		[{ type: 'string', format: 'date' }, 'NcDateTimePicker'],
		[{ type: 'string', format: 'date-time' }, 'NcDateTimePicker'],
		[{ type: 'string', format: 'time' }, 'NcDateTimePicker'],
		[{ type: 'string', format: 'text' }, 'NcTextArea'],
		[{ type: 'string', format: 'markdown' }, 'Editor'],
		[{ type: 'string', format: 'email' }, 'NcTextField'],
		[{ type: 'boolean' }, 'NcCheckboxRadioSwitch'],
		[{ type: 'array' }, 'NcTextFieldArray'],
		[{ type: 'number', format: 'text' }, 'NcTextField'],
		[null, 'NcTextField'],
	])('%j uses %s', (property, expected) => {
		expect(inputComponentOf(property)).toBe(expected)
	})
})

describe('pickerTypeOf', () => {
	it('picks a date, a time or a date and time', () => {
		expect(pickerTypeOf({ format: 'date' })).toBe('date')
		expect(pickerTypeOf({ format: 'time' })).toBe('time')
		expect(pickerTypeOf({ format: 'date-time' })).toBe('datetime')
		expect(pickerTypeOf(undefined)).toBe('datetime')
	})
})
