// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * Unit tests for the facets.js API client (gemma-faceted-search).
 *
 * @spec openspec/changes/gemma-faceted-search/tasks.md#task-10
 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-endpoint-returns-gemma-dimension-counts
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { readFileSync } from 'fs'
import path from 'path'
import { afterEach, describe, expect, it, vi } from 'vitest'
import {
	buildFacetQueryParams,
	FACET_DIMENSIONS,
	fetchFacets,
} from '../../src/services/facets.js'

vi.mock('@nextcloud/axios', () => {
	const axios = { get: vi.fn() }
	return { default: axios, ...axios }
})

vi.mock('@nextcloud/router', () => ({
	generateUrl: vi.fn((path) => path),
}))

describe('facets.FACET_DIMENSIONS', () => {
	it('lists the four GEMMA dimensions and the supplier, in display order (REQ-SFC-003)', () => {
		expect(FACET_DIMENSIONS).toEqual([
			'referenceComponent',
			'standard',
			'applicationService',
			'domain',
			'supplier',
		])
	})

	it('holds the same five names as FacetService::DIMENSIONS', () => {
		// The constant is declared on the service's contract (FacetServiceInterface),
		// which FacetService implements.
		const php = readFileSync(
			path.resolve(
				import.meta.dirname,
				'../../lib/Kernel/Contracts/FacetServiceInterface.php',
			),
			'utf8',
		)
		const declared = php
			.match(/public const DIMENSIONS = \[([^\]]*)\]/)[1]
			.match(/'([^']+)'/g)
			.map((name) => name.slice(1, -1))
		expect(declared).toEqual(FACET_DIMENSIONS)
	})

	it('sends supplier[] for a chosen supplier', () => {
		const params = buildFacetQueryParams({
			filters: { supplier: ['org-a', 'org-b'] },
		})
		expect(params.getAll('supplier[]')).toEqual(['org-a', 'org-b'])
	})
})

describe('facets.buildFacetQueryParams', () => {
	it('builds repeated dimension[]= params for array-valued filters', () => {
		const params = buildFacetQueryParams({
			filters: {
				referenceComponent: [
					'Zaakregistratiecomponent',
					'Klantcontactcomponent',
				],
			},
		})
		expect(params.getAll('referenceComponent[]')).toEqual([
			'Zaakregistratiecomponent',
			'Klantcontactcomponent',
		])
	})

	it('omits a dimension entirely when its filter value is not an array', () => {
		const params = buildFacetQueryParams({
			filters: { referenceComponent: 'not-an-array' },
		})
		expect(params.has('referenceComponent[]')).toBe(false)
	})

	it('drops blank/whitespace-only values within a dimension', () => {
		const params = buildFacetQueryParams({
			filters: { standard: ['StUF-ZKN', '', '   '] },
		})
		expect(params.getAll('standard[]')).toEqual(['StUF-ZKN'])
	})

	it('sets search only when non-blank', () => {
		expect(buildFacetQueryParams({ search: 'zaak' }).get('search')).toBe('zaak')
		expect(buildFacetQueryParams({ search: '   ' }).has('search')).toBe(false)
		expect(buildFacetQueryParams({}).has('search')).toBe(false)
	})

	it('sets organization only when non-blank', () => {
		expect(
			buildFacetQueryParams({ organization: 'org-uuid' }).get('organization'),
		).toBe('org-uuid')
		expect(buildFacetQueryParams({}).has('organization')).toBe(false)
	})

	it('produces no params for an empty call', () => {
		expect(buildFacetQueryParams().toString()).toBe('')
	})
})

describe('facets.fetchFacets', () => {
	afterEach(() => {
		axios.get.mockReset()
		generateUrl.mockClear()
	})

	it('requests GET /apps/stackiq/api/facets/{schema} with the encoded schema and query params', async () => {
		axios.get.mockResolvedValue({
			data: {
				referenceComponent: [],
				standard: [],
				applicationService: [],
				domain: [],
				_meta: {},
			},
		})

		await fetchFacets('module', {
			filters: { referenceComponent: ['A'] },
			search: 'zaak',
		})

		expect(generateUrl).toHaveBeenCalledWith('/apps/stackiq/api/facets/module')
		const [calledUrl] = axios.get.mock.calls[0]
		expect(calledUrl).toContain('/apps/stackiq/api/facets/module?')
		expect(calledUrl).toContain('referenceComponent%5B%5D=A')
		expect(calledUrl).toContain('search=zaak')
	})

	it('requests the bare schema URL (no ?) when no options are given', async () => {
		axios.get.mockResolvedValue({ data: {} })

		await fetchFacets('catalogService')

		const [calledUrl] = axios.get.mock.calls[0]
		expect(calledUrl).toBe('/apps/stackiq/api/facets/catalogService')
	})

	it('returns the response body', async () => {
		const body = {
			referenceComponent: [{ value: 'A', label: 'A', count: 3 }],
			standard: [],
			applicationService: [],
			domain: [],
			_meta: { totalMatched: 3 },
		}
		axios.get.mockResolvedValue({ data: body })

		const result = await fetchFacets('module')

		expect(result).toEqual(body)
	})
})
