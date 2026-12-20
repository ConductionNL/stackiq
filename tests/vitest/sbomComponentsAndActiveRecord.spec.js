/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The components a module version shows with their licence count, and the
 * active-record helpers the SBOM and vulnerability pages read the store with.
 *
 * @spec openspec/specs/sbom-import/spec.md#requirement-the-module-version-detail-page-shows-imported-components-with-summary-counts
 * @spec openspec/specs/module-vulnerability-tracking/spec.md
 */

import { describe, expect, it, vi } from 'vitest'
import {
	distinctLicenseCount,
	moduleVersionComponents,
} from '../../src/components/sbom/sbomComponents.js'
import {
	activeObjectOf,
	collectionResults,
	findByUuid,
} from '../../src/utils/activeRecord.js'

describe('moduleVersionComponents', () => {
	it("keeps the version's components, sorted by name, without changing the input", () => {
		const components = [
			{ name: 'zlib', moduleVersion: 'v1' },
			{ object: { name: 'axios', moduleVersion: { uuid: 'v1' } } },
			{ name: 'lodash', moduleVersion: 'v2' },
			{ moduleVersion: ' v1 ' },
		]

		const kept = moduleVersionComponents(components, 'v1')

		expect(kept.map((c) => (c.object || c).name)).toEqual([
			undefined,
			'axios',
			'zlib',
		])
		expect(components[0].name).toBe('zlib')
	})
})

describe('distinctLicenseCount', () => {
	it('counts each non-empty licence string once', () => {
		const components = [
			{ licenses: ['MIT', 'Apache-2.0'] },
			{ object: { licenses: ['MIT', '', null, 3] } },
			{ licenses: 'MIT' },
			{},
		]

		expect(distinctLicenseCount(components)).toBe(2)
	})

	it('is 0 without components', () => {
		expect(distinctLicenseCount([])).toBe(0)
	})
})

describe('activeObjectOf', () => {
	it("asks the store for the type's active object", () => {
		const store = { getActiveObject: vi.fn(() => ({ id: 'a' })) }
		expect(activeObjectOf(store, 'module')).toEqual({ id: 'a' })
		expect(store.getActiveObject).toHaveBeenCalledWith('module')
	})

	it('is null for a store without active objects', () => {
		expect(activeObjectOf({}, 'module')).toBeNull()
	})
})

describe('collectionResults', () => {
	it("gives the collection's results, else an empty list", () => {
		expect(
			collectionResults({ getCollection: () => ({ results: [1, 2] }) }, 'x'),
		).toEqual([1, 2])
		expect(collectionResults({ getCollection: () => ({}) }, 'x')).toEqual([])
		expect(collectionResults({ getCollection: () => undefined }, 'x')).toEqual(
			[],
		)
	})
})

describe('findByUuid', () => {
	it('finds a record by uuid, id or @self id', () => {
		const records = [{ uuid: 'a' }, { id: 'b' }, { '@self': { id: 'c' } }]
		expect(findByUuid(records, 'b')).toBe(records[1])
		expect(findByUuid(records, 'c')).toBe(records[2])
		expect(findByUuid(records, 'z')).toBeUndefined()
	})
})
