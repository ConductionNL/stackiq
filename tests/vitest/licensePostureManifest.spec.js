/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The license posture page is manifest config over one endpoint, not a
 * hand-written view. This pins where every function of the old page is
 * reachable now: the share figures, the per-vendor rollup, the SaaS
 * subscriptions with the bought-outside-IT control and the per-organisation
 * report behind the organisation selector.
 *
 * @spec openspec/changes/declarative-pages-g3-1-license-posture/specs/software-license-posture/spec.md
 */

import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

const manifest = JSON.parse(
	readFileSync(resolve(__dirname, '../../src/manifest.json'), 'utf8'),
)
const page = manifest.pages.find((candidate) => candidate.id === 'LicensePosture')
const widget = (id) => page.config.widgets.find((candidate) => candidate.id === id)
const URL = '/apps/stackiq/api/license-posture'

describe('the license posture page', () => {
	it('is a dashboard, not a custom page', () => {
		expect(page.route).toBe('/license-posture')
		expect(page.type).toBe('dashboard')
		expect(page.component).toBeUndefined()
	})

	it('reads every widget from the one posture endpoint, scoped by the organisation', () => {
		for (const entry of page.config.widgets) {
			expect(entry.content.endpointSource.url, entry.id).toBe(URL)
			expect(entry.content.endpointSource.params.organisation, entry.id).toBe(
				'@workspace.organisation?',
			)
		}
	})

	it('offers the organisation selector and the SaaS scope control in the header', () => {
		const filters = Object.fromEntries(
			page.config.pageFilters.map((filter) => [filter.key, filter]),
		)
		expect(filters.organisation.optionsFrom.schema).toBe('organization')
		expect(filters.organisation.clearable).toBe(true)
		expect(filters.saasScope.options.map((option) => option.value)).toEqual([
			'all',
			'outside-it',
		])
	})

	it('shows the share figures the old page showed', () => {
		expect(
			['open-share', 'open', 'closed', 'unknown'].map(
				(id) => widget(id).content.valueField,
			),
		).toEqual(['openShare', 'open', 'closed', 'unknown'])
	})

	it('lists the vendors, the SaaS subscriptions and the organisation report from their parts of the answer', () => {
		expect(widget('vendors').content.endpointSource.responsePath).toBe('vendors')
		expect(
			widget('vendors').content.columns.map((column) => column.key),
		).toContain('vendorName')
		expect(widget('saas').content.endpointSource.responsePath).toBe('saas')
		expect(widget('saas').content.endpointSource.params.saas).toBe(
			'@workspace.saasScope?',
		)
		expect(widget('seats').content.endpointSource.responsePath).toBe('seats')
		expect(widget('seats').content.columns.map((column) => column.key)).toEqual([
			'applicationName',
			'organisationName',
			'metric',
			'bought',
			'inUse',
			'state',
			'over',
		])
		expect(
			widget('organisation-report').content.endpointSource.responsePath,
		).toBe('organisation.closedModules')
		expect(widget('organisation-report').visibleWhen.field).toBe(
			'@workspace.organisation',
		)
	})
})
