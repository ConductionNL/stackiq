/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A catalogue filtered on a standard version says per module whether its
 * support is verified or claimed, and lists only modules with a compliancy
 * record for that version (module-compliance-assessment, "Buyer shortlists
 * modules by standard").
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-catalog-can-be-filtered-by-supported-standard
 */

import { describe, expect, it } from 'vitest'
import { moduleSupportStates } from '../../src/utils/complianceMatrix.js'

const stuf = 'standard-version-stuf-zkn'
const other = 'standard-version-other'

const verified = {
	module: 'module-a',
	standard_version: stuf,
	evidence: 'Testrapport ZGW 1.5',
	verifiedBy: 'L. de Koning',
}
const claimed = {
	module: 'module-b',
	standard_version: stuf,
	evidence: 'Opgave leverancier',
}

describe('moduleSupportStates', () => {
	it('says verified or claimed for each module with a record for the standard', () => {
		const states = moduleSupportStates([verified, claimed], [stuf])
		expect(states.get('module-a')).toBe('verified')
		expect(states.get('module-b')).toBe('claimed')
		expect(states.size).toBe(2)
	})

	it('leaves out modules whose records are for another standard version', () => {
		const states = moduleSupportStates(
			[verified, { ...claimed, module: 'module-c', standard_version: other }],
			[stuf],
		)
		expect([...states.keys()]).toEqual(['module-a'])
	})

	it('shows the strongest of two records for the same module', () => {
		const states = moduleSupportStates(
			[{ ...claimed, module: 'module-a' }, verified],
			[stuf],
		)
		expect(states.get('module-a')).toBe('verified')
	})

	it('reads a record wrapped as an OpenRegister object', () => {
		const states = moduleSupportStates([{ object: verified }], [stuf])
		expect(states.get('module-a')).toBe('verified')
	})

	it('answers an empty map without records or standards', () => {
		expect(moduleSupportStates(null, [stuf]).size).toBe(0)
		expect(moduleSupportStates([verified], []).size).toBe(0)
	})
})
