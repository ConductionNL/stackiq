/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Organisations are no longer a top-level menu entry: identity browsing lives
 * in Contacts, and the Organisaties page stays routable for deep links and for
 * the Organisations tile on the dashboard.
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md#requirement-req-scnc-004-the-system-shall-remove-the-top-level-organisations-and-contacts-navigation-while-keeping-their-pages-routable
 */

import * as fs from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'
import { buildManifest } from '../../node_modules/@conduction/nextcloud-vue/src/utils/buildManifest.js'
import base from '../../src/manifest.json'
import menuLayout from '../../src/menu-layout.json'

const dir = path.resolve(__dirname, '../../src/manifest.d')
const fragments = fs
	.readdirSync(dir)
	.filter((f) => f.endsWith('.json'))
	.sort()
	.map((f) => JSON.parse(fs.readFileSync(path.join(dir, f), 'utf8')))
const merged = buildManifest(base, fragments, menuLayout)

/**
 * Every menu entry id, children included.
 *
 * @param {Array<object>} items Menu entries.
 * @return {Array<string>} The ids.
 */
const menuIds = (items) => items.flatMap((item) => [item.id, ...menuIds(item.children || [])])

describe('organisations leave the primary menu', () => {
	it('has no Organisaties or Contactpersonen entry anywhere in the menu', () => {
		const ids = menuIds(merged.menu)
		expect(ids).not.toContain('Organisaties')
		expect(ids).not.toContain('Contactpersonen')
	})

	it('keeps the Organisaties page routable at /organisaties', () => {
		const page = merged.pages.find((p) => p.id === 'Organisaties')
		expect(page).toBeDefined()
		expect(page.route).toBe('/organisaties')
	})

	it('moves the pages that hung under Organisations to Reports & Compliance', () => {
		const group = merged.menu.find((m) => m.id === 'ReportsCompliance')
		const children = group.children.map((c) => c.id)
		expect(children).toEqual(expect.arrayContaining(['AccessReview', 'MyAttestations', 'AttestationRounds']))
	})

	it('keeps Synchronisation reachable from the settings foldout', () => {
		const sync = merged.menu.find((m) => m.id === 'SyncStatusMenu')
		expect(sync.section).toBe('settings')
	})

	it('points the getting-started tour at the dashboard tile instead of the menu', () => {
		const tour = base.walkthrough.tours.find((t) => t.id === 'stackiq:getting-started')
		const step = tour.steps.find((s) => s.id === 'go-organisaties')
		expect(step.target).toEqual({ kind: 'selector', ref: 'a[href$="/organisaties"]' })
		expect(step.advanceOn).toEqual({ type: 'route-match', route: 'Organisaties' })
		const tile = base.pages
			.find((p) => p.id === 'Dashboard')
			.config.widgets.find((w) => w.id === 'kpi-organisations')
		expect(tile.content.route.name).toBe('Organisaties')
	})
})
