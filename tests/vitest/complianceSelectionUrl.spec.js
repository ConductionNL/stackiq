/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The URL parameters that make a compliance matrix selection shareable.
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md
 * @spec openspec/specs/bio-compliance-assessment/spec.md
 */

import { describe, expect, it } from 'vitest'
import {
	optionsByUuids,
	setOptionalParam,
	setUuidListParam,
} from '../../src/views/complianceSelectionUrl.js'

describe('setUuidListParam', () => {
	it('writes the selected uuids comma-separated, skipping options without one', () => {
		const params = new URLSearchParams()
		setUuidListParam(params, {
			name: 'modules',
			value: [{ uuid: 'a' }, {}, { uuid: 'b' }],
		})
		expect(params.get('modules')).toBe('a,b')
	})

	it('removes the parameter when no option has a uuid', () => {
		const params = new URLSearchParams('modules=a&x=1')
		setUuidListParam(params, { name: 'modules', value: [{}] })
		expect(params.has('modules')).toBe(false)
		expect(params.get('x')).toBe('1')
	})
})

describe('setOptionalParam', () => {
	it('sets a value and removes an empty one', () => {
		const params = new URLSearchParams('standard=old')
		setOptionalParam(params, { name: 'standard', value: 'bio-2' })
		expect(params.get('standard')).toBe('bio-2')
		setOptionalParam(params, { name: 'standard', value: '' })
		expect(params.has('standard')).toBe(false)
	})
})

describe('optionsByUuids', () => {
	const options = [{ uuid: 'a' }, { uuid: 'b' }, { uuid: 'c' }]

	it('gives the named options in option order, ignoring blanks', () => {
		expect(optionsByUuids(options, ' c , ,a')).toEqual([
			{ uuid: 'a' },
			{ uuid: 'c' },
		])
	})

	it('never matches an option without a uuid', () => {
		expect(optionsByUuids([...options, { uuid: '' }], 'b,,')).toEqual([
			{ uuid: 'b' },
		])
	})

	it('gives nothing for an empty list or unknown uuids', () => {
		expect(optionsByUuids(options, '')).toEqual([])
		expect(optionsByUuids(options, 'z')).toEqual([])
	})
})
