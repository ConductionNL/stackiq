/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The GEMMA plate's filters and grouping, and the page as the app builds it.
 *
 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-002-a-gemma-plate-shall-show-the-components-with-their-applications-with-filters-for-gaps-and-overlaps
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'
import base from '../../src/manifest.json'
import menuLayout from '../../src/menu-layout.json'
import {
	filterCoverage,
	groupCoverage,
} from '../../src/utils/referenceComponentCoverage.js'

const rows = [
	{
		id: 'kb',
		name: 'Kennisbankcomponent',
		group: 'Front-office',
		state: 'gap',
		fillable: false,
	},
	{
		id: 'zrc',
		name: 'Zaakregistratiecomponent',
		group: 'Mid-office',
		state: 'overlap',
		fillable: false,
	},
	{
		id: 'doc',
		name: 'Documentbeheercomponent',
		group: 'Mid-office',
		state: 'gap',
		fillable: true,
	},
	{ id: 'x', name: 'Ongegroepeerd', group: '', state: 'covered', fillable: false },
]

describe('GEMMA plate filters', () => {
	it('keeps gaps, fillable gaps or overlaps', () => {
		expect(filterCoverage(rows, 'gap').map((r) => r.id)).toEqual(['kb', 'doc'])
		expect(filterCoverage(rows, 'fillable').map((r) => r.id)).toEqual(['doc'])
		expect(filterCoverage(rows, 'overlap').map((r) => r.id)).toEqual(['zrc'])
		expect(filterCoverage(rows, 'all')).toHaveLength(4)
	})

	it('groups by the GEMMA grouping, ungrouped last', () => {
		expect(
			groupCoverage(rows, 'Other').map((g) => [
				g.name,
				g.components.map((c) => c.id),
			]),
		).toEqual([
			['Front-office', ['kb']],
			['Mid-office', ['zrc', 'doc']],
			['Other', ['x']],
		])
	})
})

describe('GEMMA plate page (board SkGemmaMap)', () => {
	const dir = path.resolve(__dirname, '../../src/manifest.d')
	const merged = buildManifest(
		base,
		fs
			.readdirSync(dir)
			.filter((f) => f.endsWith('.json'))
			.sort()
			.map((f) => JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8'))),
		menuLayout,
	)

	describe('the GEMMA plate page is manifest config', () => {
		const page = () => merged.pages.find((p) => p.id === 'GemmaPlate')
		const widget = (id) => page().config.widgets.find((w) => w.id === id)

		it('is a dashboard on /gemma-plaat, under Reports & Compliance, with no custom view', () => {
			expect(page()).toMatchObject({
				route: '/gemma-plaat',
				type: 'dashboard',
			})
			expect(page().component).toBeUndefined()
			const group = merged.menu.find((m) => m.id === 'ReportsCompliance')
			expect((group.children || []).map((c) => c.id)).toContain('GemmaPlate')
			const source = fs.readFileSync(
				path.resolve(__dirname, '../../src/customComponents.js'),
				'utf8',
			)
			expect(source).not.toMatch(/GemmaPlateView/)
		})

		it('offers the organisation and view pickers and the peers layer, each kept in the address', () => {
			const controls = widget('gemma-controls').content.controls
			expect(controls.map((c) => [c.writes, c.urlKey])).toEqual([
				['@workspace.organisation', 'organisation'],
				['@workspace.view', 'view'],
				['@workspace.peers', 'peers'],
			])
			expect(controls[1].endpointSource.url).toBe('/apps/stackiq/api/views')
		})

		it('offers the four state filters, all by default', () => {
			const state = widget('gemma-state').content
			expect(state.writes).toBe('@workspace.state')
			expect(state.default).toBe('all')
			expect(state.options.map((o) => o.value)).toEqual([
				'all',
				'gap',
				'fillable',
				'overlap',
			])
		})

		it('reads the plate from one coverage endpoint scoped by the picked organisation, view and layer', () => {
			const cards = widget('gemma-plate').content
			expect(cards.endpointSource.url).toBe(
				'/apps/stackiq/api/reference-component-coverage',
			)
			expect(cards.endpointSource.params).toEqual({
				organisation: '@workspace.organisation',
				view: '@workspace.view?',
				peers: '@workspace.peers?',
			})
			expect(cards.itemFilter).toEqual({
				value: '@workspace.state',
				path: 'shows',
			})
			expect(cards.download.columns.map((c) => c.header)).toEqual([
				'Group',
				'Component',
				'State',
				'Applications',
			])
			expect(widget('gemma-summary').content.cells).toHaveLength(4)
		})

		it('still draws the coverage on a GEMMA view', () => {
			expect(widget('gemma-map').type).toBe('coverage-view-map')
		})
	})
})
