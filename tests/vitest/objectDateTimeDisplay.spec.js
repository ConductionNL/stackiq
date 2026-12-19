/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * How the object view shows and edits date and time values.
 *
 * @spec openspec/specs/fe-object-modals/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	formatForDisplay,
	inputValueFor,
	isTimeString,
	pickerDateFor,
	startsLikeDate,
	themeLabel,
} from '../../src/modals/object/dateTimeDisplay.js'

describe('isTimeString', () => {
	it('accepts HH:MM and HH:MM:SS only', () => {
		expect(isTimeString('09:30')).toBe(true)
		expect(isTimeString('09:30:15')).toBe(true)
		expect(isTimeString('9:30')).toBe(false)
		expect(isTimeString('09:30:1')).toBe(false)
		expect(isTimeString(930)).toBe(false)
	})
})

describe('startsLikeDate', () => {
	it('accepts ISO and day-month-year starts with a separator', () => {
		expect(startsLikeDate('2026-12-19')).toBe(true)
		expect(startsLikeDate('2026-12-19T10:00:00Z')).toBe(true)
		expect(startsLikeDate('1-2-2026')).toBe(true)
	})

	it('rejects other strings and non-strings', () => {
		expect(startsLikeDate('20261219')).toBe(false)
		expect(startsLikeDate('abc-def')).toBe(false)
		expect(startsLikeDate('version 2026-12-19')).toBe(false)
		expect(startsLikeDate(new Date())).toBe(false)
	})
})

describe('formatForDisplay', () => {
	it('shows a date-only value on its own day', () => {
		expect(formatForDisplay('2026-01-01', 'date')).toBe(
			new Date('2026-01-01T12:00:00').toLocaleDateString(),
		)
	})

	it('does not shift a date-only value to the previous day west of UTC', () => {
		const timezone = process.env.TZ
		process.env.TZ = 'America/Los_Angeles'
		try {
			expect(formatForDisplay('2026-01-01', 'date')).toBe(
				new Date(2026, 0, 1).toLocaleDateString(),
			)
		} finally {
			process.env.TZ = timezone
		}
	})

	it('shows a full timestamp as a local date', () => {
		const value = '2026-06-15T08:00:00Z'
		expect(formatForDisplay(value, 'date')).toBe(
			new Date(value).toLocaleDateString(),
		)
	})

	it('keeps a time string and formats a timestamp as a time', () => {
		expect(formatForDisplay('14:05', 'time')).toBe('14:05')
		const value = '2026-06-15T08:00:00Z'
		expect(formatForDisplay(value, 'time')).toBe(
			new Date(value).toLocaleTimeString(),
		)
	})

	it('formats a date-time', () => {
		const value = '2026-06-15T08:00:00Z'
		expect(formatForDisplay(value, 'date-time')).toBe(
			new Date(value).toLocaleString(),
		)
	})

	it('leaves a value of another or no format as it is', () => {
		expect(formatForDisplay('2026-06-15', 'email')).toBe('2026-06-15')
		expect(formatForDisplay(42, undefined)).toBe(42)
	})

	it('leaves a value that cannot be formatted as it is', () => {
		const symbol = Symbol('x')
		expect(formatForDisplay(symbol, 'date-time')).toBe(symbol)
	})
})

describe('inputValueFor', () => {
	it('gives the value each date input type takes', () => {
		const value = '2026-06-15T08:45:00Z'
		const date = new Date(value)
		expect(inputValueFor(value, 'date')).toBe('2026-06-15')
		expect(inputValueFor(value, 'datetime-local')).toBe('2026-06-15T08:45')
		expect(inputValueFor(value, 'time')).toBe(
			date.toTimeString().substring(0, 5),
		)
	})

	it("gives '' for a value that is no date", () => {
		expect(inputValueFor('not a date', 'date')).toBe('')
	})

	it('keeps the value for another input type', () => {
		expect(inputValueFor('2026-06-15', 'text')).toBe('2026-06-15')
	})

	it('keeps a value that cannot be read as a date', () => {
		const symbol = Symbol('x')
		expect(inputValueFor(symbol, 'date')).toBe(symbol)
	})
})

describe('pickerDateFor', () => {
	it('reads a date-only value at noon', () => {
		const date = pickerDateFor('2026-01-01', 'date')
		expect(date.getHours()).toBe(12)
		expect(date.getDate()).toBe(1)
	})

	it("reads a time on today's date", () => {
		const date = pickerDateFor('07:15', 'time')
		expect(date.toISOString().split('T')[0]).toBe(
			new Date().toISOString().split('T')[0],
		)
		expect(date.getHours()).toBe(7)
		expect(date.getMinutes()).toBe(15)
	})

	it('reads other values as they are', () => {
		expect(
			pickerDateFor('2026-06-15T08:00:00Z', 'date-time').toISOString(),
		).toBe('2026-06-15T08:00:00.000Z')
	})

	it('gives null for no date or an unreadable value', () => {
		expect(pickerDateFor('nope', 'date')).toBeNull()
		expect(pickerDateFor('25:99', 'time')).toBeNull()
		expect(pickerDateFor(Symbol('x'), 'date')).toBeNull()
	})
})

describe('themeLabel', () => {
	const themes = [
		{ id: 1, title: 'Wonen' },
		{ id: 2, title: '' },
	]

	it('shows a theme by its title, else #id', () => {
		expect(themeLabel(themes, 1)).toBe('Wonen')
		expect(themeLabel(themes, 2)).toBe('#2')
	})

	it('shows an unknown theme id as it is', () => {
		expect(themeLabel(themes, 9)).toBe(9)
	})
})
