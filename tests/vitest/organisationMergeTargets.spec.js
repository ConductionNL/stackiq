/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The organisations a source organisation can be merged into.
 *
 * @spec openspec/specs/organisation-merge/spec.md#requirement-merge-requests-must-be-validated-and-rejected-with-blockers-before-any-write
 */

import { describe, expect, it } from 'vitest'
import { mergeTargetOptions } from '../../src/components/organisations/organisationMergeTargets.js'

describe('mergeTargetOptions', () => {
	it('leaves out the source and merged organisations', () => {
		const organisations = [
			{ id: 'a', name: 'Source' },
			{ id: 'b', name: 'Target' },
			{ id: 'c', name: 'Gone', status: 'merged' },
			{ '@self': { id: 'd', name: 'Self name' } },
		]

		expect(mergeTargetOptions(organisations, 'a')).toEqual([
			{ value: 'b', label: 'Target' },
			{ value: 'd', label: 'Self name' },
		])
	})

	it('compares ids as strings and labels by id as a last resort', () => {
		const organisations = [{ id: 7 }, { id: 8 }]

		expect(mergeTargetOptions(organisations, '7')).toEqual([
			{ value: 8, label: '8' },
		])
	})

	it('excludes the source when only its @self id matches', () => {
		const organisations = [{ '@self': { id: 'x' }, name: 'Source' }]

		expect(mergeTargetOptions(organisations, 'x')).toEqual([])
	})
})
