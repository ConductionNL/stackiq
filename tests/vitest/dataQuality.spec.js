/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Data quality page as the app builds it (manifest.d merged the way
 * src/main.js merges it): a dashboard page under Reports & Compliance whose
 * widgets all read one organisation-scoped GET /api/data-quality answer.
 *
 * @spec openspec/changes/declarative-pages-report-data-quality/specs/catalogue-data-quality/spec.md
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'
import formatters from '../../src/formatters.js'
import base from '../../src/manifest.json'
import menuLayout from '../../src/menu-layout.json'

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
const page = merged.pages.find((p) => p.id === 'DataQuality')
const widget = (id) => page.config.widgets.find((w) => w.id === id)

describe('Data quality page (board SkDataQuality)', () => {
	it('is a dashboard page on /datakwaliteit, no longer a custom page', () => {
		expect(page).toMatchObject({ route: '/datakwaliteit', type: 'dashboard' })
		expect(page.component).toBeUndefined()
		expect(JSON.stringify(merged.pages)).not.toContain('DataQualityReportView')
	})

	it('is in the menu under Reports & Compliance, not at the top level', () => {
		const group = merged.menu.find((m) => m.id === 'ReportsCompliance')
		expect((group.children || []).map((c) => c.id)).toContain('DataQuality')
		expect(merged.menu.map((m) => m.id)).not.toContain('DataQuality')
	})

	it('picks the organisation with a workspace filter and sends it to every widget', () => {
		const control = widget('quality-controls').content.controls[0]
		expect(control.writes).toBe('@workspace.organisation')
		for (const id of ['quality-summary', 'quality-rules', 'quality-lowest']) {
			const source = widget(id).content.endpointSource
			expect(source.url).toBe('/apps/stackiq/api/data-quality')
			expect(source.params).toEqual({ organisation: '@workspace.organisation' })
		}
	})

	it('shows the score tiles, a bar per rule and the least complete entries', () => {
		expect(widget('quality-summary').type).toBe('stat-grid')
		expect(widget('quality-summary').content.cells.map((c) => c.valueField)).toEqual([
			'summary.score',
			'summary.completeness',
			'summary.notConfirmed',
		])
		expect(widget('quality-rules')).toMatchObject({
			type: 'progress-list',
			content: { countField: 'met', totalField: 'total' },
		})
		expect(widget('quality-rules').content.endpointSource.responsePath).toBe('rules')
		expect(widget('quality-lowest').content.endpointSource.responsePath).toBe('lowest')
	})

	it('opens an application in use from its row and registers every column formatter', () => {
		const table = widget('quality-lowest')
		expect(table.content.rowRoute).toBe('GebruikDetail')
		for (const column of table.content.columns.filter((c) => c.formatter)) {
			expect(typeof formatters[column.formatter]).toBe('function')
		}
	})

	it('lays the four widgets out without overlap', () => {
		const ids = page.config.layout.map((l) => l.widgetId)
		expect(ids).toEqual(page.config.widgets.map((w) => w.id))
		const rows = page.config.layout.map((l) => [l.gridY, l.gridY + l.gridHeight])
		rows.slice(1).forEach(([start], i) => expect(start).toBeGreaterThanOrEqual(rows[i][1]))
	})
})
