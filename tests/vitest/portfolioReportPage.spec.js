// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Portfolio rationalization page is manifest config over the shared
 * dashboard: every widget reads GET /api/portfolio-report for the organisation
 * chosen in the header, and the CSV export opens the same endpoint.
 *
 * @spec openspec/changes/declarative-pages-g3-1-portfolio-report/specs/portfolio-rationalization-time/spec.md
 */

import { describe, expect, it } from 'vitest'
import { fillTemplate } from '../../node_modules/@conduction/nextcloud-vue/src/utils/fillTemplate.js'
import manifest from '../../src/manifest.json'

const page = manifest.pages.find((candidate) => candidate.id === 'PortfolioReport')
const widgets = Object.fromEntries(
	page.config.widgets.map((widget) => [widget.id, widget]),
)
const REPORT = '/apps/stackiq/api/portfolio-report'

describe('Portfolio rationalization page', () => {
	it('is a dashboard on the same route, not a custom component', () => {
		expect(page.type).toBe('dashboard')
		expect(page.component).toBeUndefined()
		expect(page.route).toBe('/portfolio-report')
		expect(
			manifest.pages.some(
				(candidate) => candidate.component === 'PortfolioReportView',
			),
		).toBe(false)
	})

	it('chooses the organisation in the header from the organisation objects', () => {
		const [filter] = page.config.pageFilters
		expect(filter.key).toBe('organisation')
		expect(filter.optionsFrom).toEqual({
			register: 'stackiq',
			schema: 'organization',
			labelField: 'name',
		})
	})

	it('reads every widget from the report endpoint for the chosen organisation', () => {
		for (const widget of page.config.widgets) {
			expect(widget.content.endpointSource.url).toBe(REPORT)
			expect(widget.content.endpointSource.params).toEqual({
				organisation: '@workspace.organisation',
			})
		}
	})

	it('has a count tile for each TIME quadrant, Unclassified included', () => {
		for (const key of [
			'Tolerate',
			'Invest',
			'Migrate',
			'Eliminate',
			'Unclassified',
		]) {
			const tile = widgets[`quadrant-${key.toLowerCase()}`]
			expect(tile.type).toBe('stat')
			expect(tile.content.endpointSource.responsePath).toBe(`quadrants.${key}`)
			expect(tile.content.valueField).toBe('count')
		}
	})

	it('charts the quadrant counts and lists the quadrant summary from the ordered quadrant list', () => {
		const chart = widgets['quadrant-chart']
		expect(chart.type).toBe('chart')
		expect(chart.content.endpointSource.responsePath).toBe('quadrantSummary')
		expect(chart.content.endpointSource.labelsPath).toBe('quadrant')
		expect(chart.content.endpointSource.series).toEqual([
			{ name: 'Applications in use', path: 'count' },
		])
		expect(widgets['quadrant-summary'].content.endpointSource.responsePath).toBe(
			'quadrantSummary',
		)
	})

	it('lists the overlap groups and the applications in use', () => {
		expect(
			widgets['portfolio-overlap'].content.endpointSource.responsePath,
		).toBe('overlapGroups')
		expect(widgets['portfolio-rows'].content.endpointSource.responsePath).toBe(
			'rows',
		)
	})

	it('names the applications of an overlap group as one readable line', () => {
		const [part] = widgets['portfolio-overlap'].content.meta.parts
		const group = {
			component: 'Zaakregistratie',
			applications: ['Alpha', 'Beta'],
		}
		expect(fillTemplate(part, group)).toBe('Alpha · Beta')
	})

	it('groups the applications by quadrant, Unclassified included, and marks a class that differs from the scores', () => {
		const rows = widgets['portfolio-rows'].content
		expect(rows.groupBy).toBe('quadrant')
		expect(rows.groupOrder).toEqual([
			'Tolerate',
			'Invest',
			'Migrate',
			'Eliminate',
			'Unclassified',
		])
		expect(rows.pill.cases[0].when).toEqual({
			field: 'timeMismatch',
			op: 'eq',
			value: true,
		})
	})

	it("shows each application's cost beside its business value, technical fit and risk score", () => {
		const parts = widgets['portfolio-rows'].content.meta.parts
		expect(parts).toContain('Business value {businessValue}')
		expect(parts).toContain('Technical fit {technicalFit}')
		expect(parts).toContain('Risk score {riskScore}')
		expect(parts).toContain('{annualisedCost|currency} a year')
	})

	it('exports the CSV of the same endpoint', () => {
		const [action] = page.config.headerActions
		expect(action.href).toBe(
			`${REPORT}?format=csv&organisation=@workspace.organisation`,
		)
	})

	it('offers the CSV export only once an organisation is chosen', () => {
		const [action] = page.config.headerActions
		expect(action.visibleWhen).toEqual({
			workspace: 'organisation',
			op: 'notEmpty',
		})
	})

	it('places every widget on the grid', () => {
		const placed = page.config.layout.map((entry) => entry.widgetId).sort()
		expect(placed).toEqual(Object.keys(widgets).sort())
	})
})
