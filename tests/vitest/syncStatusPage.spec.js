/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The Synchronisation page is manifest config: a dashboard of fact cards over
 * GET /api/sync/status that polls every three seconds and stops once no run
 * is going. Every function the hand-written view offered stays reachable.
 *
 * @spec openspec/changes/declarative-pages-report-sync-status/specs/sync-status-page/spec.md
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'

const fragment = JSON.parse(
	readFileSync(
		new URL(
			'../../src/manifest.d/operations-sync-status-and-progress.json',
			import.meta.url,
		),
		'utf8',
	),
)
const page = fragment.pages.find((entry) => entry.id === 'SyncStatus')
const cards = Object.fromEntries(
	page.config.widgets.map((widget) => [widget.id, widget]),
)
const factKeys = (card) => card.content.fields.map((field) => field.key)

describe('the SyncStatus page', () => {
	it('is a dashboard page, no longer a routed custom page', () => {
		expect(page.type).toBe('dashboard')
		expect(page.component).toBeUndefined()
		expect(page.route).toBe('/organisaties/synchronisation')
	})

	it('keeps the rights check of the page and its menu entry', () => {
		expect(page.permission).toBe('sync.view')
		expect(fragment.menu[0].permission).toBe('sync.view')
	})

	it('draws the schedule, the running sync and the last run as cards', () => {
		expect(Object.keys(cards)).toEqual([
			'sync-schedule',
			'sync-running',
			'sync-last-run',
		])
		expect(page.config.layout.map((cell) => cell.widgetId)).toEqual(
			Object.keys(cards),
		)
		expect(factKeys(cards['sync-schedule'])).toEqual(['interval', 'enabled'])
		expect(factKeys(cards['sync-running'])).toEqual([
			'phase',
			'progress',
			'items',
		])
		expect(factKeys(cards['sync-last-run'])).toEqual([
			'finishedAt',
			'startedAt',
			'trigger',
			'organizationsProcessed',
			'entitiesCreated',
			'entitiesUpdated',
			'contactPersonsProcessed',
			'usersCreated',
			'errorCount',
		])
	})

	it('reads the status endpoint every three seconds and stops when no run is going', () => {
		for (const card of Object.values(cards)) {
			expect(card.content.endpointSource).toEqual({
				url: '/apps/stackiq/api/sync/status',
				refreshInterval: 3,
				stopWhen: { path: 'current', op: 'eq', value: null },
			})
		}
	})

	it('shows the running sync as a meter of its percentage with the phase', () => {
		const fields = cards['sync-running'].content.fields
		const meter = fields.find((field) => field.as === 'meter')
		expect(meter).toMatchObject({ path: 'current.percentage', limit: 100 })
		const phase = fields.find((field) => field.key === 'phase')
		expect(phase.map.processing_contacts).toBe('Processing contact persons')
		expect(cards['sync-running'].content.emptyText).toBe('No sync is running.')
	})

	it('says so when the sync has not run yet', () => {
		expect(cards['sync-last-run'].content.emptyText).toBe(
			'The sync has not run yet.',
		)
	})
})
