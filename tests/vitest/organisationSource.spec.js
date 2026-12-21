/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/**
 * The organisation pages read OpenRegister's shared organisation once the page says organisations live there.
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */

import { describe, expect, it, vi } from 'vitest'
import manifest from '../../src/manifest.json'

const state = vi.hoisted(() => ({ value: null }))
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (app, key, fallback) =>
		app === 'stackiq' && key === 'organisation_source' && state.value !== null
			? state.value
			: fallback,
}))

const {
	pointOrganisationPages,
	readOrganisationSource,
	PROFILE_SCHEMA,
	SHARED_DETAIL_FIELDS,
	SHARED_INDEX_COLUMNS,
} = await import('../../src/utils/organisationSource.js')

const CATALOGUE = '11'
const SHARED = { register: 3, schema: 42 }

/**
 * The bundled manifest with its sentinels resolved as the boot resolves them.
 *
 * @return {object}
 */
function resolved() {
	return JSON.parse(
		JSON.stringify(manifest).replaceAll(
			'@resolve:voorzieningen_register',
			CATALOGUE,
		),
	)
}

/**
 * Every `{register, schema}` pair in a part of the manifest.
 *
 * @param {*} node The part.
 * @param {Array<object>} found The pairs so far.
 * @return {Array<object>}
 */
function pairs(node, found = []) {
	if (Array.isArray(node)) {
		node.forEach((child) => pairs(child, found))
	} else if (node && typeof node === 'object') {
		if ('register' in node && 'schema' in node) {
			found.push(node)
		}
		Object.values(node).forEach((child) => pairs(child, found))
	}
	return found
}

const page = (m, id) => m.pages.find((candidate) => candidate.id === id)

describe('pointOrganisationPages', () => {
	it('leaves the manifest as it is while organisations are local', () => {
		const m = resolved()
		expect(pointOrganisationPages(m, null)).toBe(m)
		expect(pointOrganisationPages(m, { register: 3 })).toBe(m)
	})

	it('points every organisation pair at the shared organisation and no other pair', () => {
		const m = resolved()
		const pointed = pointOrganisationPages(m, SHARED)

		expect(
			pairs(pointed).filter((pair) => pair.schema === 'organization'),
		).toEqual([])
		const before = pairs(m)
		const organisationPairs = before.filter(
			(pair) => pair.schema === 'organization',
		).length
		// The index, the organisation page, the Dashboard count and the organisation lookups in columns.
		expect(organisationPairs).toBeGreaterThanOrEqual(4)
		expect(
			pairs(pointed).filter(
				(pair) =>
					pair.register === SHARED.register
					&& pair.schema === SHARED.schema,
			),
		).toHaveLength(organisationPairs)
		expect(
			pairs(pointed)
				.filter((pair) => pair.schema === 'module')
				.every((pair) => pair.register === CATALOGUE),
		).toBe(true)
		// The bundled manifest is not changed.
		expect(page(m, 'Organisaties').config.schema).toBe('organization')
	})

	it('reads the index, the organisation page and the Dashboard count off the shared organisation', () => {
		const pointed = pointOrganisationPages(resolved(), SHARED)

		for (const id of ['Organisaties', 'OrganisatieDetail']) {
			expect(page(pointed, id).config).toMatchObject({
				register: 3,
				schema: 42,
			})
		}
		const count = page(pointed, 'Dashboard').config.widgets.find(
			(widget) => widget.id === 'kpi-organisations',
		)
		expect(count.content.source).toMatchObject({
			register: 3,
			schema: 42,
			metric: 'count',
		})
	})

	it('drops the index filter on status, which the shared organisation does not carry', () => {
		const m = resolved()
		expect(page(m, 'Organisaties').config.filter.status).toBeDefined()

		const index = page(pointOrganisationPages(m, SHARED), 'Organisaties').config
		expect(index.filter?.status).toBeUndefined()
		expect(index.columns).toEqual(SHARED_INDEX_COLUMNS)
	})

	it('shows the identity facet on the organisation page with the profile beside it', () => {
		const detail = page(
			pointOrganisationPages(resolved(), SHARED),
			'OrganisatieDetail',
		).config
		const data = detail.widgets.find((widget) => widget.id === 'org-data')
		expect(data.content.include).toEqual(SHARED_DETAIL_FIELDS)
		expect(data.content.overrides).toBeUndefined()

		const profile = detail.widgets.find((widget) => widget.id === 'org-profile')
		expect(profile.content).toMatchObject({
			register: CATALOGUE,
			schema: PROFILE_SCHEMA,
			filter: { organization: '@objectId' },
			allowCreate: false,
		})
		expect(profile.content.columns.map((column) => column.key)).toContain(
			'status',
		)

		const placed = detail.layout.find((item) => item.widgetId === 'org-profile')
		const others = detail.layout.filter(
			(item) => item.widgetId !== 'org-profile',
		)
		expect(placed.gridY).toBe(
			Math.max(...others.map((item) => item.gridY + item.gridHeight)),
		)
	})

	it('adds the profile once when pointed twice', () => {
		const twice = pointOrganisationPages(
			pointOrganisationPages(resolved(), SHARED),
			SHARED,
		)
		const detail = page(twice, 'OrganisatieDetail').config
		expect(
			detail.widgets.filter((widget) => widget.id === 'org-profile'),
		).toHaveLength(1)
	})
})

describe('readOrganisationSource', () => {
	it('is null without the initial state and the ids with it', () => {
		state.value = null
		expect(readOrganisationSource()).toBeNull()
		state.value = { register: 3, schema: 42, extra: true }
		expect(readOrganisationSource()).toEqual(SHARED)
		state.value = null
	})
})
